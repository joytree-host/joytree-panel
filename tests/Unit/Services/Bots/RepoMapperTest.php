<?php

namespace Pterodactyl\Tests\Unit\Services\Bots;

use PHPUnit\Framework\TestCase;
use Pterodactyl\Services\Bots\Runtime;
use Pterodactyl\Services\Bots\RepoMapper;

class RepoMapperTest extends TestCase
{
    private function raw(array $over = []): array
    {
        return $over + [
            'full_name' => 'Cog-Creators/Red-DiscordBot', 'description' => "A bot\nwith lines", 'stargazers_count' => 5780,
            'forks_count' => 2400, 'language' => 'Python', 'topics' => ['discord-bot', 'music', 'Bad Topic!', 'telegram-bot'],
            'pushed_at' => '2026-02-03T04:05:06Z', 'default_branch' => 'V3/develop', 'archived' => false, 'size' => 51200,
            'owner' => ['avatar_url' => 'https://avatars.githubusercontent.com/u/12345?v=4'], 'license' => ['spdx_id' => 'GPL-3.0'],
        ];
    }

    public function testMapsAFullRepository(): void
    {
        $r = RepoMapper::map($this->raw());

        $this->assertSame('Cog-Creators/Red-DiscordBot', $r['full_name']);
        $this->assertSame('Red-DiscordBot', $r['name']);
        $this->assertSame('Cog-Creators', $r['owner']);
        $this->assertSame('https://github.com/Cog-Creators/Red-DiscordBot', $r['url']);
        $this->assertSame('A bot with lines', $r['description']);
        $this->assertSame(['discord-bot', 'music', 'telegram-bot'], $r['topics']);
        $this->assertSame(['telegram', 'discord'], $r['platforms']);
        $this->assertSame('python', $r['runtime']);
        $this->assertSame('V3/develop', $r['default_branch']);
        $this->assertSame('GPL-3.0', $r['license']);
        $this->assertSame(51200, $r['size_kb']);
        $this->assertSame('2026-02-03T04:05:06Z', $r['updated_at']);
    }

    public function testRejectsAnythingThatIsNotAGitHubRepository(): void
    {
        foreach ([null, 'x', [], ['full_name' => 5], ['full_name' => '../x/y'], ['full_name' => 'a/b/c'], ['full_name' => 'a/..'], ['full_name' => '-a/b']] as $bad) {
            $this->assertNull(RepoMapper::map($bad), json_encode($bad));
        }
    }

    public function testLinksAreRebuiltNeverCopied(): void
    {
        $r = RepoMapper::map($this->raw(['html_url' => 'https://evil.example/phish', 'homepage' => 'javascript:alert(1)']));

        $this->assertSame('https://github.com/Cog-Creators/Red-DiscordBot', $r['url']);
        $this->assertArrayNotHasKey('homepage', $r);
    }

    public function testAvatarMustComeFromGitHubsAvatarHost(): void
    {
        $this->assertNull(RepoMapper::map($this->raw(['owner' => ['avatar_url' => 'https://evil.example/a.png']]))['owner_avatar']);
        $this->assertNull(RepoMapper::map($this->raw(['owner' => ['avatar_url' => 'http://avatars.githubusercontent.com/u/1']]))['owner_avatar']);
        $this->assertNotNull(RepoMapper::map($this->raw())['owner_avatar']);
    }

    public function testToleratesMissingFields(): void
    {
        $r = RepoMapper::map(['full_name' => 'a/b']);

        $this->assertSame(0, $r['stars']);
        $this->assertNull($r['language']);
        $this->assertNull($r['runtime']);
        $this->assertSame('main', $r['default_branch']);
        $this->assertSame([], $r['topics']);
        $this->assertSame('', $r['description']);
    }

    public function testLongDescriptionsAreCut(): void
    {
        $this->assertLessThanOrEqual(300, mb_strlen(RepoMapper::map($this->raw(['description' => str_repeat('é', 1000)]))['description']));
    }

    public function testOddLicensesAndBranchesAreDropped(): void
    {
        $r = RepoMapper::map($this->raw(['license' => ['spdx_id' => 'NOASSERTION'], 'default_branch' => '../../x']));

        $this->assertNull($r['license']);
        $this->assertSame('main', $r['default_branch']);
    }

    public function testRuntimeFollowsTheLanguage(): void
    {
        $this->assertSame('node', Runtime::forLanguage('JavaScript'));
        $this->assertSame('node', Runtime::forLanguage('typescript'));
        $this->assertSame('python', Runtime::forLanguage('Python'));
        $this->assertNull(Runtime::forLanguage('Go'));
        $this->assertNull(Runtime::forLanguage(null));
    }
}
