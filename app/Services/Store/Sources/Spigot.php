<?php

namespace Pterodactyl\Services\Store\Sources;

use Illuminate\Support\Str;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\Client\PendingRequest;
use Pterodactyl\Exceptions\DisplayException;

/**
 * Joytree: SpigotMC plugins, through Spiget (https://spiget.org) — SpigotMC itself has no usable
 * public download API. Only free, SpigotMC-hosted ".jar" resources can be installed in one click;
 * paid and externally hosted ones are shown with a link instead.
 */
class Spigot
{
    public const SOURCE = 'spigot';

    private const SORTS = ['downloads' => '-downloads', 'follows' => '-likes', 'newest' => '-releaseDate', 'updated' => '-updateDate'];

    private const FIELDS = 'id,name,tag,contributors,likes,file,testedVersions,rating,releaseDate,updateDate,downloads,external,premium';

    public function search(string $query, string $sort, int $page): array
    {
        $size = (int) config('joytree_store.page_size');
        $params = ['size' => $size, 'page' => max(1, $page), 'fields' => self::FIELDS];
        if (isset(self::SORTS[$sort])) {
            $params['sort'] = self::SORTS[$sort];
        }

        $query = trim($query);
        if ($query === '') {
            $params += isset($params['sort']) ? [] : ['sort' => '-downloads'];
            [$list, $headers] = $this->get('/resources', $params);
        } else {
            $params['field'] = 'name';
            [$list, $headers] = $this->get('/search/resources/' . rawurlencode($query), $params);
        }

        $results = [];
        foreach ($list as $resource) {
            if (!empty($resource['premium'])) {
                continue;
            }
            $results[] = $this->normaliseResource($resource);
        }

        $pages = max(1, (int) ($headers['x-page-count'][0] ?? 1));

        return ['results' => $results, 'total' => $pages * $size, 'page' => $page, 'pages' => $pages];
    }

    public function resource(int $id): array
    {
        [$resource] = $this->get('/resources/' . $id, ['fields' => self::FIELDS]);
        if (empty($resource['id'])) {
            throw new DisplayException('SpigotMC does not have that plugin.');
        }

        return $resource;
    }

    /** Spiget can only hand out the latest file reliably, so there is exactly one "version". */
    public function versions(int $id): array
    {
        $resource = $this->resource($id);
        $latest = [];
        try {
            [$latest] = $this->get('/resources/' . $id . '/versions/latest', []);
        } catch (DisplayException) {
            // the version name is cosmetic
        }

        return [[
            'id' => 'latest',
            'name' => $latest['name'] ?? 'Latest',
            'version_number' => $latest['name'] ?? 'latest',
            'channel' => 'release',
            'game_versions' => $resource['testedVersions'] ?? [],
            'loaders' => ['spigot', 'paper'],
            'published_at' => isset($latest['releaseDate']) ? date('c', (int) $latest['releaseDate']) : null,
            'downloads' => (int) ($latest['downloads'] ?? 0),
            'size' => $this->sizeInBytes($resource),
            'filename' => $this->installable($resource) ? $this->filenameFor($resource, $latest['name'] ?? null) : null,
            'dependencies' => 0,
            'installable' => $this->installable($resource),
        ]];
    }

    public function installable(array $resource): bool
    {
        return empty($resource['premium'])
            && empty($resource['external'])
            && strtolower((string) ($resource['file']['type'] ?? '')) === '.jar';
    }

    public function downloadUrl(int $id): string
    {
        return rtrim(config('joytree_store.spiget_api'), '/') . '/resources/' . $id . '/download';
    }

    public function filenameFor(array $resource, ?string $version): string
    {
        $base = Str::slug((string) ($resource['name'] ?? 'plugin'), '-') ?: 'plugin-' . $resource['id'];
        $suffix = $version ? '-' . Str::slug($version, '.') : '';

        return $base . $suffix . '.jar';
    }

    public function sizeInBytes(array $resource): int
    {
        $size = (float) ($resource['file']['size'] ?? 0);
        $unit = strtoupper((string) ($resource['file']['sizeUnit'] ?? 'B'));

        return (int) round($size * (['B' => 1, 'KB' => 1024, 'MB' => 1048576, 'GB' => 1073741824][$unit] ?? 1));
    }

    public function normaliseResource(array $r): array
    {
        $installable = $this->installable($r);
        $reason = null;
        if (!empty($r['external'])) {
            $reason = 'Hosted outside SpigotMC — download it from the plugin page.';
        } elseif (!$installable) {
            $reason = 'This resource is not a plain plugin jar.';
        }

        return [
            'source' => self::SOURCE,
            'id' => (string) $r['id'],
            'slug' => (string) $r['id'],
            'type' => 'plugin',
            'title' => $r['name'] ?? ('Resource ' . $r['id']),
            'description' => $r['tag'] ?? '',
            'icon_url' => rtrim(config('joytree_store.spiget_api'), '/') . '/resources/' . $r['id'] . '/icon',
            'author' => !empty($r['contributors']) ? Str::limit(trim((string) $r['contributors']), 60) : null,
            'downloads' => (int) ($r['downloads'] ?? 0),
            'likes' => (int) ($r['likes'] ?? 0),
            'categories' => [],
            'game_versions' => array_values(array_slice(array_reverse($r['testedVersions'] ?? []), 0, 3)),
            'updated_at' => isset($r['updateDate']) ? date('c', (int) $r['updateDate']) : null,
            'url' => 'https://www.spigotmc.org/resources/' . $r['id'] . '/',
            'installable' => $installable,
            'reason' => $reason,
        ];
    }

    private function http(): PendingRequest
    {
        return Http::withUserAgent(config('joytree_store.user_agent'))
            ->acceptJson()
            ->timeout(config('joytree_store.http_timeout'))
            ->retry(2, 250, throw: false);
    }

    /**
     * @return array{0: array, 1: array} the decoded body and the response headers
     *
     * @throws DisplayException
     */
    private function get(string $path, array $query): array
    {
        $key = 'joytree_store:spiget:' . md5($path . json_encode($query));
        $ttl = (int) config('joytree_store.cache_ttl');

        $fetch = function () use ($path, $query) {
            $response = $this->http()->get(rtrim(config('joytree_store.spiget_api'), '/') . $path, $query);
            if ($response->status() === 404) {
                throw new DisplayException('SpigotMC does not have that plugin.');
            }
            if ($response->failed()) {
                throw new DisplayException('The SpigotMC mirror did not answer (HTTP ' . $response->status() . '). Please try again in a moment.');
            }

            return [$response->json() ?? [], array_change_key_case($response->headers(), CASE_LOWER)];
        };

        return $ttl > 0 ? Cache::remember($key, $ttl, $fetch) : $fetch();
    }
}
