<?php

namespace Pterodactyl\Services\Bots;

/**
 * Cleans and checks what a visitor sends when they press "Deploy". Nothing from the browser is passed on as it is:
 * every value is either rebuilt from a strict pattern or rejected with a message that tells the person what to fix.
 */
final class DeployInput
{
    /** Variables that would let a bot interfere with how its own container starts. */
    private const RESERVED_ENV = ['PATH', 'LD_PRELOAD', 'LD_LIBRARY_PATH', 'NODE_OPTIONS', 'PYTHONPATH', 'PYTHONSTARTUP', 'PYTHONHOME', 'STARTUP', 'HOME', 'USER'];

    private const MAX_ENV = 20;

    /**
     * @param array<string, mixed> $input
     *
     * @return array{full_name: string, branch: string|null, main: string|null, name: string, env: array<string, string>}
     *
     * @throws \InvalidArgumentException with a message that is safe to show
     */
    public static function validate(array $input): array
    {
        $fullName = (string) ($input['repo'] ?? '');
        if (!RepoMapper::validFullName($fullName)) {
            throw new \InvalidArgumentException('That is not a valid GitHub repository (use owner/name).');
        }

        return [
            'full_name' => $fullName,
            'branch' => self::branch($input['branch'] ?? null),
            'main' => self::mainFile($input['main'] ?? null),
            'name' => self::serverName($input['name'] ?? null, explode('/', $fullName, 2)[1]),
            'env' => self::env($input['env'] ?? []),
        ];
    }

    public static function branch(mixed $value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }
        $value = trim((string) $value);
        if (!preg_match('~^[A-Za-z0-9][A-Za-z0-9._/\-]{0,99}\z~', $value) || str_contains($value, '..') || str_contains($value, '//') || str_ends_with($value, '/')) {
            throw new \InvalidArgumentException('That branch name is not valid.');
        }

        return $value;
    }

    /** The file that starts the bot, relative to the repository (index.js, src/bot.py, ...). */
    public static function mainFile(mixed $value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }
        $value = trim((string) $value);
        if (!preg_match('~^[A-Za-z0-9_][A-Za-z0-9_.\-/]{0,99}\z~', $value) || str_contains($value, '..') || str_contains($value, '//') || str_ends_with($value, '/')) {
            throw new \InvalidArgumentException('The start file must be a plain relative path such as index.js or src/bot.py.');
        }

        return $value;
    }

    public static function serverName(mixed $value, string $fallback): string
    {
        foreach ([(string) $value, $fallback] as $candidate) {
            $clean = trim(preg_replace('/[^\w .\-]+/u', '', $candidate) ?? '');
            if ($clean !== '') {
                return mb_substr($clean, 0, 60);
            }
        }

        return 'Bot';
    }

    /**
     * @return array<string, string>
     *
     * @throws \InvalidArgumentException
     */
    public static function env(mixed $value): array
    {
        if (!is_array($value)) {
            throw new \InvalidArgumentException('Environment variables must be a list of NAME and value pairs.');
        }
        if (count($value) > self::MAX_ENV) {
            throw new \InvalidArgumentException('You can set at most ' . self::MAX_ENV . ' environment variables.');
        }

        $clean = [];
        foreach ($value as $key => $val) {
            $key = (string) $key;
            $val = is_scalar($val) ? (string) $val : '';
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}\z/', $key)) {
                throw new \InvalidArgumentException("\"$key\" is not a valid variable name (letters, digits and underscores only).");
            }
            if (in_array(strtoupper($key), self::RESERVED_ENV, true) || str_starts_with(strtoupper($key), 'P_') || str_starts_with(strtoupper($key), 'SERVER_')) {
                throw new \InvalidArgumentException("\"$key\" is reserved and cannot be set.");
            }
            if (strlen($val) > 500 || preg_match('/[\x00-\x1F\x7F]/', $val)) {
                throw new \InvalidArgumentException("The value of $key is too long or contains line breaks.");
            }
            $clean[$key] = $val;
        }

        return $clean;
    }

    /**
     * Packs variables into the single text value some eggs use for "custom environment variables".
     *
     * @param array<string, string> $env
     * @param string $separator ';' or "\n"
     *
     * @throws \InvalidArgumentException when a value cannot be represented with that separator
     */
    public static function packEnv(array $env, string $separator): string
    {
        $pairs = [];
        foreach ($env as $key => $val) {
            if (str_contains($val, $separator)) {
                throw new \InvalidArgumentException("The value of $key cannot contain \"$separator\".");
            }
            $pairs[] = $key . '=' . $val;
        }

        return implode($separator, $pairs);
    }
}
