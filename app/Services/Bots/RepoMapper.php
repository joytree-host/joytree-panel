<?php

namespace Pterodactyl\Services\Bots;

/**
 * Turns one repository from the GitHub API into the small, clean shape the panel sends to the browser. Everything is
 * checked on the way: links must really point at github.com, text is cleaned and shortened, odd values are dropped.
 */
final class RepoMapper
{
    private const PLATFORMS = ['telegram' => 'telegram', 'whatsapp' => 'whatsapp', 'discord' => 'discord'];

    public static function validFullName(string $value): bool
    {
        return (bool) preg_match('~^[A-Za-z0-9](?:[A-Za-z0-9-]{0,38})/[A-Za-z0-9_.\-]{1,100}\z~', $value) && !str_contains($value, '..');
    }

    /** @return array<string, mixed>|null null when the item is not something we can safely show */
    public static function map(mixed $r): ?array
    {
        if (!is_array($r)) {
            return null;
        }

        $fullName = $r['full_name'] ?? null;
        if (!is_string($fullName) || !self::validFullName($fullName)) {
            return null;
        }
        [$owner, $name] = explode('/', $fullName, 2);

        $topics = [];
        foreach (is_array($r['topics'] ?? null) ? $r['topics'] : [] as $topic) {
            if (is_string($topic) && preg_match('/^[a-z0-9][a-z0-9\-]{0,49}\z/', $topic)) {
                $topics[] = $topic;
            }
        }

        $platforms = [];
        foreach (self::PLATFORMS as $needle => $id) {
            foreach ($topics as $topic) {
                if (str_contains($topic, $needle)) {
                    $platforms[] = $id;
                    break;
                }
            }
        }

        $language = is_string($r['language'] ?? null) && preg_match('/^[A-Za-z0-9#+.\- ]{1,30}\z/', $r['language']) ? $r['language'] : null;
        $license = $r['license']['spdx_id'] ?? null;
        $avatar = $r['owner']['avatar_url'] ?? null;

        return [
            'full_name' => $fullName,
            'name' => $name,
            'owner' => $owner,
            'owner_avatar' => is_string($avatar) && preg_match('~^https://avatars\.githubusercontent\.com/[A-Za-z0-9/_.\-?=&%]{1,200}\z~', $avatar) ? $avatar : null,
            'description' => self::text($r['description'] ?? '', 300),
            'stars' => max(0, (int) ($r['stargazers_count'] ?? 0)),
            'forks' => max(0, (int) ($r['forks_count'] ?? 0)),
            'language' => $language,
            'topics' => array_slice($topics, 0, 8),
            'platforms' => $platforms,
            'updated_at' => is_string($r['pushed_at'] ?? null) ? $r['pushed_at'] : (is_string($r['updated_at'] ?? null) ? $r['updated_at'] : null),
            'url' => 'https://github.com/' . $fullName,
            'default_branch' => is_string($r['default_branch'] ?? null) && preg_match('~^[A-Za-z0-9][A-Za-z0-9._/\-]{0,99}\z~', $r['default_branch']) ? $r['default_branch'] : 'main',
            'license' => is_string($license) && $license !== 'NOASSERTION' && preg_match('/^[A-Za-z0-9.\-+]{1,40}\z/', $license) ? $license : null,
            'archived' => (bool) ($r['archived'] ?? false),
            'size_kb' => max(0, (int) ($r['size'] ?? 0)),
            'runtime' => Runtime::forLanguage($language),
        ];
    }

    private static function text(mixed $value, int $max): string
    {
        $value = is_string($value) ? preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) : '';
        $value = trim((string) $value);

        return mb_strlen($value) > $max ? mb_substr($value, 0, $max - 1) . '…' : $value;
    }
}
