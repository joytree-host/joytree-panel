<?php

namespace Pterodactyl\Services\Discord;

use Carbon\CarbonImmutable;
use Pterodactyl\Models\Task;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Schedule;
use Pterodactyl\Models\ActivityLog;
use Pterodactyl\Models\ServerDiscordSetting;
use Pterodactyl\Repositories\Wings\DaemonServerRepository;
use Pterodactyl\Exceptions\Service\Discord\DiscordWebhookException;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;

/**
 * JOYTREE: looks at one server, keeps its live status message up to date and sends crash alerts.
 */
class DiscordSyncService
{
    /** Wait this long between two crash alerts of the same server so a crash loop cannot flood a channel. */
    public const ALERT_COOLDOWN_SECONDS = 300;

    /** The node must fail this many checks in a row before it is called unreachable (one check per minute). */
    public const UNREACHABLE_AFTER_FAILURES = 3;

    /** Power events people (or the panel) trigger on purpose. */
    private const INTENTIONAL_EVENTS = [
        'server:power.start', 'server:power.stop', 'server:power.restart', 'server:power.kill',
        'server:backup.restore', 'server:reinstall', 'server:console.command',
    ];

    private const STOP_COMMANDS = ['stop', 'exit', 'quit', 'end', 'shutdown', 'save-all stop'];

    public function __construct(
        private DaemonServerRepository $daemon,
        private DiscordWebhookClient $webhook,
    ) {
    }

    public function sync(ServerDiscordSetting $settings): void
    {
        if (!$settings->isActive()) {
            return;
        }

        $now = CarbonImmutable::now();
        $server = $settings->server;
        $server->loadMissing(['allocation', 'appearance', 'user.discordAccount']);

        $snapshot = $this->snapshot($server, $settings);
        if ($snapshot === null) {
            // The node did not answer yet, but not often enough to call it down. Try again next minute.
            $settings->save();

            return;
        }

        try {
            if ($snapshot['checked']) {
                $this->alert($settings, $server, $snapshot, $now);
            }
            if ($settings->status_enabled) {
                $this->updateStatusMessage($settings, $server, $snapshot, $now);
            }
            $settings->last_error = null;
        } catch (DiscordWebhookException $exception) {
            if ($exception->isRateLimited()) {
                // Nothing is lost: the next minute's run simply tries again.
                return;
            }
            if ($exception->webhookIsGone()) {
                $settings->fill([
                    'webhook_url' => null, 'status_enabled' => false, 'alerts_enabled' => false,
                    'status_message_id' => null, 'incident_open' => false,
                    'last_error' => 'The webhook was deleted in Discord. Add a new webhook to turn this back on.',
                ]);
            } else {
                $settings->last_error = mb_substr($exception->getMessage(), 0, 190);
            }
        }

        $settings->last_state = $snapshot['state'];
        $settings->last_uptime = $snapshot['uptime_ms'];
        $settings->synced_at = $now;
        $settings->save();
    }

    /**
     * @return array<string, mixed>|null null when the node could not be reached but is not yet considered down
     */
    private function snapshot(Server $server, ServerDiscordSetting $settings): ?array
    {
        $base = [
            'name' => $server->name,
            'icon' => $server->appearance?->icon,
            'panel_url' => rtrim((string) config('app.url'), '/') . '/server/' . $server->uuidShort,
            'address' => $settings->show_address && $server->allocation ? $server->allocation->alias . ':' . $server->allocation->port : null,
            'uptime_ms' => null,
            'checked' => false,
        ];

        // States that only the panel knows about: nothing to ask the node, and no crash can be derived from them.
        if ($server->isSuspended()) {
            return array_merge($base, ['state' => 'suspended']);
        }
        if (!$server->isInstalled() || $server->status === Server::STATUS_RESTORING_BACKUP) {
            return array_merge($base, ['state' => 'installing']);
        }

        try {
            $details = $this->daemon->setServer($server)->getDetails();
        } catch (DaemonConnectionException) {
            $settings->failure_count = min(255, $settings->failure_count + 1);
            if ($settings->failure_count < self::UNREACHABLE_AFTER_FAILURES) {
                return null;
            }

            return array_merge($base, ['state' => 'unreachable', 'checked' => true]);
        }
        $settings->failure_count = 0;

        $usage = $details['utilization'] ?? [];
        $state = (string) ($details['state'] ?? $usage['state'] ?? 'offline');

        return array_merge($base, [
            'state' => $state,
            'uptime_ms' => isset($usage['uptime']) ? (int) $usage['uptime'] : null,
            'cpu' => $usage['cpu_absolute'] ?? null,
            'memory_bytes' => $usage['memory_bytes'] ?? null,
            'memory_limit_bytes' => $usage['memory_limit_bytes'] ?? null,
            'disk_bytes' => $usage['disk_bytes'] ?? null,
            'disk_limit_bytes' => (int) $server->disk * 1024 * 1024,
            'checked' => true,
        ]);
    }

