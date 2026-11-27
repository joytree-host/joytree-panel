<?php

namespace Pterodactyl\Services\Store\Sources;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Services\Store\Safe;
use Illuminate\Http\Client\PendingRequest;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Services\Store\ServerProfile;

/**
 * Joytree: Modrinth (https://docs.modrinth.com/api/) — plugins, mods, datapacks and modpacks.
 */
class Modrinth
{
    public const SOURCE = 'modrinth';

    /** Our project kinds as Modrinth names them (plugins are "mods" tagged with a plugin loader). */
    private const PROJECT_TYPES = ['plugin' => 'mod', 'mod' => 'mod', 'datapack' => 'datapack', 'modpack' => 'modpack'];

    private const SORTS = ['relevance', 'downloads', 'follows', 'newest', 'updated'];

    public function search(string $type, string $query, ServerProfile $profile, ?string $gameVersion, ?string $loader, string $sort, int $page): array
    {
        $size = (int) config('joytree_store.page_size');
        $loaders = $loader ? [$loader] : $profile->loaders($type);

        $facets = [['project_type:' . self::PROJECT_TYPES[$type]]];
        if ($loaders) {
            $facets[] = array_map(fn ($l) => 'categories:' . $l, $loaders);
        }
        if ($gameVersion) {
            $facets[] = ['versions:' . $gameVersion];
        }
        if ($type === 'mod') {
            // a mod that only works on the client is of no use on a server
            $facets[] = ['server_side:required', 'server_side:optional'];
        }

        $data = $this->get('/search', [
            'query' => $query,
            'facets' => json_encode($facets),
            'index' => in_array($sort, self::SORTS, true) ? $sort : 'relevance',
            'limit' => $size,
            'offset' => max(0, $page - 1) * $size,
        ]);

        $results = array_map(fn (array $hit) => [
            'source' => self::SOURCE,
            'id' => $hit['project_id'],
            'slug' => $hit['slug'] ?? $hit['project_id'],
            'type' => $type,
            'title' => $hit['title'] ?? $hit['slug'],
            'description' => $hit['description'] ?? '',
            'icon_url' => $hit['icon_url'] ?? null,
            'author' => $hit['author'] ?? null,
            'downloads' => (int) ($hit['downloads'] ?? 0),
            'likes' => (int) ($hit['follows'] ?? 0),
            'categories' => array_slice($hit['display_categories'] ?? [], 0, 4),
            'game_versions' => $this->summariseVersions($hit['versions'] ?? []),
            'updated_at' => $hit['date_modified'] ?? null,
            'url' => 'https://modrinth.com/project/' . ($hit['slug'] ?? $hit['project_id']),
            'installable' => true,
            'reason' => null,
        ], $data['hits'] ?? []);

        $total = (int) ($data['total_hits'] ?? 0);

        return ['results' => $results, 'total' => $total, 'page' => $page, 'pages' => (int) max(1, ceil($total / $size))];
    }

    /**
     * Versions of one project that fit the filters, newest first.
     */
    public function versions(string $projectId, array $loaders, ?string $gameVersion): array
    {
        $params = ['include_changelog' => 'false'];
        if ($loaders) {
            $params['loaders'] = json_encode(array_values($loaders));
        }
        if ($gameVersion) {
            $params['game_versions'] = json_encode([$gameVersion]);
        }

        $list = $this->get('/project/' . rawurlencode($projectId) . '/version', $params);

        return array_map(fn (array $v) => $this->normaliseVersion($v), array_slice($list, 0, 60));
    }

    /**
     * Everything needed to install one version: the (verified) download URL and file name,
     * plus the version's own metadata. Throws if the version does not belong to the project.
     */
    public function resolveVersion(string $projectId, string $versionId): array
    {
        $version = $this->get('/version/' . rawurlencode($versionId), [], false);
        if (($version['project_id'] ?? null) !== $projectId) {
            throw new DisplayException('That version does not belong to that project.');
        }

        return $version;
    }

    /** Picks the file to download: the one flagged primary, else the first. */
    public function primaryFile(array $version): ?array
    {
        $files = $version['files'] ?? [];
        foreach ($files as $file) {
            if (!empty($file['primary'])) {
                return $file;
            }
        }

        return $files[0] ?? null;
    }

    public function project(string $projectId): array
    {
        return $this->get('/project/' . rawurlencode($projectId));
    }

