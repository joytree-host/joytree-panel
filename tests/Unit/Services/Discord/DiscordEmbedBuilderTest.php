<?php

namespace Pterodactyl\Tests\Unit\Services\Discord;

use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;
use Pterodactyl\Services\Discord\CrashDetector;
use Pterodactyl\Services\Discord\DiscordEmbedBuilder;
use Pterodactyl\Services\Discord\DiscordWebhookClient;

class DiscordEmbedBuilderTest extends TestCase
{
    private CarbonImmutable $now;

    protected function setUp(): void
    {
        $this->now = CarbonImmutable::parse('2026-11-27 12:00:00', 'UTC');
    }

    public function testRunningStatusShowsUsage(): void
    {
        $embed = DiscordEmbedBuilder::status([
            'name' => 'Survival', 'icon' => '⛏️', 'state' => 'running', 'uptime_ms' => 93_784_000, 'cpu' => 12.34,
            'memory_bytes' => 1073741824, 'memory_limit_bytes' => 2147483648, 'disk_bytes' => 5368709120, 'disk_limit_bytes' => 0,
            'address' => 'play.example.com:25565',
        ], $this->now)['embeds'][0];

        $this->assertSame(0x3FB950, $embed['color']);
        $this->assertSame('⛏️ Survival', $embed['title']);
        $values = array_column($embed['fields'], 'value', 'name');
        $this->assertSame('🟢 Online', $values['Status']);
        $this->assertSame('1d 2h', $values['Uptime']);
        $this->assertSame('12.3%', $values['CPU']);
        $this->assertSame('1.0 GiB / 2.0 GiB', $values['Memory']);
        $this->assertSame('5.0 GiB / ∞', $values['Disk']);
        $this->assertSame('`play.example.com:25565`', $values['Address']);
        $this->assertSame('2026-11-27T12:00:00+00:00', $embed['timestamp']);
    }

    public function testOfflineStatusHidesLiveNumbersAndAddressIsOptIn(): void
    {
        $embed = DiscordEmbedBuilder::status(['name' => 'Survival', 'state' => 'offline'], $this->now)['embeds'][0];

        $this->assertSame(0xF85149, $embed['color']);
        $names = array_column($embed['fields'], 'name');
        $this->assertSame(['Status'], $names);
    }

    public function testServerNamesCannotInjectMarkdownOrOverflow(): void
    {
        $embed = DiscordEmbedBuilder::status(['name' => '**@everyone** [click](http://x) `' . str_repeat('a', 400), 'state' => 'offline'], $this->now)['embeds'][0];

        $this->assertStringNotContainsString('**', $embed['title']);
        $this->assertStringNotContainsString('[', $embed['title']);
        $this->assertStringNotContainsString('`', $embed['title']);
        $this->assertLessThanOrEqual(256, mb_strlen($embed['title']));
    }

    public function testAlertKindsHaveDistinctTitlesAndColours(): void
    {
        $seen = [];
        foreach ([CrashDetector::CRASHED, CrashDetector::RESTARTED, CrashDetector::UNREACHABLE, CrashDetector::RECOVERED, CrashDetector::NODE_RECOVERED] as $kind) {
            $embed = DiscordEmbedBuilder::alert(['name' => 'Survival'], $kind, $this->now)['embeds'][0];
            $seen[$embed['title']] = true;
            $this->assertStringContainsString('Survival', $embed['description']);
        }
        $this->assertCount(5, $seen);
        $this->assertSame(0xF85149, DiscordEmbedBuilder::alert(['name' => 'S'], CrashDetector::CRASHED, $this->now)['embeds'][0]['color']);
    }

    public function testRecoveryMentionsDowntime(): void
    {
        $embed = DiscordEmbedBuilder::alert(['name' => 'S'], CrashDetector::RECOVERED, $this->now, ['downtime_seconds' => 125])['embeds'][0];

        $this->assertStringContainsString('2m', $embed['description']);
    }

    public function testTheBrandComesFromThePanelNameAndDefaultsToJoytree(): void
    {
        $default = DiscordEmbedBuilder::status(['name' => 'S', 'state' => 'offline'], $this->now);
        $this->assertSame('JOYTREE', $default['username']);
        $this->assertStringStartsWith('JOYTREE ·', $default['embeds'][0]['footer']['text']);
        $this->assertSame('✅ JOYTREE is connected', DiscordEmbedBuilder::test($this->now)['embeds'][0]['title']);

        $custom = DiscordEmbedBuilder::alert(['name' => 'S'], CrashDetector::CRASHED, $this->now, [], 'My *Host*');
        $this->assertSame('My Host', $custom['username']);
        $this->assertStringStartsWith('My Host ·', $custom['embeds'][0]['footer']['text']);
    }

    public function testMentionsAreBuiltFromIdsOnly(): void
    {
        $this->assertNull(DiscordEmbedBuilder::mentions([], null));
        $this->assertSame('<@111111111111111111> <@&222222222222222222>', DiscordEmbedBuilder::mentions(['111111111111111111'], '222222222222222222'));
    }

    public function testDurationsAndBytes(): void
    {
        $this->assertSame('45s', DiscordEmbedBuilder::duration(45));
        $this->assertSame('5m', DiscordEmbedBuilder::duration(300));
        $this->assertSame('3h 2m', DiscordEmbedBuilder::duration(10920));
        $this->assertSame('0s', DiscordEmbedBuilder::duration(-5));
        $this->assertSame('512 B', DiscordEmbedBuilder::bytes(512));
        $this->assertSame('1.5 KiB', DiscordEmbedBuilder::bytes(1536));
    }

    public function testOnlyRealDiscordWebhookUrlsAreAccepted(): void
    {
        $id = '123456789012345678';
        $token = 'abcdefghijklmnopqrstuvwxyz_ABCDEF-0123456789';

        $this->assertTrue(DiscordWebhookClient::isValidWebhookUrl("https://discord.com/api/webhooks/$id/$token"));
        $this->assertTrue(DiscordWebhookClient::isValidWebhookUrl("https://discordapp.com/api/v10/webhooks/$id/$token"));
        $this->assertTrue(DiscordWebhookClient::isValidWebhookUrl("https://canary.discord.com/api/webhooks/$id/$token"));

        foreach ([
            "http://discord.com/api/webhooks/$id/$token",
            "https://discord.com.evil.example/api/webhooks/$id/$token",
            "https://evil.example/https://discord.com/api/webhooks/$id/$token",
            "https://discord.com@evil.example/api/webhooks/$id/$token",
            "https://discord.com/api/webhooks/$id/$token?x=1",
            "https://discord.com/api/webhooks/$id/$token/",
            "https://discord.com/api/webhooks/abc/$token",
            "https://localhost/api/webhooks/$id/$token",
            '', null,
        ] as $bad) {
            $this->assertFalse(DiscordWebhookClient::isValidWebhookUrl($bad), (string) $bad);
        }
    }
}
