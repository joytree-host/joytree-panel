<?php

namespace Pterodactyl\Tests\Integration\Api\Client;

use Pterodactyl\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Pterodactyl\Models\DiscordAccount;

class DiscordAccountControllerTest extends ClientApiIntegrationTestCase
{
    private function configure(): void
    {
        config()->set('services.discord.client_id', '444444444444444444');
        config()->set('services.discord.client_secret', 'shh');
        config()->set('app.url', 'https://panel.example.com');
    }

    private string $discordId = '555555555555555555';

    /**
     * One fake for the whole test: the router keeps the controller (and its HTTP client) between requests,
     * so a test changes what Discord answers by changing $discordId instead of faking again.
     */
    private function fakeDiscord(string $discordId = '555555555555555555'): void
    {
        $this->discordId = $discordId;
        Http::fake([
            'discord.com/api/v10/oauth2/token/revoke' => Http::response([], 200),
            'discord.com/api/v10/oauth2/token' => Http::response(['access_token' => 'tok'], 200),
            'discord.com/api/v10/users/@me' => fn () => Http::response(['id' => $this->discordId, 'username' => 'joy', 'global_name' => 'Joy', 'avatar' => 'abc123'], 200),
        ]);
    }

    /** Starts a link and returns the state Discord would hand back to the callback. */
    private function startLink(User $user): string
    {
        // a real request is a fresh process; in a test the guards would otherwise remember the previous user
        $this->app['auth']->forgetGuards();
        $response = $this->actingAs($user)->postJson('/api/client/account/discord/link')->assertOk();
        parse_str(parse_url($response->json('url'), PHP_URL_QUERY), $query);

        return $query['state'];
    }

    public function testStatusWhenNothingIsConfiguredOrLinked(): void
    {
        // independent of whatever keys the machine running the tests has in its .env
        config()->set('services.discord.client_id', null);
        config()->set('services.discord.client_secret', null);
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/api/client/account/discord')
            ->assertOk()->assertJsonPath('configured', false)->assertJsonPath('account', null);

        $this->actingAs($user)->postJson('/api/client/account/discord/link')->assertStatus(400);
    }

    public function testAuthorizeUrlAsksOnlyForIdentify(): void
    {
        $this->configure();
        $user = User::factory()->create();

        $url = $this->actingAs($user)->postJson('/api/client/account/discord/link')->assertOk()->json('url');
        parse_str(parse_url($url, PHP_URL_QUERY), $query);

        $this->assertStringStartsWith('https://discord.com/oauth2/authorize?', $url);
        $this->assertSame('identify', $query['scope']);
        $this->assertSame('444444444444444444', $query['client_id']);
        $this->assertSame('https://panel.example.com/account/discord/callback', $query['redirect_uri']);
        $this->assertSame(40, strlen($query['state']));
    }

    public function testFullLinkAndUnlinkFlow(): void
    {
        $this->configure();
        $this->fakeDiscord();
        $user = User::factory()->create();
        $state = $this->startLink($user);

        $this->actingAs($user, 'web')->get('/account/discord/callback?code=abc&state=' . $state)->assertRedirect('/account/discord?result=linked');

        $account = DiscordAccount::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame('555555555555555555', $account->discord_id);
        $this->assertSame('Joy', $account->username);
        // the OAuth token is not stored anywhere and is revoked right away
        $this->assertStringNotContainsString('tok', json_encode($account->getAttributes()));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/oauth2/token/revoke') && $r['token'] === 'tok');

        $this->actingAs($user)->getJson('/api/client/account/discord')
            ->assertOk()->assertJsonPath('account.username', 'Joy')
            ->assertJsonPath('account.avatar', 'https://cdn.discordapp.com/avatars/555555555555555555/abc123.png?size=128');

        $this->actingAs($user)->deleteJson('/api/client/account/discord')->assertNoContent();
        $this->assertDatabaseCount('discord_accounts', 0);
    }

    public function testAStateCanOnlyBeUsedOnceAndOnlyByWhoStartedIt(): void
    {
        $this->configure();
        $this->fakeDiscord();
        $user = User::factory()->create();
        $attacker = User::factory()->create();
        $state = $this->startLink($user);

        $this->actingAs($attacker, 'web')->get('/account/discord/callback?code=abc&state=' . $state)->assertRedirect('/account/discord?result=failed');
        $this->assertDatabaseCount('discord_accounts', 0);

        // the failed attempt used the state up
        $this->actingAs($user, 'web')->get('/account/discord/callback?code=abc&state=' . $state)->assertRedirect('/account/discord?result=failed');
        $this->assertDatabaseCount('discord_accounts', 0);

        $this->actingAs($user, 'web')->get('/account/discord/callback?code=abc&state=made-up')->assertRedirect('/account/discord?result=failed');
    }

    public function testADiscordAccountCannotBeSharedBetweenPanelUsers(): void
    {
        $this->configure();
        $this->fakeDiscord();
        $first = User::factory()->create();
        $second = User::factory()->create();

        $state = $this->startLink($first);
        $this->actingAs($first, 'web')->get('/account/discord/callback?code=abc&state=' . $state)->assertRedirect('/account/discord?result=linked');
        $state = $this->startLink($second);
        $this->actingAs($second, 'web')->get('/account/discord/callback?code=abc&state=' . $state)->assertRedirect('/account/discord?result=taken');

        $this->assertDatabaseCount('discord_accounts', 1);
    }

    public function testRefusingOnDiscordIsHandled(): void
    {
        $this->configure();
        $user = User::factory()->create();

        $this->actingAs($user, 'web')->get('/account/discord/callback?error=access_denied&state=x')->assertRedirect('/account/discord?result=denied');
        $this->actingAs($user, 'web')->get('/account/discord/callback')->assertRedirect('/account/discord?result=denied');
    }

    public function testRelinkingReplacesTheOldAccount(): void
    {
        $this->configure();
        $user = User::factory()->create();

        $this->fakeDiscord('555555555555555555');
        $state = $this->startLink($user);
        $this->actingAs($user, 'web')->get('/account/discord/callback?code=a&state=' . $state);
        $this->discordId = '666666666666666666';
        $state = $this->startLink($user);
        $this->actingAs($user, 'web')->get('/account/discord/callback?code=a&state=' . $state);

        $this->assertDatabaseCount('discord_accounts', 1);
        $this->assertSame('666666666666666666', $user->discordAccount()->first()->discord_id);
    }
}