    /**
     * @param array<string, mixed> $snapshot
     */
    private function alert(ServerDiscordSetting $settings, Server $server, array $snapshot, CarbonImmutable $now): void
    {
        if (!$settings->alerts_enabled) {
            $settings->incident_open = false;

            return;
        }

        $kind = CrashDetector::evaluate(
            $settings->last_state,
            $settings->last_uptime,
            $snapshot['state'],
            $snapshot['uptime_ms'],
            false,
            $settings->incident_open,
        );

        // Only look in the activity log when something looks wrong: most checks never touch it.
        if (in_array($kind, [CrashDetector::CRASHED, CrashDetector::RESTARTED], true) && $this->wasIntentional($server, $settings, $now)) {
            $kind = null;
        }
        if ($kind === null) {
            return;
        }

        $isRecovery = in_array($kind, [CrashDetector::RECOVERED, CrashDetector::NODE_RECOVERED], true);
        if (!$isRecovery && $settings->last_alert_at && $settings->last_alert_at->diffInSeconds($now, true) < self::ALERT_COOLDOWN_SECONDS) {
            return;
        }

        $mention = null;
        $users = [];
        $roles = [];
        if (!$isRecovery) {
            if ($settings->mention_owner && ($discordId = $server->user->discordAccount?->discord_id)) {
                $users[] = $discordId;
            }
            if ($settings->mention_role_id) {
                $roles[] = $settings->mention_role_id;
            }
            $mention = DiscordEmbedBuilder::mentions($users, $settings->mention_role_id);
        }

        $payload = DiscordEmbedBuilder::alert($snapshot, $kind, $now, [
            'mention' => $mention,
            'allowed_users' => $users,
            'allowed_roles' => $roles,
            'downtime_seconds' => $isRecovery && $settings->last_alert_at ? $settings->last_alert_at->diffInSeconds($now, true) : null,
        ], (string) config('app.name'));
        $this->webhook->send($settings->webhook_url, $payload);

        if ($isRecovery) {
            $settings->incident_open = false;
        } else {
            $settings->last_alert_at = $now;
            $settings->incident_open = in_array($kind, [CrashDetector::CRASHED, CrashDetector::UNREACHABLE], true);
        }
    }

    /**
     * @param array<string, mixed> $snapshot
     */
    private function updateStatusMessage(ServerDiscordSetting $settings, Server $server, array $snapshot, CarbonImmutable $now): void
    {
        $payload = DiscordEmbedBuilder::status($snapshot, $now, (string) config('app.name'));

        if ($settings->status_message_id) {
            try {
                $this->webhook->edit($settings->webhook_url, $settings->status_message_id, $payload);

                return;
            } catch (DiscordWebhookException $exception) {
                if (!$exception->messageIsGone()) {
                    throw $exception;
                }
                // someone deleted the message: post a fresh one below
            }
        }

        $settings->status_message_id = $this->webhook->send($settings->webhook_url, $payload);
    }

    /**
     * True if a person, a schedule, a backup restore or a reinstall stopped or restarted the server since the last check,
     * so it should not be reported as a crash.
     */
    private function wasIntentional(Server $server, ServerDiscordSetting $settings, CarbonImmutable $now): bool
    {
        // A little before the previous check, because shutting down can take a while.
        $since = ($settings->synced_at ?? $now->subMinutes(5))->subMinutes(2);

        $events = ActivityLog::query()
            ->whereIn('event', self::INTENTIONAL_EVENTS)
            ->where('timestamp', '>=', $since)
            ->whereHas('subjects', fn ($query) => $query
                ->where('subject_type', $server->getMorphClass())
                ->where('subject_id', $server->id))
            ->get(['event', 'properties']);

        foreach ($events as $event) {
            if ($event->event !== 'server:console.command') {
                return true;
            }
            // typing "stop" in the console is a deliberate stop; any other command is not
            if (in_array(strtolower(trim((string) ($event->properties['command'] ?? ''))), self::STOP_COMMANDS, true)) {
                return true;
            }
        }

        // Scheduled power actions leave no activity log entry, so look at the schedules themselves. A schedule can
        // delay its tasks, so give it a wider window (this can hide a real crash for a few minutes after one ran).
        return Schedule::query()
            ->where('server_id', $server->id)
            ->where('last_run_at', '>=', $now->subMinutes(10))
            ->whereHas('tasks', fn ($query) => $query->where('action', Task::ACTION_POWER))
            ->exists();
    }
}
