<?php

namespace Pterodactyl\Http\Controllers\Auth;

use Ramsey\Uuid\Uuid;
use Illuminate\Http\Request;
use Pterodactyl\Models\User;
use Illuminate\Support\Str;
use Illuminate\Http\JsonResponse;
use Pterodactyl\Facades\Activity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;
use Pterodactyl\Models\CoinTransaction;
use Pterodactyl\Services\Coins\CoinService;
use Pterodactyl\Exceptions\DisplayException;
use Illuminate\Contracts\Hashing\Hasher;

/**
 * Joytree: "Continue with Joytree". The browser gets a one-time ticket from the website; this controller trades it
 * for the verified account details, signs the visitor in, and credits the coins for their paid plans.
 */
class JoytreeSsoController extends AbstractLoginController
{
    public function __construct(private Hasher $hasher, private CoinService $coins)
    {
        parent::__construct();
    }

    public static function enabled(): bool
    {
        return config('joytree_sso.site_url') !== '' && config('joytree_sso.shared_secret') !== '';
    }

    /**
     * @throws \Pterodactyl\Exceptions\DisplayException
     */
    public function login(Request $request): JsonResponse
    {
        if (!self::enabled()) {
            throw new DisplayException('Continue with Joytree is not set up yet.');
        }

        $ticket = (string) $request->input('ticket');
        if (!preg_match('/^[a-f0-9]{64}$/', $ticket)) {
            throw new DisplayException('Your Joytree sign-in could not be checked. Please try again.');
        }

        try {
            $response = Http::timeout(10)
                ->withHeaders(['x-sso-secret' => config('joytree_sso.shared_secret')])
                ->acceptJson()
                ->post(config('joytree_sso.site_url') . '/api/auth/sso/redeem', ['ticket' => $ticket]);
        } catch (\Throwable $exception) {
            Log::warning('Joytree SSO redeem failed: ' . $exception->getMessage());
            throw new DisplayException('Joytree could not be reached. Please try again in a moment.');
        }

        $info = $response->json();
        $email = mb_strtolower(trim((string) ($info['email'] ?? '')));
        $siteId = trim((string) ($info['id'] ?? ''));
        if (!$response->ok() || empty($info['ok']) || empty($info['emailVerified']) || $siteId === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new DisplayException('Your Joytree sign-in has expired. Please try again.');
        }

        $user = $this->findOrCreate('joytree:' . $siteId, $email, (string) ($info['name'] ?? ''));

        if ($user->root_admin || $user->use_totp) {
            // Admins and accounts with two-factor on keep signing in the normal way.
            throw new DisplayException('This account must sign in with its panel password.');
        }

        $this->creditPayments($user, (array) ($info['payments'] ?? []));

        Activity::event('auth:sso-joytree')->withRequestMetadata()->subject($user)->log();

        return $this->sendLoginResponse($user, $request);
    }

    private function findOrCreate(string $externalId, string $email, string $name): User
    {
        $user = User::query()->where('external_id', $externalId)->first()
            ?? User::query()->where('email', $email)->first();

        if ($user) {
            if ($user->external_id === null) {
                $user->forceFill(['external_id' => $externalId])->save();
            }

            return $user;
        }

        $name = trim(preg_replace('/[^\p{L}\p{N} ._-]/u', '', $name)) ?: Str::before($email, '@');

        return DB::transaction(function () use ($externalId, $email, $name) {
            $user = new User();
            $user->forceFill([
                'uuid' => Uuid::uuid4()->toString(),
                'external_id' => $externalId,
                'username' => $this->freeUsername(Str::before($email, '@')),
                'email' => $email,
                'name_first' => Str::limit($name, 60, ''),
                'name_last' => 'User',
                // They never type this one; they come in through Joytree.
                'password' => $this->hasher->make(Str::random(48)),
            ])->save();

            $starting = (int) config('joytree_coins.starting_coins');
            if ($starting > 0) {
                $this->coins->credit($user, $starting, CoinTransaction::TYPE_SIGNUP_BONUS, 'Welcome bonus', null, 'signup:' . $user->id);
            }

            return $user;
        });
    }

    private function freeUsername(string $seed): string
    {
        $base = trim(preg_replace('/[^a-z0-9._-]/', '', mb_strtolower($seed)), '._-');
        $base = Str::limit($base !== '' ? $base : 'user', 24, '');
        if (mb_strlen($base) < 3 || in_array($base, config('joytree_coins.reserved_usernames'), true)) {
            $base = 'user' . $base;
        }

        $name = $base;
        while (User::query()->where('username', $name)->exists()) {
            $name = $base . random_int(100, 99999);
        }

        return $name;
    }

    /**
     * One ledger row per paid payment, keyed by the Paystack reference, so signing in twice never pays twice.
     *
     * @param array<int, mixed> $payments
     */
    private function creditPayments(User $user, array $payments): void
    {
        foreach ($payments as $payment) {
            $reference = (string) ($payment['reference'] ?? '');
            $plan = mb_strtolower((string) ($payment['plan'] ?? ''));
            $amount = (int) config('joytree_sso.plan_coins.' . $plan, 0);
            if ($reference === '' || mb_strlen($reference) > 120 || $amount <= 0) {
                continue;
            }

            $this->coins->credit(
                $user,
                $amount,
                CoinTransaction::TYPE_PURCHASE,
                'Joytree ' . ucfirst($plan) . ' plan',
                null,
                'joytree-payment:' . $reference
            );
        }
    }
}
