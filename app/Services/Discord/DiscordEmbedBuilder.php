<?php

namespace Pterodactyl\Services\Discord;

use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * JOYTREE: builds the Discord messages. Pure functions, nothing here touches the database or the network.
 * The colours are the GitHub status palette so the embeds match the panel.
 */
class DiscordEmbedBuilder
{
    /** Used when no panel name is passed in; the panel passes its configured name (APP_NAME). */
    public const BRAND = 'JOYTREE';

    public const COLOURS = [
        'running' => 0x3FB950,
        'starting' => 0xD29922,
        'stopping' => 0xDB6D28,
        'offline' => 0xF85149,
        'unreachable' => 0x6E7681,
        'suspended' => 0x8957E5,
        'installing' => 0x58A6FF,
    ];

    private const LABELS = [
        'running' => '🟢 Online',
        'starting' => '🟡 Starting',
        'stopping' => '🟠 Stopping',
        'offline' => '🔴 Offline',
        'unreachable' => '⚫ Node unreachable',
        'suspended' => '⏸️ Suspended',
        'installing' => '🛠️ Installing',
    ];

    /**
     * @param array{
     *   name: string, icon?: string|null, state: string, uptime_ms?: int|null, cpu?: float|null,
     *   memory_bytes?: int|null, memory_limit_bytes?: int|null, disk_bytes?: int|null, disk_limit_bytes?: int|null,
     *   address?: string|null, panel_url?: string|null,
     * } $server
     *
     * @return array<string, mixed> a Discord webhook payload
     */
    public static function status(array $server, CarbonInterface $now, string $brand = self::BRAND): array
    {
        $state = $server['state'];
        $fields = [['name' => 'Status', 'value' => self::LABELS[$state] ?? Str::headline($state), 'inline' => true]];

        if ($state === 'running') {
            if (isset($server['uptime_ms'])) {
                $fields[] = ['name' => 'Uptime', 'value' => self::duration((int) floor($server['uptime_ms'] / 1000)), 'inline' => true];
            }
            if (isset($server['cpu'])) {
                $fields[] = ['name' => 'CPU', 'value' => number_format((float) $server['cpu'], 1) . '%', 'inline' => true];
            }
            if (isset($server['memory_bytes'])) {
                $fields[] = ['name' => 'Memory', 'value' => self::usage($server['memory_bytes'], $server['memory_limit_bytes'] ?? 0), 'inline' => true];
            }
        }
        if (isset($server['disk_bytes']) && $state !== 'unreachable') {
            $fields[] = ['name' => 'Disk', 'value' => self::usage($server['disk_bytes'], $server['disk_limit_bytes'] ?? 0), 'inline' => true];
        }
        if (!empty($server['address'])) {
            $fields[] = ['name' => 'Address', 'value' => '`' . self::plain($server['address'], 100) . '`', 'inline' => true];
        }

        return [
            'username' => self::plain($brand, 80),
            'embeds' => [[
                'title' => self::title($server),
                'url' => $server['panel_url'] ?? null,
                'color' => self::COLOURS[$state] ?? 0x6E7681,
                'fields' => $fields,
                'footer' => ['text' => self::plain($brand, 60) . ' · live status, refreshed every minute'],
                'timestamp' => $now->toIso8601String(),
            ]],
        ];
    }

