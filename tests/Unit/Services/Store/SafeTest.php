<?php

namespace Pterodactyl\Tests\Unit\Services\Store;

use PHPUnit\Framework\TestCase;
use Pterodactyl\Services\Store\Safe;
use PHPUnit\Framework\Attributes\DataProvider;

class SafeTest extends TestCase
{
    #[DataProvider('filenames')]
    public function testFilename(string $input, ?string $expected): void
    {
        $this->assertSame($expected, Safe::filename($input, ['jar']));
    }

    public static function filenames(): array
    {
        return [
            'plain' => ['Essentials.jar', 'Essentials.jar'],
            'spaces' => ['Essentials X 2.21.jar', 'Essentials_X_2.21.jar'],
            'traversal' => ['../../etc/passwd', null],
            'windows traversal' => ['..\\..\\evil.jar', 'evil.jar'],
            'leading dot' => ['.hidden.jar', 'hidden.jar'],
            'wrong extension' => ['setup.exe', null],
            'empty' => ['', null],
        ];
    }

    #[DataProvider('packPaths')]
    public function testPackPath(string $input, ?string $expected): void
    {
        $this->assertSame($expected, Safe::packPath($input, ['mods', 'config']));
    }

    public static function packPaths(): array
    {
        return [
            'mod' => ['mods/a.jar', 'mods/a.jar'],
            'nested config' => ['config/x/y.toml', 'config/x/y.toml'],
            'parent' => ['../mods/a.jar', null],
            'hidden parent' => ['mods/../../a.jar', null],
            'absolute' => ['/mods/a.jar', null],
            'drive' => ['C:/mods/a.jar', null],
            'backslash' => ['mods\\a.jar', null],
            'root file' => ['server.properties', null],
            'other root' => ['cron/evil.sh', null],
            'nul byte' => ["mods/a\0.jar", null],
            'empty segment' => ['mods//a.jar', null],
        ];
    }

    #[DataProvider('urls')]
    public function testAllowedUrl(string $url, bool $expected): void
    {
        $this->assertSame($expected, Safe::allowedUrl($url, ['cdn.modrinth.com']));
    }

    public static function urls(): array
    {
        return [
            'ok' => ['https://cdn.modrinth.com/data/x/a.jar', true],
            'http' => ['http://cdn.modrinth.com/a.jar', false],
            'suffix trick' => ['https://cdn.modrinth.com.evil.com/a.jar', false],
            'userinfo' => ['https://evil.com@cdn.modrinth.com/a.jar', false],
            'port' => ['https://cdn.modrinth.com:8443/a.jar', false],
            'other host' => ['https://example.com/a.jar', false],
        ];
    }
}
