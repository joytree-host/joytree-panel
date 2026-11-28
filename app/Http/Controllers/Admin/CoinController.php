<?php

namespace Pterodactyl\Http\Controllers\Admin;

use Illuminate\View\View;
use Illuminate\Http\Request;
use Pterodactyl\Models\User;
use Pterodactyl\Facades\Activity;
use Illuminate\Http\RedirectResponse;
use Prologue\Alerts\AlertsMessageBag;
use Pterodactyl\Models\CoinTransaction;
use Pterodactyl\Services\Coins\CoinService;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Exceptions\Service\Coins\InsufficientCoinsException;

/**
 * Joytree: the admin page for coin balances. Lists every account with its balance, adjusts a balance (always
 * through CoinService, so every change lands in the ledger with who did it and why) and shows the ledger.
 */
class CoinController extends Controller
{
    public function __construct(
        private AlertsMessageBag $alert,
        private CoinService $coins,
    ) {
    }

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));

        $users = User::query()
            ->when($search !== '', function ($query) use ($search) {
                $like = '%' . addcslashes($search, '%_\\') . '%';
                $query->where(fn ($q) => $q->where('username', 'like', $like)->orWhere('email', 'like', $like));
            })
            ->orderByDesc('coins')
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.coins.index', [
            'users' => $users,
            'search' => $search,
            'totalCoins' => (int) User::query()->sum('coins'),
            'accountCount' => User::query()->count(),
            'recent' => CoinTransaction::query()->with(['user', 'actor'])->orderByDesc('id')->limit(15)->get(),
            'startingCoins' => (int) config('joytree_coins.starting_coins'),
        ]);
    }

    /**
     * The full ledger of one user.
     */
    public function user(User $user): View
    {
        return view('admin.coins.user', [
            'user' => $user,
            'transactions' => $user->coinTransactions()->with('actor')->paginate(50),
        ]);
    }

    public function adjust(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user' => 'required|string|max:191',
            'direction' => 'required|in:add,remove',
            'amount' => 'required|integer|min:1|max:' . (int) config('joytree_coins.max_adjustment'),
            'reason' => 'required|string|max:191',
        ]);

        $user = $this->findUser(trim($data['user']));
        if (!$user) {
            $this->alert->danger('No account matches "' . $data['user'] . '". Use the exact username, email or ID.')->flash();

            return redirect()->route('admin.coins')->withInput();
        }

        $amount = (int) $data['amount'];

        try {
            $transaction = $data['direction'] === 'add'
                ? $this->coins->credit($user, $amount, CoinTransaction::TYPE_ADMIN, $data['reason'], $request->user())
                : $this->coins->debit($user, $amount, CoinTransaction::TYPE_ADMIN, $data['reason'], $request->user());
        } catch (InsufficientCoinsException $exception) {
            $this->alert->danger(sprintf(
                '%s only has %d coins, so %d cannot be removed.',
                $user->username,
                $exception->balance,
                $exception->needed
            ))->flash();

            return redirect()->route('admin.coins')->withInput();
        }

        Activity::event('admin:coins.adjust')
            ->subject($user)
            ->property(['amount' => $transaction->amount, 'balance' => $transaction->balance_after, 'reason' => $data['reason']])
            ->log();

        $this->alert->success(sprintf(
            '%s now has %d coins (%s%d).',
            $user->username,
            $transaction->balance_after,
            $transaction->amount > 0 ? '+' : '',
            $transaction->amount
        ))->flash();

        return redirect()->route('admin.coins');
    }

    /**
     * Find an account by exact username first, then email, then numeric ID.
     */
    private function findUser(string $input): ?User
    {
        $user = User::query()->where('username', mb_strtolower($input))->first();

        if (!$user && str_contains($input, '@')) {
            $user = User::query()->where('email', $input)->first();
        }

        if (!$user && ctype_digit($input)) {
            $user = User::query()->find((int) $input);
        }

        return $user;
    }
}
