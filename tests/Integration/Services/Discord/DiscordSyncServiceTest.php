<?php

namespace Pterodactyl\Tests\Integration\Services\Discord;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Pterodactyl\Models\Task;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Schedule;
use Pterodactyl\Facades\Activity;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Pterodactyl\Models\DiscordAccount;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request as PsrRequest;
use Pterodactyl\Models\ServerDiscordSetting;
use Pterodactyl\Services\Discord\DiscordSyncService;
use Pterodactyl\Tests\Integration\IntegrationTestCase;
use Pterodactyl\Repositories\Wings\DaemonServerRepository;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;

class DiscordSyncServiceTest extends IntegrationTestCase
{
    private const URL = 'https://discord.com/api/webhooks/123456789012345678/abcdefghijklmnopqrstuvwxyz_ABCDEF-0123456789';
    private const MESSAGE = '999999999999999999';

    private ?array $details = null;

    private Server $server;

    public function setUp(): void
    {
        parent::setUp();

        $this->server = $this->createServerModel();
        $this->details = $this->details('running', 600000);

        $repository = \Mockery::mock(DaemonServerRepository::class);
        $repository->shouldReceive('setServer')->andReturnSelf();
        $repository->shouldReceive('getDetails')->andReturnUsing(function () {
            if ($this->details === null) {
                throw new DaemonConnectionException(new ConnectException('down', new PsrRequest('GET', '/')));
            }

            return $this->details;
        });
        $this->app->instance(DaemonServerRepository::class, $repository);

        Http::fake(['discord.com/*' => Http::response(['id' => self::MESSAGE], 200)]);
    }

