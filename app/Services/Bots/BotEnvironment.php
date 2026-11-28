<?php

namespace Pterodactyl\Services\Bots;

/**
 * Works out the environment (egg variable values) of a deployed bot.
 *
 * Starts from the egg's own defaults, then fills the variables the Bot Hub controls (repository, branch, start file,
 * auto update, custom environment). Which egg variable receives what comes from the configuration, so different eggs
 * can be used. Plain arrays in and out, so it is easy to test.
 */
final class BotEnvironment
{
    /**
     * @param array<string, string> $eggDefaults env_variable => default value, for every variable the egg has
     * @param array<string, mixed> $runtime the entry of config('joytree_bots.deploy.runtimes')
     * @param array<string, mixed> $repo a repository as returned by RepoMapper
     * @param array{branch: string|null, main: string|null, env: array<string, string>} $in
     *
     * @return array<string, string>
     *
     * @throws \InvalidArgumentException with a message that is safe to show
     */
    public static function build(array $eggDefaults, array $runtime, array $repo, array $in): array
    {
        $environment = $eggDefaults;
        $map = (array) ($runtime['variables'] ?? []);
        $label = (string) ($runtime['label'] ?? 'bot');

        $set = function (string $role, string $value, bool $required = false) use (&$environment, $map, $label): void {
            $name = $map[$role] ?? null;
            if (is_string($name) && array_key_exists($name, $environment)) {
                $environment[$name] = $value;

                return;
            }
            if ($required) {
                throw new \InvalidArgumentException("The $label egg has no \"" . ($name ?? $role) . '" variable. The administrator needs to fix the Bot Hub settings.');
            }
        };

        $set('repo', 'https://github.com/' . $repo['full_name'] . '.git', true);
        $set('branch', $in['branch'] ?? $repo['default_branch']);
        $set('main', $in['main'] ?? (string) ($runtime['default_main'] ?? ''));
        $set('auto_update', '1');

        if ($in['env'] !== []) {
            $name = $map['env'] ?? null;
            if (!is_string($name) || !array_key_exists($name, $environment)) {
                throw new \InvalidArgumentException('Environment variables cannot be set during deployment for this kind of bot. Add them in a .env file once it is deployed.');
            }
            $environment[$name] = DeployInput::packEnv($in['env'], (string) ($runtime['env_separator'] ?? ';'));
        }

        return $environment;
    }
}
