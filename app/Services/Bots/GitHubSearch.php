<?php

namespace Pterodactyl\Services\Bots;

use Closure;

/**
 * Searches GitHub for bot repositories using GitHub topics (telegram-bot, whatsapp-bot, discord-bot).
 *
 * It talks to GitHub through a closure, so the same code runs inside the panel (with Laravel's HTTP client and cache)
 * and in tests (with canned answers) or against the real API from a script.
 */
final class GitHubSearch
{
    public const API = 'https://api.github.com';

    /** The topics people tag bot repositories with. Searching them is how bots are found. */
    public const PLATFORMS = [
        'telegram' => ['label' => 'Telegram', 'topic' => 'telegram-bot'],
        'whatsapp' => ['label' => 'WhatsApp', 'topic' => 'whatsapp-bot'],
        'discord' => ['label' => 'Discord', 'topic' => 'discord-bot'],
    ];

    public const LANGUAGES = ['JavaScript', 'TypeScript', 'Python', 'Go', 'Java', 'C#', 'PHP', 'Ruby', 'Rust'];

    public const SORTS = ['best', 'stars', 'updated'];

    /** GitHub never returns more than the first 1000 search results. */
    private const MAX_RESULTS = 1000;

    /**
     * @param Closure(string $url, array<string, string> $headers): array{status: int, body: array|null, headers: array<string, string>} $fetch
     */
    public function __construct(private Closure $fetch, private int $perPage = 18)
    {
    }

