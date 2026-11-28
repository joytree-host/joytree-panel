<?php

namespace Pterodactyl\Services\Bots;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\Client\ConnectionException;

/**
 * Joytree Bot Hub: GitHubSearch wired to the panel's HTTP client and cache. Every GitHub answer is cached and shared
 * between visitors, and after a rate-limit answer the panel stops asking GitHub until it is allowed again.
 */
class BotHub
{
    private const LIMITED_KEY = 'joytree_bots:limited';

    public static function enabled(): bool
    {
        return (bool) config('joytree_bots.enabled');
    }

    public function search(): GitHubSearch
    {
        return new GitHubSearch(fn (string $url, array $headers) => $this->fetch($url, $headers), (int) config('joytree_bots.page_size'));
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array{status: int, body: array|null, headers: array<string, string>}
     */
    private function fetch(string $url, array $headers): array
    {
        // the host is fixed by GitHubSearch; refuse to send anything (especially a token) anywhere else
        if (!str_starts_with($url, GitHubSearch::API . '/')) {
            return ['status' => 0, 'body' => null, 'headers' => []];
        }

        $key = 'joytree_bots:' . sha1($url);
        if (($hit = Cache::get($key)) !== null) {
            return $hit;
        }

        if (($until = Cache::get(self::LIMITED_KEY)) !== null) {
            return ['status' => 429, 'body' => null, 'headers' => ['retry-after' => (string) max(1, $until - time())]];
        }

        $request = Http::timeout((int) config('joytree_bots.http_timeout'))
            ->connectTimeout(5)
            ->withUserAgent((string) config('joytree_bots.user_agent'))
            ->withHeaders($headers);
        if ($token = config('joytree_bots.github_token')) {
            $request = $request->withToken((string) $token);
        }

        try {
            $response = $request->get($url);
        } catch (ConnectionException) {
            return ['status' => 0, 'body' => null, 'headers' => []];
        }

        $out = [];
        foreach ($response->headers() as $name => $values) {
            $out[strtolower($name)] = is_array($values) ? (string) ($values[0] ?? '') : (string) $values;
        }
        $body = $response->json();
        $result = ['status' => $response->status(), 'body' => is_array($body) ? $body : null, 'headers' => $out];

        if ($result['status'] === 200) {
            Cache::put($key, $result, (int) config('joytree_bots.cache_ttl'));
        } elseif ($result['status'] === 429 || ($result['status'] === 403 && (($out['x-ratelimit-remaining'] ?? '') === '0' || isset($out['retry-after'])))) {
            $wait = (int) ($out['retry-after'] ?? (isset($out['x-ratelimit-reset']) ? max(1, (int) $out['x-ratelimit-reset'] - time()) : 60));
            Cache::put(self::LIMITED_KEY, time() + min($wait, 300), min($wait, 300));
        }

        return $result;
    }
}
