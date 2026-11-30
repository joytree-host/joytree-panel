<?php

namespace Pterodactyl\Services\Store;

/**
 * Turns the links people paste into a listing into safe, known shapes. Nothing here touches the network:
 * a video link is only ever recognised, never fetched.
 */
class ListingLinks
{
    /**
     * Recognise a YouTube or Vimeo address.
     *
     * @return array{provider: string, id: string, url: string, embed: string, thumbnail: string|null}|null
     */
    public static function video(?string $value): ?array
    {
        $value = trim((string) $value);
        if ($value === '' || strlen($value) > 255) {
            return null;
        }
        if (!preg_match('~^https?://~i', $value)) {
            $value = 'https://' . $value;
        }

        $parts = parse_url($value);
        if (!is_array($parts) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        $host = strtolower(preg_replace('/^(www|m)\./i', '', $parts['host']));
        $path = $parts['path'] ?? '';
        parse_str($parts['query'] ?? '', $query);
        $id = null;

        if ($host === 'youtu.be') {
            $id = trim($path, '/');
        } elseif ($host === 'youtube.com' || $host === 'youtube-nocookie.com') {
            if ($path === '/watch') {
                $id = is_string($query['v'] ?? null) ? $query['v'] : null;
            } elseif (preg_match('~^/(?:shorts|embed|live|v)/([^/]+)~', $path, $m)) {
                $id = $m[1];
            }
        }

        if ($id !== null && preg_match('/^[A-Za-z0-9_-]{11}$/', $id)) {
            return [
                'provider' => 'youtube',
                'id' => $id,
                'url' => 'https://www.youtube.com/watch?v=' . $id,
                'embed' => 'https://www.youtube-nocookie.com/embed/' . $id,
                'thumbnail' => 'https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg',
            ];
        }

        if ($host === 'vimeo.com' || $host === 'player.vimeo.com') {
            if (preg_match('~^/(?:video/)?(\d{5,12})(?:/|$)~', $path, $m)) {
                return [
                    'provider' => 'vimeo',
                    'id' => $m[1],
                    'url' => 'https://vimeo.com/' . $m[1],
                    'embed' => 'https://player.vimeo.com/video/' . $m[1],
                    'thumbnail' => null,
                ];
            }
        }

        return null;
    }

    /**
     * "https://github.com/owner/name", "github.com/owner/name.git" or "owner/name" -> "owner/name".
     */
    public static function github(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        if (preg_match('~^(?:https?://)?(?:www\.)?github\.com/([A-Za-z0-9-]+/[A-Za-z0-9_.-]+?)(?:\.git)?/?$~i', $value, $m)) {
            return $m[1];
        }
        if (preg_match('~^([A-Za-z0-9-]+/[A-Za-z0-9_.-]+)$~', $value, $m)) {
            return $m[1];
        }

        return null;
    }

    /**
     * Only plain http(s) addresses with a real-looking host. No credentials, no other schemes (javascript:, data:).
     */
    public static function website(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '' || strlen($value) > 255) {
            return null;
        }
        if (!preg_match('~^https?://~i', $value)) {
            $value = 'https://' . $value;
        }

        $parts = parse_url($value);
        if (!is_array($parts) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        if (!preg_match('/^[A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])?$/', $parts['host']) || !str_contains($parts['host'], '.')) {
            return null;
        }
        if (isset($parts['port']) && ($parts['port'] < 1 || $parts['port'] > 65535)) {
            return null;
        }

        return $value;
    }
}