    /**
     * @param array{name: string, icon?: string|null, panel_url?: string|null} $server
     * @param string $kind one of the CrashDetector constants
     * @param array{mention?: string|null, allowed_users?: list<string>, allowed_roles?: list<string>, downtime_seconds?: int|null} $options
     *
     * @return array<string, mixed>
     */
    public static function alert(array $server, string $kind, CarbonInterface $now, array $options = [], string $brand = self::BRAND): array
    {
        [$heading, $text, $colour] = match ($kind) {
            CrashDetector::CRASHED => ['🚨 Server stopped unexpectedly', 'The server went offline and nobody asked it to. Check the console for the reason.', 0xF85149],
            CrashDetector::RESTARTED => ['⚠️ Server restarted by itself', 'The server process ended and was brought back up automatically.', 0xD29922],
            CrashDetector::UNREACHABLE => ['⚫ Node unreachable', 'The panel cannot reach the node this server runs on. The server may still be running.', 0x6E7681],
            CrashDetector::NODE_RECOVERED => ['✅ Node reachable again', 'The panel can talk to the node again.', 0x3FB950],
            default => ['✅ Server is back online', 'The server is running again.', 0x3FB950],
        };

        if (!empty($options['downtime_seconds']) && in_array($kind, [CrashDetector::RECOVERED, CrashDetector::NODE_RECOVERED], true)) {
            $text .= ' It was down for about ' . self::duration((int) $options['downtime_seconds']) . '.';
        }

        $payload = [
            'username' => self::plain($brand, 80),
            'embeds' => [[
                'title' => $heading,
                'description' => '**' . self::title($server) . "**\n" . $text,
                'url' => $server['panel_url'] ?? null,
                'color' => $colour,
                'footer' => ['text' => self::plain($brand, 60) . ' · crash alerts'],
                'timestamp' => $now->toIso8601String(),
            ]],
            'allowed_mentions' => [
                'users' => $options['allowed_users'] ?? [],
                'roles' => $options['allowed_roles'] ?? [],
            ],
        ];

        if (!empty($options['mention'])) {
            $payload['content'] = $options['mention'];
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    public static function test(CarbonInterface $now, string $brand = self::BRAND): array
    {
        return [
            'username' => self::plain($brand, 80),
            'embeds' => [[
                'title' => '✅ ' . self::plain($brand, 60) . ' is connected',
                'description' => 'This channel will receive the live status and crash alerts of the server you linked it to.',
                'color' => 0x3FB950,
                'timestamp' => $now->toIso8601String(),
            ]],
        ];
    }

    /**
     * "<@id>" and "<@&id>" mention strings for the people and roles that were allowed to be pinged.
     *
     * @param list<string> $userIds
     */
    public static function mentions(array $userIds, ?string $roleId): ?string
    {
        $parts = [];
        foreach ($userIds as $id) {
            $parts[] = '<@' . $id . '>';
        }
        if ($roleId) {
            $parts[] = '<@&' . $roleId . '>';
        }

        return $parts ? implode(' ', $parts) : null;
    }

    public static function duration(int $seconds): string
    {
        $seconds = max(0, $seconds);
        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        if ($days > 0) {
            return sprintf('%dd %dh', $days, $hours);
        }
        if ($hours > 0) {
            return sprintf('%dh %dm', $hours, $minutes);
        }
        if ($minutes > 0) {
            return sprintf('%dm', $minutes);
        }

        return sprintf('%ds', $seconds);
    }

    public static function bytes(int|float $bytes): string
    {
        $units = ['B', 'KiB', 'MiB', 'GiB', 'TiB'];
        $i = 0;
        $bytes = max(0, (float) $bytes);
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            ++$i;
        }

        return ($i === 0 ? (string) (int) $bytes : number_format($bytes, 1)) . ' ' . $units[$i];
    }

    private static function usage(int|float $used, int|float $limit): string
    {
        return $limit > 0 ? self::bytes($used) . ' / ' . self::bytes($limit) : self::bytes($used) . ' / ∞';
    }

    /**
     * Server names are typed by users: strip markdown so they cannot restyle or break the embed.
     */
    private static function plain(string $text, int $max): string
    {
        $text = preg_replace('/[\x00-\x1F\x7F`*_~|>\\\\\[\]]/u', '', $text) ?? '';

        return Str::limit(trim($text), $max, '…');
    }

    /**
     * @param array{name: string, icon?: string|null} $server
     */
    private static function title(array $server): string
    {
        $icon = !empty($server['icon']) ? self::plain($server['icon'], 16) . ' ' : '';

        return Str::limit($icon . self::plain($server['name'], 200), 250, '…');
    }
}