    /**
     * The GitHub search string for ONE platform. Anything the visitor types is treated as plain words, never as GitHub
     * syntax. (GitHub cannot OR several topics together, so "all platforms" is several searches, see search().)
     */
    public function buildQuery(string $text, string $platform, ?string $language = null): string
    {
        if (!isset(self::PLATFORMS[$platform])) {
            throw new \InvalidArgumentException('Unknown platform.');
        }

        $parts = [];

        // keep words only: "stars:>1" or "user:someone" typed by a visitor must not change the search
        $words = preg_split('/\s+/u', preg_replace('/[^\p{L}\p{N}\s._\-]+/u', ' ', $text) ?? '', -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_slice($words, 0, 6);
        $text = mb_substr(implode(' ', $words), 0, 80);
        if ($text !== '') {
            $parts[] = $text . ' in:name,description,topics';
        }

        $parts[] = 'topic:' . self::PLATFORMS[$platform]['topic'];

        if ($language !== null && in_array($language, self::LANGUAGES, true)) {
            $parts[] = 'language:' . (str_contains($language, '#') ? '"' . $language . '"' : $language);
        }

        $parts[] = 'archived:false';

        return implode(' ', $parts);
    }

    /**
     * @param string $platform telegram | whatsapp | discord, or anything else for all three
     *
     * @return array{results: list<array<string, mixed>>, total: int, page: int, pages: int, partial: bool}
     *
     * @throws BotHubException
     */
    public function search(string $text, string $platform = 'all', ?string $language = null, string $sort = 'stars', int $page = 1): array
    {
        $sort = in_array($sort, self::SORTS, true) ? $sort : 'stars';

        if (isset(self::PLATFORMS[$platform])) {
            $one = $this->searchOne($text, $platform, $language, $sort, $page, $this->perPage);

            return $one + ['partial' => false];
        }

        // all platforms: one search per topic, merged
        $each = (int) ceil($this->perPage / count(self::PLATFORMS));
        $lists = [];
        $total = 0;
        $pages = 1;
        $failure = null;
        $realPage = $page;
        foreach (array_keys(self::PLATFORMS) as $key) {
            try {
                $one = $this->searchOne($text, $key, $language, $sort, $page, $each);
                $lists[] = $one['results'];
                $total += $one['total'];
                $pages = max($pages, $one['pages']);
                $realPage = $one['page'];
            } catch (BotHubException $e) {
                $failure ??= $e;
            }
        }
        if (count($lists) === 0 && $failure !== null) {
            throw $failure;
        }

        return [
            'results' => self::merge($lists, $sort),
            'total' => $total,
            'page' => $realPage,
            'pages' => $pages,
            'partial' => $failure !== null,
        ];
    }

    /**
     * Merges several result lists into one, without duplicates (a repo can carry more than one topic).
     *
     * @param list<list<array<string, mixed>>> $lists each already ordered by relevance
     *
     * @return list<array<string, mixed>>
     */
    public static function merge(array $lists, string $sort): array
    {
        $merged = [];
        if ($sort === 'best') {
            // no common score across searches: take turns so every platform gets a fair share at the top
            for ($i = 0, $max = max(array_map('count', $lists) ?: [0]); $i < $max; ++$i) {
                foreach ($lists as $list) {
                    if (isset($list[$i])) {
                        $merged[] = $list[$i];
                    }
                }
            }
        } else {
            $merged = array_merge(...$lists ?: [[]]);
            $key = $sort === 'updated' ? 'updated_at' : 'stars';
            usort($merged, fn ($a, $b) => $key === 'stars' ? $b['stars'] <=> $a['stars'] : strcmp((string) $b['updated_at'], (string) $a['updated_at']));
        }

        $seen = [];

        return array_values(array_filter($merged, function ($repo) use (&$seen) {
            return isset($seen[$repo['full_name']]) ? false : ($seen[$repo['full_name']] = true);
        }));
    }

    /** @return array{results: list<array<string, mixed>>, total: int, page: int, pages: int} */
    private function searchOne(string $text, string $platform, ?string $language, string $sort, int $page, int $perPage): array
    {
        $page = max(1, min($page, intdiv(self::MAX_RESULTS, $perPage)));
        $params = ['q' => $this->buildQuery($text, $platform, $language), 'per_page' => $perPage, 'page' => $page];
        if ($sort === 'stars') {
            $params += ['sort' => 'stars', 'order' => 'desc'];
        } elseif ($sort === 'updated') {
            $params += ['sort' => 'updated', 'order' => 'desc'];
        }

        $body = $this->get('/search/repositories?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986));

        $results = [];
        foreach (is_array($body['items'] ?? null) ? $body['items'] : [] as $item) {
            if ($mapped = RepoMapper::map($item)) {
                $results[] = $mapped;
            }
        }

        $total = (int) ($body['total_count'] ?? 0);

        return ['results' => $results, 'total' => $total, 'page' => $page, 'pages' => min((int) ceil($total / $perPage), intdiv(self::MAX_RESULTS, $perPage))];
    }

    /**
     * One repository, looked up fresh from GitHub (used when deploying, so nothing the browser says is trusted).
     *
     * @return array<string, mixed>
     *
     * @throws BotHubException
     */
    public function repo(string $fullName): array
    {
        if (!RepoMapper::validFullName($fullName)) {
            throw new BotHubException(BotHubException::NOT_FOUND, 'That is not a GitHub repository.');
        }

        $mapped = RepoMapper::map($this->get('/repos/' . $fullName, true));
        if ($mapped === null) {
            throw new BotHubException(BotHubException::NOT_FOUND, 'GitHub returned something unexpected for that repository.');
        }

        return $mapped;
    }

    /** @throws BotHubException */
    private function get(string $path, bool $allowNotFound = false): array
    {
        $response = ($this->fetch)(self::API . $path, [
            'Accept' => 'application/vnd.github+json',
            'X-GitHub-Api-Version' => '2022-11-28',
        ]);

        $status = $response['status'];
        if ($status === 200 && is_array($response['body'])) {
            return $response['body'];
        }

        $remaining = $response['headers']['x-ratelimit-remaining'] ?? null;
        if ($status === 429 || ($status === 403 && ($remaining === '0' || isset($response['headers']['retry-after'])))) {
            $reset = (int) ($response['headers']['x-ratelimit-reset'] ?? 0);
            $retry = (int) ($response['headers']['retry-after'] ?? ($reset > 0 ? max(1, $reset - time()) : 60));
            throw new BotHubException(BotHubException::RATE_LIMITED, 'GitHub is asking us to slow down. Try again in a minute.', min($retry, 3600));
        }
        if ($status === 404 || $status === 451) {
            throw new BotHubException(BotHubException::NOT_FOUND, 'GitHub could not find that repository.');
        }
        if ($status === 422) {
            throw new BotHubException(BotHubException::BAD_QUERY, 'GitHub did not understand that search. Try different words.');
        }

        throw new BotHubException(BotHubException::UNAVAILABLE, 'Could not reach GitHub right now. Try again in a moment.');
    }
}
