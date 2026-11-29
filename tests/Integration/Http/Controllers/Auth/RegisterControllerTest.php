<?php

namespace Pterodactyl\Tests\Integration\Http\Controllers\Auth;

use Pterodactyl\Models\User;
use Pterodactyl\Tests\Traits\Integration\CleansUpCoinData;
use Illuminate\Support\Facades\Hash;
use Pterodactyl\Models\CoinTransaction;
use Illuminate\Support\Facades\RateLimiter;
use Pterodactyl\Tests\Integration\Http\HttpTestCase;

class RegisterControllerTest extends HttpTestCase
{
    use CleansUpCoinData;

    public function setUp(): void
    {
        parent::setUp();

        config()->set('recaptcha.enabled', false);
        config()->set('joytree_coins.signup_enabled', true);
        config()->set('joytree_coins.starting_coins', 10);
        RateLimiter::clear('joytree-signup:127.0.0.1');
    }

    private function signup(array $overrides = [])
    {
        return $this->postJson(route('auth.post.register'), array_merge([
            'username' => 'newplayer',
            'password' => 'a-good-password',
            'password_confirmation' => 'a-good-password',
        ], $overrides));
    }

    public function testSignupCreatesAnAccountWithTheStartingCoinsAndLogsIn(): void
    {
        $response = $this->signup();

        $response->assertOk()->assertJsonPath('data.complete', true);

        $user = User::query()->where('username', 'newplayer')->firstOrFail();
        $this->assertSame('newplayer@users.joytree.invalid', $user->email);
        $this->assertTrue($user->hasPlaceholderEmail());
        $this->assertFalse($user->root_admin);
        $this->assertTrue(Hash::check('a-good-password', $user->password));
        $this->assertSame(10, $user->coins);
        $this->assertAuthenticatedAs($user);

        $bonus = $this->newTransactions()->sole();
        $this->assertSame(CoinTransaction::TYPE_SIGNUP_BONUS, $bonus->type);
        $this->assertSame(10, $bonus->amount);
        $this->assertSame(10, $bonus->balance_after);
    }

    public function testStartingCoinsFollowTheConfiguration(): void
    {
        config()->set('joytree_coins.starting_coins', 25);

        $this->signup()->assertOk();

        $this->assertSame(25, User::query()->where('username', 'newplayer')->value('coins'));
    }

    public function testZeroStartingCoinsWritesNoLedgerRow(): void
    {
        config()->set('joytree_coins.starting_coins', 0);

        $this->signup()->assertOk();

        $this->assertSame(0, $this->newTransactions()->count());
    }

    public function testUsernameIsStoredLowercaseAndTakenCaseInsensitively(): void
    {
        $this->signup(['username' => 'MixedCase'])->assertOk();
        $this->assertDatabaseHas('users', ['username' => 'mixedcase']);

        $this->app['auth']->guard()->logout();
        $this->signup(['username' => 'MIXEDCASE'])->assertStatus(422);
        $this->assertSame(1, User::query()->where('username', 'mixedcase')->count());
    }

    public function testTakenUsernameIsRefused(): void
    {
        User::factory()->create(['username' => 'newplayer']);

        $this->signup()->assertStatus(422);

        $this->assertSame(0, $this->newTransactions()->count());
    }

    public function testReservedUsernamesAreRefused(): void
    {
        $this->signup(['username' => 'Admin'])->assertStatus(422);
        $this->assertDatabaseMissing('users', ['username' => 'admin']);
    }

    public function testBadUsernamesAreRefused(): void
    {
        foreach (['ab', 'has space', '-leading', 'trailing-', 'in@valid', str_repeat('a', 33), ''] as $username) {
            $this->signup(['username' => $username])->assertStatus(422);
        }

        $this->assertSame(0, $this->newUsers()->count());
    }

    public function testWeakOrMismatchedPasswordsAreRefused(): void
    {
        $this->signup(['password' => 'short', 'password_confirmation' => 'short'])->assertStatus(422);
        $this->signup(['password_confirmation' => 'something-else'])->assertStatus(422);
        $this->signup(['username' => 'samesame1', 'password' => 'samesame1', 'password_confirmation' => 'samesame1'])
            ->assertStatus(422);

        $this->assertSame(0, $this->newUsers()->count());
    }

    public function testSignupCanBeSwitchedOff(): void
    {
        config()->set('joytree_coins.signup_enabled', false);

        $this->signup()->assertStatus(400);
        $this->get('/auth/register')->assertNotFound();

        $this->assertSame(0, $this->newUsers()->count());
    }

    public function testOneIpCannotCreateUnlimitedAccounts(): void
    {
        config()->set('joytree_coins.signup_per_hour', 2);

        $this->signup(['username' => 'first1'])->assertOk();
        $this->app['auth']->guard()->logout();
        $this->signup(['username' => 'second1'])->assertOk();
        $this->app['auth']->guard()->logout();
        $this->signup(['username' => 'third1'])->assertStatus(400);

        $this->assertSame(2, $this->newUsers()->count());
    }

    public function testNewAccountCanLogInWithOnlyTheUsername(): void
    {
        $this->signup()->assertOk();
        $this->app['auth']->guard()->logout();

        $this->postJson(route('auth.login'), ['user' => 'newplayer', 'password' => 'a-good-password'])
            ->assertOk()
            ->assertJsonPath('data.complete', true);
    }

    public function testForgotPasswordNeverMailsAPlaceholderAddress(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $this->signup()->assertOk();
        $this->app['auth']->guard()->logout();

        $this->postJson(route('auth.post.forgot-password'), ['email' => 'newplayer@users.joytree.invalid'])->assertOk();

        \Illuminate\Support\Facades\Notification::assertNothingSent();
    }
}
