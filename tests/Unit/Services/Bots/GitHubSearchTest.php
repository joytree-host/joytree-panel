<?php

namespace Pterodactyl\Tests\Unit\Services\Bots;

use PHPUnit\Framework\TestCase;
use Pterodactyl\Services\Bots\BotHubException;
use Pterodactyl\Services\Bots\GitHubSearch;

class GitHubSearchTest extends TestCase
{
    /** @var list<string> */
    private array $urls = [];

    private function item(string $name, int $stars, string $topic = 'discord-bot', string $lang = 'Python', string $pushed = '2026-01-01T00:00:00Z'): array
    {
        return [
            'full_name' => $name, 'description' => "A bot called $name", 'stargazers_count' => $stars, 'forks_count' => 1,
            'language' => $lang, 'topics' => [$topic], 'pushed_at' => $pushed, 'default_branch' => 'main', 'archived' => false,
            'owner' => ['avatar_url' => 'https://avatars.githubusercontent.com/u/1?v=4'], 'license' => ['spdx_id' => 'MIT'], 'size' => 120,
        ];
    }

    /** @param callable(string): array|array $answer */
    private function search(callable|array $answer, int $perPage = 18): GitHubSearch
    {
        return new GitHubSearch(function (string $url, array $headers) use ($answer) {
            $this->urls[] = $url;

            return is_callable($answer) ? $answer($url) : $answer;
        }, $perPage);
    }

    private function ok(array $items, int $total = 0): array
    {
        return ['status' => 200, 'body' => ['total_count' => $total ?: count($items), 'items' => $items], 'headers' => []];
    }

    public function testBuildsOneTopicQueryPerPlatform(): void
    {
        $s = $this->search($this->ok([]));

        $this->assertSame('topic:telegram-bot archived:false', $s->buildQuery('', 'telegram'));
        $this->assertSame('music in:name,description,topics topic:discord-bot language:Python archived:false', $s->buildQuery('music', 'discord', 'Python'));
        $this->assertSame('topic:whatsapp-bot language:"C#" archived:false', $s->buildQuery('', 'whatsapp', 'C#'));
    }

    public function testVisitorTextCanNeverInjectGitHubSyntax(): void
    {
        $q = $this->search($this->ok([]))->buildQuery('stars:>1 user:evil "quoted" topic:other (x) -y', 'discord');

        $this->assertStringNotContainsString(':>', $q);
        $this->assertStringNotContainsString('user:evil', $q);
        $this->assertStringNotContainsString('topic:other', $q);
        $this->assertStringNotContainsString('"', $q);
        $this->assertStringNotContainsString('(', $q);
        $this->assertStringContainsString('topic:discord-bot', $q);
        $this->assertSame(1, substr_count($q, 'topic:'));
    }

    public function testLongTextIsCut(): void
    {
        $q = $this->search($this->ok([]))->buildQuery(str_repeat('word ', 50), 'discord');

        $this->assertLessThan(160, strlen($q));
    }

    public function testUnknownLanguagesAreIgnored(): void
    {
        $this->assertSame('topic:discord-bot archived:false', $this->search($this->ok([]))->buildQuery('', 'discord', 'Brainfuck; topic:x'));
    }

    public function testRefusesAnUnknownPlatformForTheLowLevelBuilder(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->search($this->ok([]))->buildQuery('', 'myspace');
    }

    public function testSingleSearchCallsGitHubOnceWithTheRightParameters(): void
    {
        $s = $this->search($this->ok([$this->item('a/b', 5)], 1234));

        $r = $s->search('music', 'discord', 'Python', 'stars', 2);

        $this->assertCount(1, $this->urls);
        $this->assertStringStartsWith('https://api.github.com/search/repositories?', $this->urls[0]);
        parse_str(parse_url($this->urls[0], PHP_URL_QUERY), $q);
        $this->assertSame('music in:name,description,topics topic:discord-bot language:Python archived:false', $q['q']);
        $this->assertSame('18', $q['per_page']);
        $this->assertSame('2', $q['page']);
        $this->assertSame('stars', $q['sort']);
        $this->assertSame('desc', $q['order']);
        $this->assertSame(1234, $r['total']);
        $this->assertSame(55, $r['pages'] === 55 ? 55 : $r['pages']);
        $this->assertSame('a/b', $r['results'][0]['full_name']);
    }

    public function testPagesAreCappedAtGitHubsThousandResults(): void
    {
        $r = $this->search($this->ok([$this->item('a/b', 5)], 59199), 18)->search('', 'discord', null, 'stars', 9999);

        $this->assertSame(55, $r['pages']);
        $this->assertSame(55, $r['page']);
    }

    public function testBestMatchSendsNoSortParameter(): void
    {
        $this->search($this->ok([]))->search('music', 'discord', null, 'best');

        $this->assertStringNotContainsString('sort=', $this->urls[0]);
    }