    /** Http::fake() keeps the first matching stub, so a test that wants different answers starts from a clean factory. */
    private function fakeDiscord(array $stubs): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake($stubs);
    }

    private function details(string $state, int $uptime): array
    {
        return ['state' => $state, 'is_suspended' => false, 'utilization' => [
            'state' => $state, 'uptime' => $uptime, 'cpu_absolute' => 5.5,
            'memory_bytes' => 1048576, 'memory_limit_bytes' => 2097152, 'disk_bytes' => 1048576,
        ]];
    }

    private function settings(array $attributes = []): ServerDiscordSetting
    {
        return ServerDiscordSetting::query()->create($attributes + [
            'server_id' => $this->server->id,
            'webhook_url' => self::URL,
            'status_enabled' => false,
            'alerts_enabled' => true,
        ]);
    }

    private function sync(ServerDiscordSetting $settings): ServerDiscordSetting
    {
        $this->app->make(DiscordSyncService::class)->sync($settings->fresh(['server']));

        return $settings->fresh();
    }

    /** @return list<Request> */
    private function sent(): array
    {
        return Http::recorded()->map(fn ($pair) => $pair[0])->values()->all();
    }

    public function testStatusMessageIsPostedOnceAndThenEdited(): void
    {
        $settings = $this->settings(['status_enabled' => true, 'alerts_enabled' => false]);

        $settings = $this->sync($settings);
        $this->assertSame(self::MESSAGE, $settings->status_message_id);
        $this->assertSame('running', $settings->last_state);

        $this->sync($settings);

        $requests = $this->sent();
        $this->assertCount(2, $requests);
        $this->assertSame('POST', $requests[0]->method());
        $this->assertSame('PATCH', $requests[1]->method());
        $this->assertStringEndsWith('/messages/' . self::MESSAGE, $requests[1]->url());
        $this->assertSame($this->server->name, $requests[0]['embeds'][0]['title']);
        $this->assertSame(rtrim(config('app.url'), '/') . '/server/' . $this->server->uuidShort, $requests[0]['embeds'][0]['url']);
    }

    public function testDeletedStatusMessageIsPostedAgain(): void
    {
        $settings = $this->settings(['status_enabled' => true, 'alerts_enabled' => false, 'status_message_id' => '111111111111111111']);
        $this->fakeDiscord([
            'discord.com/*/messages/*' => Http::response(['code' => 10008], 404),
            'discord.com/*' => Http::response(['id' => self::MESSAGE], 200),
        ]);

        $settings = $this->sync($settings);

        $this->assertSame(self::MESSAGE, $settings->status_message_id);
    }

    public function testNothingIsSentWhenDisabled(): void
    {
        $this->sync($this->settings(['status_enabled' => false, 'alerts_enabled' => false]));

        Http::assertNothingSent();
    }

    public function testUnexpectedStopSendsACrashAlert(): void
    {
        $settings = $this->settings(['last_state' => 'running', 'last_uptime' => 600000]);
        $this->details = $this->details('offline', 0);

        $settings = $this->sync($settings);

        $this->assertCount(1, $this->sent());
        $this->assertSame('🚨 Server stopped unexpectedly', $this->sent()[0]['embeds'][0]['title']);
        $this->assertTrue($settings->incident_open);
        $this->assertNotNull($settings->last_alert_at);
    }

    public function testStoppingFromThePanelIsNotACrash(): void
    {
        $user = $this->server->user;
        $settings = $this->settings(['last_state' => 'running', 'last_uptime' => 600000, 'synced_at' => CarbonImmutable::now()->subMinute()]);
        Activity::event('server:power.stop')->actor($user)->subject($this->server)->log();
        $this->details = $this->details('offline', 0);

        $settings = $this->sync($settings);

        Http::assertNothingSent();
        $this->assertFalse($settings->incident_open);
        $this->assertSame('offline', $settings->last_state);
    }

    public function testTypingStopInTheConsoleIsNotACrashButOtherCommandsDoNotExcuseOne(): void
    {
        $user = $this->server->user;
        $this->details = $this->details('offline', 0);

        $settings = $this->settings(['last_state' => 'running', 'last_uptime' => 600000, 'synced_at' => CarbonImmutable::now()->subMinute()]);
        Activity::event('server:console.command')->actor($user)->subject($this->server)->property('command', ' STOP ')->log();
        $this->sync($settings);
        Http::assertNothingSent();

        $settings->fresh()->update(['last_state' => 'running', 'incident_open' => false]);
        ActivityLogCleaner::clear();
        Activity::event('server:console.command')->actor($user)->subject($this->server)->property('command', 'say hello')->log();
        $this->sync($settings);
        $this->assertCount(1, $this->sent());
    }

    public function testScheduledPowerActionsAreNotACrash(): void
    {
        $settings = $this->settings(['last_state' => 'running', 'last_uptime' => 600000]);
        $schedule = Schedule::factory()->create(['server_id' => $this->server->id, 'last_run_at' => Carbon::now()->subMinutes(2)]);
        Task::factory()->create(['schedule_id' => $schedule->id, 'action' => 'power', 'payload' => 'restart']);
        $this->details = $this->details('starting', 0);

        $this->sync($settings);

        Http::assertNothingSent();
    }

    public function testASilentAutoRestartIsReportedFromTheUptimeCounter(): void
    {
        $settings = $this->settings(['last_state' => 'running', 'last_uptime' => 900000]);
        $this->details = $this->details('running', 15000);

        $settings = $this->sync($settings);

        $this->assertSame('⚠️ Server restarted by itself', $this->sent()[0]['embeds'][0]['title']);
        $this->assertFalse($settings->incident_open);
    }

    public function testAlertsAreRateLimitedPerServer(): void
    {
        $settings = $this->settings(['last_state' => 'running', 'last_uptime' => 600000]);
        $this->details = $this->details('offline', 0);
        $settings = $this->sync($settings);

        // it comes back and crashes again two minutes later
        $settings->fresh()->update(['last_state' => 'running', 'incident_open' => false]);
        Carbon::setTestNow(Carbon::now()->addMinutes(2));
        CarbonImmutable::setTestNow(CarbonImmutable::now());
        $settings = $this->sync($settings);
        $this->assertCount(1, $this->sent());

        $settings->fresh()->update(['last_state' => 'running', 'incident_open' => false]);
        Carbon::setTestNow(Carbon::now()->addMinutes(6));
        CarbonImmutable::setTestNow(CarbonImmutable::now());
        $this->sync($settings);
        $this->assertCount(2, $this->sent());
    }

    public function testRecoveryIsAnnouncedWithTheDowntime(): void
    {
        $settings = $this->settings([
            'last_state' => 'offline', 'incident_open' => true, 'last_alert_at' => CarbonImmutable::now()->subSeconds(190),
        ]);
        $this->details = $this->details('running', 4000);

        $settings = $this->sync($settings);

        $embed = $this->sent()[0]['embeds'][0];
        $this->assertSame('✅ Server is back online', $embed['title']);
        $this->assertStringContainsString('3m', $embed['description']);
        $this->assertFalse($settings->incident_open);
    }

    public function testUnreachableNodeNeedsThreeFailedChecks(): void
    {
        $settings = $this->settings(['last_state' => 'running', 'last_uptime' => 600000]);
        $this->details = null;

        $settings = $this->sync($settings);
        $settings = $this->sync($settings);
        Http::assertNothingSent();
        $this->assertSame(2, $settings->failure_count);
        $this->assertSame('running', $settings->last_state);

        $settings = $this->sync($settings);
        $this->assertSame('⚫ Node unreachable', $this->sent()[0]['embeds'][0]['title']);
        $this->assertSame('unreachable', $settings->last_state);
        $this->assertTrue($settings->incident_open);

        $this->details = $this->details('running', 1000);
        $settings = $this->sync($settings);
        $this->assertSame('✅ Node reachable again', $this->sent()[1]['embeds'][0]['title']);
        $this->assertSame(0, $settings->failure_count);
    }

    public function testOwnerAndRoleAreMentionedOnlyWhenAsked(): void
    {
        DiscordAccount::query()->create(['user_id' => $this->server->owner_id, 'discord_id' => '222222222222222222', 'username' => 'owner']);
        $settings = $this->settings([
            'last_state' => 'running', 'last_uptime' => 600000, 'mention_owner' => true, 'mention_role_id' => '333333333333333333',
        ]);
        $this->details = $this->details('offline', 0);

        $this->sync($settings);

        $request = $this->sent()[0];
        $this->assertSame('<@222222222222222222> <@&333333333333333333>', $request['content']);
        $this->assertSame(['parse' => [], 'users' => ['222222222222222222'], 'roles' => ['333333333333333333']], $request['allowed_mentions']);
    }

    public function testDeletedWebhookSwitchesTheIntegrationOffWithAReason(): void
    {
        $settings = $this->settings(['status_enabled' => true]);
        $this->fakeDiscord(['discord.com/*' => Http::response(['code' => 10015], 404)]);

        $settings = $this->sync($settings);

        $this->assertNull($settings->webhook_url);
        $this->assertFalse($settings->status_enabled);
        $this->assertFalse($settings->alerts_enabled);
        $this->assertStringContainsString('deleted in Discord', $settings->last_error);
    }

    public function testRateLimitingSkipsTheRunWithoutLosingState(): void
    {
        $settings = $this->settings(['status_enabled' => true, 'alerts_enabled' => false, 'last_state' => 'offline']);
        $this->fakeDiscord(['discord.com/*' => Http::response(['retry_after' => 3], 429)]);

        $settings = $this->sync($settings);

        $this->assertSame('offline', $settings->last_state);
        $this->assertNotNull($settings->webhook_url);
        $this->assertNull($settings->last_error);
    }

    public function testSuspendedServersAreShownButNeverAlerted(): void
    {
        $this->server->update(['status' => Server::STATUS_SUSPENDED]);
        $settings = $this->settings(['status_enabled' => true, 'last_state' => 'running']);

        $settings = $this->sync($settings);

        $this->assertSame('suspended', $settings->last_state);
        $this->assertCount(1, $this->sent());
        $this->assertSame('⏸️ Suspended', $this->sent()[0]['embeds'][0]['fields'][0]['value']);
    }

    public function testWebhookUrlIsEncryptedAtRest(): void
    {
        $settings = $this->settings();

        $raw = \DB::table('server_discord_settings')->where('id', $settings->id)->value('webhook_url');
        $this->assertStringNotContainsString('discord.com', $raw);
        $this->assertSame(self::URL, $settings->fresh()->webhook_url);
    }
}

/** Small helper so the console-command test can start from a clean activity log. */
class ActivityLogCleaner
{
    public static function clear(): void
    {
        \Pterodactyl\Models\ActivityLog::query()->delete();
    }
}
