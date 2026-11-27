<?php

namespace Pterodactyl\Tests\Unit\Services\Discord;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Pterodactyl\Services\Discord\CrashDetector;

class CrashDetectorTest extends TestCase
{
    #[DataProvider('cases')]
    public function testEvaluate(?string $prev, ?int $prevUp, string $state, ?int $up, bool $intentional, bool $open, ?string $expected): void
    {
        $this->assertSame($expected, CrashDetector::evaluate($prev, $prevUp, $state, $up, $intentional, $open));
    }

    public static function cases(): array
    {
        return [
            'first ever check never alerts' => [null, null, 'offline', null, false, false, null],
            'running to offline is a crash' => ['running', 100000, 'offline', null, false, false, CrashDetector::CRASHED],
            'starting to offline is a crash' => ['starting', null, 'offline', null, false, false, CrashDetector::CRASHED],
            'a deliberate stop is not a crash' => ['running', 100000, 'offline', null, true, false, null],
            'offline staying offline is quiet' => ['offline', null, 'offline', null, false, false, null],
            'stopping is not a crash' => ['running', 100000, 'stopping', 500, false, false, null],
            'running to starting means it was restarted' => ['running', 100000, 'starting', null, false, false, CrashDetector::RESTARTED],
            'a deliberate restart is quiet' => ['running', 100000, 'starting', null, true, false, null],
            'uptime counter starting over means a hidden restart' => ['running', 600000, 'running', 20000, false, false, CrashDetector::RESTARTED],
            'a small uptime wobble is ignored' => ['running', 600000, 'running', 597000, false, false, null],
            'uptime growing is normal' => ['running', 60000, 'running', 120000, false, false, null],
            'deliberate hidden restart is quiet' => ['running', 600000, 'running', 20000, true, false, null],
            'server back after a crash' => ['offline', null, 'running', 3000, false, true, CrashDetector::RECOVERED],
            'still booting after a crash stays quiet' => ['offline', null, 'starting', null, false, true, null],
            'node goes down' => ['running', 100000, 'unreachable', null, false, false, CrashDetector::UNREACHABLE],
            'node stays down' => ['unreachable', null, 'unreachable', null, false, true, null],
            'node comes back' => ['unreachable', null, 'running', 1000, false, true, CrashDetector::NODE_RECOVERED],
            'node comes back but nothing was announced' => ['unreachable', null, 'running', 1000, false, false, null],
            'suspended to running is quiet' => ['suspended', null, 'running', 1000, false, false, null],
        ];
    }
}