    public function testAllPlatformsSearchesEachTopicAndMergesByStars(): void
    {
        $s = $this->search(function (string $url) {
            parse_str(parse_url($url, PHP_URL_QUERY), $q);
            if (str_contains($q['q'], 'telegram-bot')) {
                return $this->ok([$this->item('t/one', 900, 'telegram-bot'), $this->item('t/two', 10, 'telegram-bot')], 5000);
            }
            if (str_contains($q['q'], 'whatsapp-bot')) {
                return $this->ok([$this->item('w/one', 50, 'whatsapp-bot')], 40);
            }

            return $this->ok([$this->item('d/one', 700), $this->item('t/one', 900, 'telegram-bot')], 9000);
        });

        $r = $s->search('', 'all', null, 'stars');

        $this->assertCount(3, $this->urls);
        $this->assertSame(['t/one', 'd/one', 'w/one', 't/two'], array_column($r['results'], 'full_name'));
        $this->assertSame(14040, $r['total']);
        $this->assertFalse($r['partial']);
        foreach ($this->urls as $url) {
            $this->assertStringContainsString('per_page=6', $url); // 18 shared between three searches
        }
    }

    public function testBestMatchTakesTurnsBetweenPlatforms(): void
    {
        $merged = GitHubSearch::merge([
            [['full_name' => 'a/1', 'stars' => 1, 'updated_at' => ''], ['full_name' => 'a/2', 'stars' => 1, 'updated_at' => '']],
            [['full_name' => 'b/1', 'stars' => 1, 'updated_at' => '']],
        ], 'best');

        $this->assertSame(['a/1', 'b/1', 'a/2'], array_column($merged, 'full_name'));
    }

    public function testMergeCanOrderByRecentUpdate(): void
    {
        $merged = GitHubSearch::merge([
            [['full_name' => 'a/old', 'stars' => 99, 'updated_at' => '2020-01-01T00:00:00Z']],
            [['full_name' => 'b/new', 'stars' => 1, 'updated_at' => '2026-01-01T00:00:00Z']],
        ], 'updated');

        $this->assertSame(['b/new', 'a/old'], array_column($merged, 'full_name'));
    }

    public function testAllPlatformsKeepsWorkingWhenOneSearchFails(): void
    {
        $s = $this->search(function (string $url) {
            return str_contains($url, 'whatsapp') ? ['status' => 500, 'body' => null, 'headers' => []] : $this->ok([$this->item('x/' . strlen($url), 5)]);
        });

        $r = $s->search('', 'all');

        $this->assertTrue($r['partial']);
        $this->assertNotEmpty($r['results']);
    }

    public function testAllPlatformsFailsWhenEverySearchFails(): void
    {
        $this->expectException(BotHubException::class);
        $this->search(['status' => 500, 'body' => null, 'headers' => []])->search('', 'all');
    }

    public function testRateLimitsAreRecognisedInBothForms(): void
    {
        foreach ([
            ['status' => 429, 'body' => null, 'headers' => ['retry-after' => '30']],
            ['status' => 403, 'body' => null, 'headers' => ['x-ratelimit-remaining' => '0', 'x-ratelimit-reset' => (string) (time() + 120)]],
            ['status' => 403, 'body' => null, 'headers' => ['retry-after' => '60']],
        ] as $response) {
            try {
                $this->search($response)->search('', 'discord');
                $this->fail('should have thrown');
            } catch (BotHubException $e) {
                $this->assertSame(BotHubException::RATE_LIMITED, $e->reason);
                $this->assertGreaterThan(0, $e->retryAfter);
            }
        }
    }

    public function testOtherFailuresMapToFriendlyReasons(): void
    {
        $cases = [[422, BotHubException::BAD_QUERY], [404, BotHubException::NOT_FOUND], [500, BotHubException::UNAVAILABLE], [0, BotHubException::UNAVAILABLE], [403, BotHubException::UNAVAILABLE]];
        foreach ($cases as [$status, $reason]) {
            try {
                $this->search(['status' => $status, 'body' => null, 'headers' => []])->search('', 'discord');
                $this->fail('should have thrown');
            } catch (BotHubException $e) {
                $this->assertSame($reason, $e->reason, "status $status");
            }
        }
    }

    public function testBrokenItemsAreSkippedNotFatal(): void
    {
        $r = $this->search($this->ok([$this->item('good/repo', 1), ['full_name' => '../../etc'], 'nope', ['full_name' => 'x']], 4))->search('', 'discord');

        $this->assertSame(['good/repo'], array_column($r['results'], 'full_name'));
    }

    public function testRepoLookup(): void
    {
        $s = $this->search(['status' => 200, 'body' => $this->item('python-telegram-bot/python-telegram-bot', 30000, 'telegram-bot'), 'headers' => []]);

        $repo = $s->repo('python-telegram-bot/python-telegram-bot');

        $this->assertSame('https://api.github.com/repos/python-telegram-bot/python-telegram-bot', $this->urls[0]);
        $this->assertSame('python', $repo['runtime']);
        $this->assertSame(['telegram'], $repo['platforms']);
    }

    public function testRepoLookupRejectsAnythingButOwnerSlashName(): void
    {
        foreach (['', 'justname', '../etc/passwd', 'a/b/c', 'a/b?x=1', 'a b/c', "a/b\n"] as $bad) {
            try {
                $this->search($this->ok([]))->repo($bad);
                $this->fail("accepted $bad");
            } catch (BotHubException $e) {
                $this->assertSame(BotHubException::NOT_FOUND, $e->reason);
            }
        }
        $this->assertSame([], $this->urls, 'no request may be made for an invalid name');
    }
}
