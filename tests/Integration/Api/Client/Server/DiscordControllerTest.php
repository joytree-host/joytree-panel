<?php

namespace Pterodactyl\Tests\Integration\Api\Client\Server;

use Pterodactyl\Models\Permission;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Pterodactyl\Models\ServerDiscordSetting;
use Pterodactyl\Tests\Integration\Api\Client\ClientApiIntegrationTestCase;

class DiscordControllerTest extends ClientApiIntegrationTestCase
{
    private const URL = 'https://discord.com/api/webhooks/123456789012345678/abcdefghijklmnopqrstuvwxyz_ABCDEF-0123456789';

    private function body(array $overrides = []): array
    {
        return $overrides + [
            'webhook_url' => self::URL, 'status_enabled' => true, 'alerts_enabled' => true,
            'show_address' => false, 'mention_owner' => false, 'mention_role_id' => null,
        ];
    }

    public function testDefaultsAreAllOff(): void
    {
        [$user, $server] = $this->generateTestAccount();

        $this->actingAs($user)->getJson("/api/client/servers/$server->uuid/discord")
            ->assertOk()
            ->assertJsonPath('webhook', null)
            ->assertJsonPath('status_enabled', false)
            ->assertJsonPath('alerts_enabled', false)
            ->assertJsonPath('owner_linked', false);
    }

    public function testSettingsAreSavedAndTheWebhookIsNeverSentBack(): void
    {
        [$user, $server] = $this->generateTestAccount();

        $response = $this->actingAs($user)->putJson("/api/client/servers/$server->uuid/discord", $this->body(['mention_role_id' => '333333333333333333']));

        $response->assertOk()->assertJsonPath('status_enabled', true)->assertJsonPath('mention_role_id', '333333333333333333');
        $this->assertStringNotContainsString('abcdefghijklmnopqrstuvwxyz', $response->getContent());
        $this->assertStringEndsWith('6789', $response->json('webhook'));

        $stored = ServerDiscordSetting::query()->where('server_id', $server->id)->firstOrFail();
        $this->assertSame(self::URL, $stored->webhook_url);

        // the saved webhook is kept when the field is left out
        $this->actingAs($user)->putJson("/api/client/servers/$server->uuid/discord", collect($this->body(['alerts_enabled' => false]))->except('webhook_url')->all())
            ->assertOk()->assertJsonPath('alerts_enabled', false);
        $this->assertSame(self::URL, $stored->fresh()->webhook_url);

        $this->actingAs($user)->getJson("/api/client/servers/$server->uuid/discord")->assertJsonMissingPath('webhook_url');
    }

    public function testOnlyRealDiscordWebhooksAreAccepted(): void
    {
        [$user, $server] = $this->generateTestAccount();

        foreach (['http://discord.com/api/webhooks/123456789012345678/abcdefghijklmnopqrstuvwxyz', 'https://evil.example/api/webhooks/123456789012345678/abcdefghijklmnopqrstuvwxyz', 'nonsense'] as $bad) {
            $this->actingAs($user)->putJson("/api/client/servers/$server->uuid/discord", $this->body(['webhook_url' => $bad]))
                ->assertStatus(422);
        }
        $this->assertDatabaseCount('server_discord_settings', 0);
    }

    public function testTurningFeaturesOnNeedsAWebhook(): void
    {
        [$user, $server] = $this->generateTestAccount();

        $this->actingAs($user)->putJson("/api/client/servers/$server->uuid/discord", $this->body(['webhook_url' => null]))
            ->assertStatus(400);
    }

    public function testChangingTheWebhookResetsTheLiveMessage(): void
    {
        [$user, $server] = $this->generateTestAccount();
        ServerDiscordSetting::query()->create([
            'server_id' => $server->id, 'webhook_url' => self::URL, 'status_enabled' => true,
            'status_message_id' => '999999999999999999', 'last_state' => 'running', 'incident_open' => true,
        ]);

        $other = 'https://discord.com/api/webhooks/223456789012345678/zbcdefghijklmnopqrstuvwxyz_ABCDEF-0123456789';
        $this->actingAs($user)->putJson("/api/client/servers/$server->uuid/discord", $this->body(['webhook_url' => $other]))->assertOk();

        $stored = ServerDiscordSetting::query()->where('server_id', $server->id)->firstOrFail();
        $this->assertNull($stored->status_message_id);
        $this->assertNull($stored->last_state);
        $this->assertFalse($stored->incident_open);
    }

    public function testPermissionIsRequiredToChangeButNotToView(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_CONTROL_CONSOLE]);

        $this->actingAs($user)->getJson("/api/client/servers/$server->uuid/discord")->assertOk();
        $this->actingAs($user)->putJson("/api/client/servers/$server->uuid/discord", $this->body())->assertForbidden();
        $this->actingAs($user)->postJson("/api/client/servers/$server->uuid/discord/test")->assertForbidden();
        $this->actingAs($user)->deleteJson("/api/client/servers/$server->uuid/discord")->assertForbidden();

        [$allowed, $server2] = $this->generateTestAccount([Permission::ACTION_SETTINGS_RENAME]);
        $this->actingAs($allowed)->putJson("/api/client/servers/$server2->uuid/discord", $this->body())->assertOk();
    }

    public function testAnotherUsersServerCannotBeTouched(): void
    {
        [$user] = $this->generateTestAccount();
        [, $foreign] = $this->generateTestAccount();

        $this->actingAs($user)->putJson("/api/client/servers/$foreign->uuid/discord", $this->body())->assertNotFound();
    }

    public function testTestMessageIsPostedToTheWebhook(): void
    {
        [$user, $server] = $this->generateTestAccount();
        Http::fake(['discord.com/*' => Http::response(['id' => '999999999999999999'], 200)]);

        $this->actingAs($user)->postJson("/api/client/servers/$server->uuid/discord/test")->assertStatus(400);

        ServerDiscordSetting::query()->create(['server_id' => $server->id, 'webhook_url' => self::URL]);
        $this->actingAs($user)->postJson("/api/client/servers/$server->uuid/discord/test")->assertNoContent();
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/webhooks/123456789012345678/') && $r['embeds'][0]['title'] === '✅ JOYTREE is connected');
    }

    public function testTestMessageExplainsADeletedWebhook(): void
    {
        [$user, $server] = $this->generateTestAccount();
        ServerDiscordSetting::query()->create(['server_id' => $server->id, 'webhook_url' => self::URL]);
        Http::fake(['discord.com/*' => Http::response(['code' => 10015], 404)]);

        $this->actingAs($user)->postJson("/api/client/servers/$server->uuid/discord/test")
            ->assertStatus(400)
            ->assertJsonPath('errors.0.detail', 'Discord says this webhook no longer exists. Create a new one in the channel settings.');
    }

    public function testRemovingTheIntegration(): void
    {
        [$user, $server] = $this->generateTestAccount();
        ServerDiscordSetting::query()->create(['server_id' => $server->id, 'webhook_url' => self::URL, 'status_enabled' => true]);

        $this->actingAs($user)->deleteJson("/api/client/servers/$server->uuid/discord")->assertNoContent();

        $this->assertDatabaseCount('server_discord_settings', 0);
    }
}
