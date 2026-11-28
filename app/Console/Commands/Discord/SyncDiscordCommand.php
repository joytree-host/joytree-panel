<?php

namespace Pterodactyl\Console\Commands\Discord;

use Illuminate\Console\Command;
use Pterodactyl\Models\ServerDiscordSetting;
use Pterodactyl\Services\Discord\DiscordSyncService;

/**
 * JOYTREE: refreshes every live status embed and sends crash alerts. Runs every minute from the scheduler.
 */
class SyncDiscordCommand extends Command
{
    /** Stop starting new servers after this many seconds so one slow run never overlaps the next minute. */
    private const MAX_RUNTIME_SECONDS = 50;

    protected $signature = 'p:discord:sync';

    protected $description = 'Update Discord status messages and send crash alerts for servers with the Discord integration enabled.';

    public function handle(DiscordSyncService $service): int
    {
        $started = microtime(true);
        $done = 0;

        // Servers that were checked the longest ago go first, so nobody starves when a run is cut short.
        $query = ServerDiscordSetting::query()
            ->with('server')
            ->whereNotNull('webhook_url')
            ->where(fn ($q) => $q->where('status_enabled', true)->orWhere('alerts_enabled', true))
            ->orderByRaw('synced_at IS NOT NULL')
            ->orderBy('synced_at');

        foreach ($query->limit(1000)->get() as $settings) {
            if (microtime(true) - $started > self::MAX_RUNTIME_SECONDS) {
                $this->warn('Time limit reached, the rest will be checked in the next run.');
                break;
            }
            try {
                $service->sync($settings);
                ++$done;
            } catch (\Throwable $exception) {
                // One broken server must never stop the others.
                report($exception);
            }
        }

        $this->info(sprintf('Checked %d server(s).', $done));

        return self::SUCCESS;
    }
}
