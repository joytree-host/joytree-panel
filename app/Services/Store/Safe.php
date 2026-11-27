<?php

namespace Pterodactyl\Services\Store;

/**
 * Joytree: validation helpers for anything that ends up on a server's disk.
 * Pure functions (no framework) so they are easy to test.
 */
final class Safe
{
    /**
     * Turns whatever a remote API calls a file into a plain, harmless file name, or null if
     * it cannot be made one (wrong extension, nothing left after cleaning).
     */
    public static function filename(string $name, array $allowedExtensions): ?string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[^A-Za-z0-9._+()\-]+/', '_', $name) ?? '';
        $name = ltrim($name, '.');
        if (strlen($name) > 120) {
            $ext = pathinfo($name, PATHINFO_EXTENSION);
            $name = substr($name, 0, 110) . '.' . $ext;
        }

        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($name === '' || !in_array($extension, $allowedExtensions, true)) {
            return null;
        }

        return $name;
    }

    /**
     * A relative path from a modpack, cleaned and confined, or null when it must not be used
     * (absolute, climbs out with "..", odd characters, or outside the allowed top-level folders).
     *
     * @param string[] $allowedRoots
     */
    public static function packPath(string $path, array $allowedRoots): ?string
    {
        if ($path === '' || strlen($path) > 255 || str_contains($path, "\0") || str_contains($path, '\\')) {
            return null;
        }
        if (str_starts_with($path, '/') || preg_match('/^[A-Za-z]:/', $path)) {
            return null;
        }

        $parts = explode('/', $path);
        foreach ($parts as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                return null;
            }
            if (preg_match('/[\x00-\x1F\x7F<>:"|?*]/', $part)) {
                return null;
            }
        }
        if (count($parts) < 2 || !in_array(strtolower($parts[0]), $allowedRoots, true)) {
            return null;
        }

        return implode('/', $parts);
    }

    /**
     * True when $url is https and on one of the allowed hosts (exact match or a subdomain of it).
     *
     * @param string[] $hosts
     */
    public static function allowedUrl(string $url, array $hosts): bool
    {
        $parts = parse_url($url);
        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
            return false;
        }
        if (isset($parts['user']) || isset($parts['pass']) || (isset($parts['port']) && $parts['port'] !== 443)) {
            return false;
        }

        $host = strtolower($parts['host']);
        foreach ($hosts as $allowed) {
            if ($host === $allowed) {
                return true;
            }
        }

        return false;
    }

    /** Ids that come from the client: letters, digits and a few separators only. */
    public static function id(string $value): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9_.\-]{1,64}$/', $value);
    }
}
