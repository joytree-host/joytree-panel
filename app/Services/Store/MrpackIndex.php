<?php

namespace Pterodactyl\Services\Store;

use Pterodactyl\Exceptions\DisplayException;

/**
 * Joytree: reads and vets a Modrinth modpack's "modrinth.index.json" (the .mrpack format,
 * https://docs.modrinth.com/modpacks/format). Nothing in a pack is trusted: every path and
 * download address is checked before it is used.
 */
final class MrpackIndex
{
    private const LOADER_KEYS = [
        'fabric-loader' => 'fabric',
        'quilt-loader' => 'quilt',
        'neoforge' => 'neoforge',
        'forge' => 'forge',
    ];

    /** @var array<int, array{path: string, url: string, size: int, hash: ?string}> */
    private array $files = [];

    /** @var string[] */
    private array $skipped = [];

    private function __construct(
        public readonly string $name,
        public readonly array $dependencies,
    ) {
    }

    /**
     * @param string[] $allowedRoots
     * @param string[] $downloadHosts
     *
     * @throws DisplayException
     */
    public static function parse(string $json, array $allowedRoots, array $downloadHosts, int $maxFiles): self
    {
        $data = json_decode($json, true);
        if (!is_array($data) || ($data['formatVersion'] ?? null) !== 1 || ($data['game'] ?? null) !== 'minecraft') {
            throw new DisplayException('This is not a supported Modrinth modpack (modrinth.index.json is missing or invalid).');
        }
        if (!isset($data['files']) || !is_array($data['files'])) {
            throw new DisplayException('This modpack does not list any files.');
        }
        if (count($data['files']) > $maxFiles) {
            throw new DisplayException(sprintf('This modpack has %d files, more than the %d the panel will install.', count($data['files']), $maxFiles));
        }

        $dependencies = [];
        foreach ((array) ($data['dependencies'] ?? []) as $key => $value) {
            if (is_string($key) && is_string($value)) {
                $dependencies[$key] = $value;
            }
        }

        $index = new self(is_string($data['name'] ?? null) ? $data['name'] : 'Modpack', $dependencies);

        $seen = [];
        foreach ($data['files'] as $file) {
            if (!is_array($file) || !is_string($file['path'] ?? null)) {
                $index->skipped[] = 'an entry without a path';
                continue;
            }
            // files a pack marks as not working on a server are simply left out
            if (($file['env']['server'] ?? 'required') === 'unsupported') {
                continue;
            }

            $path = Safe::packPath($file['path'], $allowedRoots);
            if ($path === null) {
                $index->skipped[] = $file['path'];
                continue;
            }

            $url = null;
            foreach ((array) ($file['downloads'] ?? []) as $candidate) {
                if (is_string($candidate) && Safe::allowedUrl($candidate, $downloadHosts)) {
                    $url = $candidate;
                    break;
                }
            }
            if ($url === null) {
                $index->skipped[] = $file['path'] . ' (no download address on an allowed host)';
                continue;
            }

            $key = strtolower($path);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $index->files[] = [
                'path' => $path,
                'url' => $url,
                'size' => (int) ($file['fileSize'] ?? 0),
                'hash' => is_string($file['hashes']['sha1'] ?? null) ? $file['hashes']['sha1'] : null,
            ];
        }

        return $index;
    }

    /** @return array<int, array{path: string, url: string, size: int, hash: ?string}> */
    public function files(): array
    {
        return $this->files;
    }

    /** @return string[] */
    public function skipped(): array
    {
        return $this->skipped;
    }

    /**
     * What the server must already be running for this pack to work.
     *
     * @return array{minecraft: ?string, loader: ?string, loader_version: ?string}
     */
    public function requirements(): array
    {
        return self::requirementsFrom($this->dependencies);
    }

    public static function requirementsFrom(array $dependencies): array
    {
        $loader = null;
        $loaderVersion = null;
        foreach (self::LOADER_KEYS as $key => $name) {
            if (isset($dependencies[$key])) {
                $loader = $name;
                $loaderVersion = $dependencies[$key];
                break;
            }
        }

        return [
            'minecraft' => $dependencies['minecraft'] ?? null,
            'loader' => $loader,
            'loader_version' => $loaderVersion,
        ];
    }

    /**
     * Compares a pack's needs with the server.
     *
     * @return array{ok: bool, errors: string[], warnings: string[]}
     */
    public static function compatibility(array $requirements, string $serverFamily, ?string $serverVersion): array
    {
        $errors = [];
        $warnings = [];
        $needs = $requirements['loader'];
        $label = $needs ? ucfirst($needs) : 'a mod loader';

        if ($serverFamily === 'unknown') {
            $warnings[] = sprintf('The panel could not tell what this server runs. Make sure it is %s on Minecraft %s.', $label, $requirements['minecraft'] ?? '?');
        } elseif ($needs !== null) {
            $compatible = $serverFamily === $needs || ($serverFamily === 'quilt' && $needs === 'fabric');
            if (!$compatible) {
                $errors[] = sprintf('This modpack needs %s, but this server runs %s. Switch the server to %s first (Startup tab), then install the pack.', $label, ucfirst($serverFamily), $label);
            }
        }

        if ($serverVersion !== null && ($requirements['minecraft'] ?? null) !== null && $requirements['minecraft'] !== $serverVersion) {
            $errors[] = sprintf('This modpack is for Minecraft %s, but this server is on %s.', $requirements['minecraft'], $serverVersion);
        } elseif ($serverVersion === null && ($requirements['minecraft'] ?? null) !== null) {
            $warnings[] = sprintf('Make sure the server runs Minecraft %s — the panel could not read its version.', $requirements['minecraft']);
        }

        return ['ok' => $errors === [], 'errors' => $errors, 'warnings' => $warnings];
    }
}
