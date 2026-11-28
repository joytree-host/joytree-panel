<?php

namespace Pterodactyl\Services\Discord;

/**
 * JOYTREE: decides, from two consecutive looks at a server, whether something worth an alert happened.
 * Pure logic with no database or network access so every rule can be unit tested.
 */
class CrashDetector
{
    public const CRASHED = 'crashed';
    public const RESTARTED = 'restarted';
    public const UNREACHABLE = 'unreachable';
    public const RECOVERED = 'recovered';
    public const NODE_RECOVERED = 'node_recovered';

    /** Wings reports uptime in milliseconds; this much of a drop is not treated as a restart (clock jitter). */
    private const UPTIME_SLACK_MS = 5000;

    /**
     * @param string|null $previousState state at the last check (null on the very first check)
     * @param int|null $previousUptime uptime in ms at the last check
     * @param string $state state now: running, starting, stopping, offline or unreachable
     * @param int|null $uptime uptime in ms now
     * @param bool $intentional true if a person, a schedule, a restore or a reinstall stopped or restarted it since the last check
     * @param bool $incidentOpen true if a crash or unreachable alert was sent and no recovery was announced yet
     *
     * @return string|null one of the class constants, or null when nothing should be announced
     */
    public static function evaluate(
        ?string $previousState,
        ?int $previousUptime,
        string $state,
        ?int $uptime,
        bool $intentional,
        bool $incidentOpen,
    ): ?string {
        if ($previousState === null) {
            return null;
        }

        if ($state === 'unreachable') {
            return $previousState !== 'unreachable' ? self::UNREACHABLE : null;
        }

        if ($previousState === 'unreachable') {
            return $incidentOpen ? self::NODE_RECOVERED : null;
        }

        // The server is healthy again after an announced crash.
        if ($incidentOpen && in_array($state, ['running', 'starting'], true)) {
            return $state === 'running' ? self::RECOVERED : null;
        }

        if ($intentional) {
            return null;
        }

        $wasUp = in_array($previousState, ['running', 'starting'], true);

        if ($wasUp && $state === 'offline') {
            return self::CRASHED;
        }

        // Wings restarts crashed servers within seconds, so the "offline" moment can fall between two checks.
        // It shows up as the uptime counter starting over (or the server being "starting" again).
        if ($previousState === 'running') {
            if ($state === 'starting') {
                return self::RESTARTED;
            }

            if ($state === 'running' && $previousUptime !== null && $uptime !== null && $uptime + self::UPTIME_SLACK_MS < $previousUptime) {
                return self::RESTARTED;
            }
        }

        return null;
    }
}
