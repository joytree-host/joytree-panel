<?php

namespace Pterodactyl\Http\Controllers\Auth;

use Ramsey\Uuid\Uuid;
use Illuminate\Http\Request;
use Pterodactyl\Models\User;
use Illuminate\Validation\Rule;
use Pterodactyl\Rules\Username;
use Illuminate\Http\JsonResponse;
use Pterodactyl\Facades\Activity;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\CoinTransaction;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Pterodactyl\Services\Coins\CoinService;
use Pterodactyl\Exceptions\DisplayException;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Joytree: public signup with only a username and a password. The account gets a made-up email address (nothing is
 * ever sent to it) and the starting coins, and the visitor is logged straight in.
 */
class RegisterController extends AbstractLoginController
{
    public function __construct(private Hasher $hasher, private CoinService $coins)
    {
        parent::__construct();
    }

    /**
     * Hand the page over to React, like the other auth routes.
     */
    public function index(): View
    {
        abort_unless(config('joytree_coins.signup_enabled'), 404);

        return view('templates/auth.core');
    }

    /**
     * @throws \Pterodactyl\Exceptions\DisplayException
     * @throws \Illuminate\Validation\ValidationException
     */
    public function register(Request $request): JsonResponse
    {
        if (!config('joytree_coins.signup_enabled')) {
            throw new DisplayException('Signing up is turned off right now.');
        }

        // Limit how many accounts one IP address can make per hour, so free coins cannot be farmed. Only successful
        // signups count, so typing a taken username a few times never locks anybody out.
        $limitKey = 'joytree-signup:' . $request->ip();
        $limit = max(1, (int) config('joytree_coins.signup_per_hour'));
        if (RateLimiter::tooManyAttempts($limitKey, $limit)) {
            throw new DisplayException('Too many accounts were created from this connection. Please try again later.');
        }

        // Usernames are stored lowercase, so check them lowercase too, otherwise "Joy" and "joy" would both pass.
        $request->merge(['username' => mb_strtolower(trim((string) $request->input('username')))]);

        $data = $request->validate([
            'username' => [
                'required', 'string', 'min:3', 'max:32', new Username(),
                Rule::notIn(config('joytree_coins.reserved_usernames')),
                'unique:users,username',
            ],
            'password' => ['required', 'string', 'min:8', 'max:128', 'confirmed', 'different:username'],
        ], [
            'username.not_in' => 'That username is not available.',
            'username.unique' => 'That username is already taken.',
        ]);

        try {
            $user = DB::transaction(function () use ($data) {
                $user = new User();
                $user->forceFill([
                    'uuid' => Uuid::uuid4()->toString(),
                    'username' => $data['username'],
                    'email' => $data['username'] . '@' . config('joytree_coins.placeholder_email_domain'),
                    'name_first' => $data['username'],
                    'name_last' => 'User',
                    'password' => $this->hasher->make($data['password']),
                ])->save();

                $starting = (int) config('joytree_coins.starting_coins');
                if ($starting > 0) {
                    // The reference makes the bonus idempotent: one signup bonus per account, ever.
                    $this->coins->credit(
                        $user,
                        $starting,
                        CoinTransaction::TYPE_SIGNUP_BONUS,
                        'Welcome bonus',
                        null,
                        'signup:' . $user->id
                    );
                }

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            // Somebody else took the name between the check above and the insert.
            throw ValidationException::withMessages(['username' => 'That username is already taken.']);
        }

        RateLimiter::hit($limitKey, 3600);

        Activity::event('auth:register')->withRequestMetadata()->subject($user)->property('username', $user->username)->log();

        return $this->sendLoginResponse($user, $request);
    }
}