    /**
     * Title, icon and slug for several projects in one request, keyed by project id.
     *
     * @param string[] $ids
     *
     * @return array<string, array{title: string, icon_url: ?string, slug: string}>
     */
    public function projectSummaries(array $ids): array
    {
        $ids = array_values(array_filter(array_unique($ids), fn ($id) => Safe::id($id)));
        if (!$ids) {
            return [];
        }

        $out = [];
        foreach ($this->get('/projects', ['ids' => json_encode($ids)]) as $project) {
            $out[$project['id']] = [
                'title' => $project['title'] ?? $project['slug'],
                'icon_url' => $project['icon_url'] ?? null,
                'slug' => $project['slug'] ?? $project['id'],
            ];
        }

        return $out;
    }

    /**
     * Required dependencies of a version, each resolved to a concrete compatible version.
     * Walks at most $depth levels and $limit projects.
     *
     * @return array<int, array> raw Modrinth version objects
     */
    public function requiredDependencies(array $version, array $seenProjects, int $depth = 2, int $limit = 12): array
    {
        $found = [];
        $queue = [[$version, 1]];
        $seen = array_flip($seenProjects);

        while ($queue && count($found) < $limit) {
            [$current, $level] = array_shift($queue);
            foreach ($current['dependencies'] ?? [] as $dependency) {
                if (($dependency['dependency_type'] ?? '') !== 'required') {
                    continue;
                }
                $projectId = $dependency['project_id'] ?? null;
                if (!$projectId || isset($seen[$projectId]) || !Safe::id($projectId)) {
                    continue;
                }
                $seen[$projectId] = true;

                $resolved = null;
                if (!empty($dependency['version_id']) && Safe::id($dependency['version_id'])) {
                    $resolved = $this->get('/version/' . rawurlencode($dependency['version_id']), [], false);
                } else {
                    $params = ['include_changelog' => 'false'];
                    if (!empty($current['loaders'])) {
                        $params['loaders'] = json_encode(array_values($current['loaders']));
                    }
                    if (!empty($current['game_versions'])) {
                        $params['game_versions'] = json_encode(array_values($current['game_versions']));
                    }
                    $candidates = $this->get('/project/' . rawurlencode($projectId) . '/version', $params, false);
                    foreach ($candidates as $candidate) {
                        if (($candidate['version_type'] ?? '') === 'release') {
                            $resolved = $candidate;
                            break;
                        }
                    }
                    $resolved ??= $candidates[0] ?? null;
                }

                if ($resolved) {
                    $found[] = $resolved;
                    if ($level < $depth) {
                        $queue[] = [$resolved, $level + 1];
                    }
                }
                if (count($found) >= $limit) {
                    break;
                }
            }
        }

        return $found;
    }

    public function normaliseVersion(array $v): array
    {
        $file = $this->primaryFile($v);

        return [
            'id' => $v['id'],
            'name' => $v['name'] ?? $v['version_number'],
            'version_number' => $v['version_number'] ?? '',
            'channel' => $v['version_type'] ?? 'release',
            'game_versions' => $v['game_versions'] ?? [],
            'loaders' => $v['loaders'] ?? [],
            'published_at' => $v['date_published'] ?? null,
            'downloads' => (int) ($v['downloads'] ?? 0),
            'size' => (int) ($file['size'] ?? 0),
            'filename' => $file['filename'] ?? null,
            'dependencies' => count(array_filter($v['dependencies'] ?? [], fn ($d) => ($d['dependency_type'] ?? '') === 'required')),
            'installable' => $file !== null,
        ];
    }

    private function summariseVersions(array $versions): array
    {
        // Modrinth lists versions oldest -> newest
        return array_values(array_slice(array_reverse($versions), 0, 3));
    }

    private function http(): PendingRequest
    {
        return Http::withUserAgent(config('joytree_store.user_agent'))
            ->acceptJson()
            ->timeout(config('joytree_store.http_timeout'))
            ->retry(2, 250, throw: false);
    }

    /**
     * @throws DisplayException
     */
    private function get(string $path, array $query = [], bool $cache = true): array
    {
        $key = 'joytree_store:modrinth:' . md5($path . json_encode($query));
        $ttl = (int) config('joytree_store.cache_ttl');

        $fetch = function () use ($path, $query) {
            $response = $this->http()->get(config('joytree_store.modrinth_api') . $path, $query);
            if ($response->status() === 404) {
                throw new DisplayException('Modrinth does not have that project or version.');
            }
            if ($response->failed()) {
                throw new DisplayException('Modrinth did not answer (HTTP ' . $response->status() . '). Please try again in a moment.');
            }

            return $response->json() ?? [];
        };

        return $cache && $ttl > 0 ? Cache::remember($key, $ttl, $fetch) : $fetch();
    }
}
