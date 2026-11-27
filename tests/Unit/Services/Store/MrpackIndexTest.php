<?php

namespace Pterodactyl\Tests\Unit\Services\Store;

use PHPUnit\Framework\TestCase;
use Pterodactyl\Services\Store\MrpackIndex;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Services\Store\ServerProfile;

class MrpackIndexTest extends TestCase
{
    private function index(array $files, int $max = 100): MrpackIndex
    {
        return MrpackIndex::parse(json_encode([
            'formatVersion' => 1,
            'game' => 'minecraft',
            'name' => 'Pack',
            'dependencies' => ['minecraft' => '1.20.1', 'fabric-loader' => '0.15.0'],
            'files' => $files,
        ]), ['mods', 'config'], ['cdn.modrinth.com', 'github.com'], $max);
    }

    public function testKeepsOnlySafeServerFiles(): void
    {
        $index = $this->index([
            ['path' => 'mods/a.jar', 'downloads' => ['https://cdn.modrinth.com/a.jar'], 'fileSize' => 10],
            ['path' => 'mods/client.jar', 'downloads' => ['https://cdn.modrinth.com/c.jar'], 'env' => ['server' => 'unsupported']],
            ['path' => '../../evil.sh', 'downloads' => ['https://cdn.modrinth.com/e']],
            ['path' => 'mods/b.jar', 'downloads' => ['http://evil.com/b.jar', 'https://evil.com/b.jar']],
            ['path' => 'mods/c.jar', 'downloads' => ['https://evil.com/x', 'https://github.com/o/r/c.jar']],
            ['path' => 'MODS/a.jar', 'downloads' => ['https://cdn.modrinth.com/dup.jar']],
        ]);

        $this->assertSame(['mods/a.jar', 'mods/c.jar'], array_column($index->files(), 'path'));
        $this->assertCount(2, $index->skipped());
    }

    public function testReadsRequirements(): void
    {
        $this->assertSame(
            ['minecraft' => '1.20.1', 'loader' => 'fabric', 'loader_version' => '0.15.0'],
            $this->index([])->requirements()
        );
    }

    public function testRejectsUnknownFormat(): void
    {
        $this->expectException(DisplayException::class);
        MrpackIndex::parse('{"formatVersion":2}', ['mods'], ['cdn.modrinth.com'], 10);
    }

    public function testRejectsHugePacks(): void
    {
        $this->expectException(DisplayException::class);
        $this->index([['path' => 'mods/a.jar', 'downloads' => []], ['path' => 'mods/b.jar', 'downloads' => []]], 1);
    }

    public function testCompatibility(): void
    {
        $needs = $this->index([])->requirements();

        $this->assertTrue(MrpackIndex::compatibility($needs, 'fabric', '1.20.1')['ok']);
        $this->assertTrue(MrpackIndex::compatibility($needs, 'quilt', '1.20.1')['ok']);
        $this->assertFalse(MrpackIndex::compatibility($needs, 'forge', '1.20.1')['ok']);
        $this->assertFalse(MrpackIndex::compatibility($needs, 'paper', '1.20.1')['ok']);
        $this->assertFalse(MrpackIndex::compatibility($needs, 'fabric', '1.21')['ok']);
        $this->assertTrue(MrpackIndex::compatibility($needs, 'unknown', null)['ok']);
    }

    public function testServerProfileDetection(): void
    {
        $this->assertSame('paper', ServerProfile::detectFamily('Paper'));
        $this->assertSame('neoforge', ServerProfile::detectFamily('NeoForge'));
        $this->assertSame('fabric', ServerProfile::detectFamily('Fabric Minecraft'));
        $this->assertSame('bungeecord', ServerProfile::detectFamily('BungeeCord'));
        $this->assertSame('unknown', ServerProfile::detectFamily('Rust'));
        $this->assertSame('1.21.4', ServerProfile::normaliseVersion('1.21.4'));
        $this->assertNull(ServerProfile::normaliseVersion('latest'));
    }
}
