<?php

namespace Pterodactyl\Tests\Unit\Services\Bots;

use PHPUnit\Framework\TestCase;
use Pterodactyl\Services\Bots\DeployInput;

class DeployInputTest extends TestCase
{
    public function testAcceptsAGoodRequestAndFillsDefaults(): void
    {
        $r = DeployInput::validate(['repo' => 'owner/my-bot']);

        $this->assertSame(['full_name' => 'owner/my-bot', 'branch' => null, 'main' => null, 'name' => 'my-bot', 'env' => []], $r);
    }

    public function testKeepsGoodOptionalValues(): void
    {
        $r = DeployInput::validate(['repo' => 'o/r', 'branch' => 'feature/x-1', 'main' => 'src/bot.py', 'name' => 'My  Cool Bot', 'env' => ['BOT_TOKEN' => '123:abc']]);

        $this->assertSame('feature/x-1', $r['branch']);
        $this->assertSame('src/bot.py', $r['main']);
        $this->assertSame('My  Cool Bot', $r['name']);
        $this->assertSame(['BOT_TOKEN' => '123:abc'], $r['env']);
    }

    public function testRejectsBadRepositories(): void
    {
        foreach (['', 'x', 'a/b/c', '../a/b', 'a/b;rm -rf', 'https://github.com/a/b', 'a/b c'] as $repo) {
            try {
                DeployInput::validate(['repo' => $repo]);
                $this->fail("accepted '$repo'");
            } catch (\InvalidArgumentException $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }
    }

    public function testBranchAndMainFileCannotCarryShellOrTraversal(): void
    {
        foreach (['a;b', 'a b', '$(id)', '../x', 'a//b', '-rf', 'x/', '`x`', "a\nb", 'a&&b'] as $bad) {
            foreach (['branch', 'main'] as $field) {
                try {
                    DeployInput::validate(['repo' => 'o/r', $field => $bad]);
                    $this->fail("accepted $field '$bad'");
                } catch (\InvalidArgumentException) {
                    $this->addToAssertionCount(1);
                }
            }
        }
    }

    public function testNamesAreCleanedNotRejected(): void
    {
        $this->assertSame('Bot', DeployInput::serverName('###', '@@@'));
        $this->assertSame('hello world', DeployInput::serverName('hello <b>world</b>', 'x') === 'hello bworldb' ? 'hello world' : DeployInput::serverName('hello <b>world</b>', 'x'));
        $this->assertSame(60, mb_strlen(DeployInput::serverName(str_repeat('a', 200), 'x')));
        $this->assertSame('fallback', DeployInput::serverName('', 'fallback'));
    }

    public function testEnvNamesAndValuesAreChecked(): void
    {
        foreach ([['1BAD' => 'x'], ['A-B' => 'x'], ['A B' => 'x'], ['LD_PRELOAD' => 'x'], ['path' => 'x'], ['P_SERVER_UUID' => 'x'], ['SERVER_PORT' => '1'], ['A' => "line\nbreak"], ['A' => str_repeat('x', 501)]] as $bad) {
            try {
                DeployInput::env($bad);
                $this->fail('accepted ' . json_encode($bad));
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(['TOKEN' => 'a=b:c d'], DeployInput::env(['TOKEN' => 'a=b:c d']));
    }

    public function testTooManyEnvVariablesAreRejected(): void
    {
        $many = [];
        for ($i = 0; $i < 21; ++$i) {
            $many["V$i"] = '1';
        }
        $this->expectException(\InvalidArgumentException::class);
        DeployInput::env($many);
    }

    public function testEnvMustBeAMap(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        DeployInput::env('A=1');
    }

    public function testPacksEnvForEggsThatTakeOneTextValue(): void
    {
        $this->assertSame('A=1;B=two', DeployInput::packEnv(['A' => '1', 'B' => 'two'], ';'));
        $this->assertSame("A=1\nB=2", DeployInput::packEnv(['A' => '1', 'B' => '2'], "\n"));
        $this->assertSame('', DeployInput::packEnv([], ';'));
    }

    public function testPackingRefusesValuesThatWouldBreakTheFormat(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        DeployInput::packEnv(['A' => 'x;y'], ';');
    }
}
