<?php

namespace Pterodactyl\Tests\Integration\Http\Controllers\Auth;

use Pterodactyl\Models\User;
use Illuminate\Support\Facades\Http;
use Pterodactyl\Models\CoinTransaction;
use Pterodactyl\Tests\Integration\Http\HttpTestCase;
use Pterodactyl\Tests\Traits\Integration\CleansUpCoinData;

class JoytreeSsoControllerTest extends HttpTestCase
{
    use CleansUpCoinData;

    private string $ticket;

    public function setUp(): void
    {
        parent::setUp();

        config()->set('joytree_sso.site_url', 'https://site.test');
        config()->set('joytree_sso.shared_secret', 'secret');
        config()->set('joytree_sso.plan_coins', ['starter' => 50, 'pro' => 150]);
        config()->set('joytree_coins.starting_coins', 10);
        $this->ticket = str_repeat('a', 64);
    }

    private function fakeSite(array $overrides = []): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['https://site.test/*' => Http::response(array_merge([
            'ok' => true, 'id' => 'u1', 'email' => 'Ama.Mensah@Example.com', 'name' => 'Ama Mensah', 'emailVerified' => true,
            'payments' => [['reference' => 'ref_1', 'plan' => 'starter'], ['reference' => 'ref_2', 'plan' => 'pro']],
        ], $overrides))]);
    }

    private function sso(?string $ticket = null)
    {
        return $this->postJson(route('auth.post.sso'), ['ticket' => $ticket ?? $this->ticket]);
    }

    public function testFirstVisitCreatesTheAccountAndCreditsStartingCoinsAndPlans(): void
    {
        $this->fakeSite();

        $this->sso()->assertOk()->assertJsonPath('data.complete', true);

        $user = User::query()->where('email', 'ama.mensah@example.com')->firstOrFail();
        $this->assertSame('joytree:u1', $user->external_id);
        $this->assertSame('ama.mensah', $user->username);
        $this->assertSame(10 + 50 + 150, $user->coins);
        $this->assertAuthenticatedAs($user);
        Http::assertSent(fn ($r) => $r->hasHeader('x-sso-secret', 'secret') && $r['ticket'] === $this->ticket);
    }

    public function testSigningInAgainNeverPaysTwice(): void
    {
        $this->fakeSite();
        $this->sso()->assertOk();
        $this->app['auth']->guard()->logout();
        $this->sso()->assertOk();

        $this->assertSame(210, User::query()->where('external_id', 'joytree:u1')->value('coins'));
        $this->assertSame(3, $this->newTransactions()->count());
    }

    public function testANewPaymentIsCreditedOnTheNextVisit(): void
    {
        $this->fakeSite(['payments' => [['reference' => 'ref_1', 'plan' => 'starter']]]);
        $this->sso()->assertOk();
        $this->app['auth']->guard()->logout();
        $this->fakeSite(['payments' => [['reference' => 'ref_1', 'plan' => 'starter'], ['reference' => 'ref_3', 'plan' => 'starter']]]);
        $this->sso()->assertOk();

        $this->assertSame(10 + 50 + 50, User::query()->where('external_id', 'joytree:u1')->value('coins'));
        $this->assertSame(CoinTransaction::TYPE_PURCHASE, $this->newTransactions()->where('reference', 'joytree-payment:ref_3')->value('type'));
    }

    public function testAnExistingPanelAccountWithTheSameEmailIsLinked(): void
    {
        $existing = User::factory()->create(['email' => 'ama.mensah@example.com']);
        $this->fakeSite(['payments' => []]);

        $this->sso()->assertOk();

        $this->assertSame('joytree:u1', $existing->fresh()->external_id);
        $this->assertSame(1, User::query()->where('email', 'ama.mensah@example.com')->count());
    }

    public function testAdminsCannotSignInThisWay(): void
    {
        User::factory()->create(['email' => 'ama.mensah@example.com', 'root_admin' => true]);
        $this->fakeSite();

        $this->sso()->assertStatus(400)->assertSee('panel password');
        $this->assertGuest();
    }

    public function testARejectedTicketSignsNobodyIn(): void
    {
        Http::fake(['https://site.test/*' => Http::response(['error' => 'invalid_or_expired'], 400)]);

        $this->sso()->assertStatus(400);
        $this->assertGuest();
        $this->assertSame(0, $this->newUsers()->count());
    }

    public function testAMalformedTicketIsRefusedWithoutCallingTheSite(): void
    {
        Http::fake();

        $this->sso('nope')->assertStatus(400);
        Http::assertNothingSent();
    }

    public function testItIsOffWithoutASecret(): void
    {
        config()->set('joytree_sso.shared_secret', '');
        Http::fake();

        $this->sso()->assertStatus(400);
        Http::assertNothingSent();
    }
}
