<?php

namespace Pterodactyl\Tests\Unit\Services\Bots;

use PHPUnit\Framework\TestCase;
use Pterodactyl\Services\Bots\BotEnvironment;

class BotEnvironmentTest extends TestCase
{
    private function runtime(array $over = []): array
    {
        return array_replace_recursive([
            'label' => 'Node.js', 'default_main' => 'index.js', 'env_separator' => ';',
            'variables' => ['repo' => 'GIT_ADDRESS', 'branch' => 'BRANCH', 'main' => 'JS_FILE', 'auto_update' => 'AUTO_UPDATE', 'env' => 'CUSTOM_ENVIRONMENT_VARIABLES'],
        ], $over);
    }

    private function defaults(): array
    {
        return ['GIT_ADDRESS' => '', 'BRANCH' => '', 'JS_FILE' => 'index.js', 'AUTO_UPDATE' => '0', 'CUSTOM_ENVIRONMENT_VARIABLES' => '', 'NODE_PACKAGES' => 'axios'];
    }

    private function repo(): array
    {
        return ['full_name' => 'owner/my-bot', 'default_branch' => 'trunk'];
    }

    private function in(array $over = []): array
    {
        return $over + ['branch' => null, 'main' => null, 'env' => []];
    }

    public function testFillsTheVariablesTheHubControls(): void
    {
        $env = BotEnvironment::build($this->defaults(), $this->runtime(), $this->repo(), $this->in());

        $this->assertSame('https://github.com/owner/my-bot.git', $env['GIT_ADDRESS']);
        $this->assertSame('trunk', $env['BRANCH']);
        $this->assertSame('index.js', $env['JS_FILE']);
        $this->assertSame('1', $env['AUTO_UPDATE']);
    }

    public function testKeepsEveryOtherEggDefault(): void
    {
        $env = BotEnvironment::build($this->defaults(), $this->runtime(), $this->repo(), $this->in());

        $this->assertSame('axios', $env['NODE_PACKAGES']);
        $this->assertSame(array_keys($this->defaults()), array_keys($env));
    }

    public function testChosenBranchAndStartFileWin(): void
    {
        $env = BotEnvironment::build($this->defaults(), $this->runtime(), $this->repo(), $this->in(['branch' => 'dev', 'main' => 'src/bot.js']));

        $this->assertSame('dev', $env['BRANCH']);
        $this->assertSame('src/bot.js', $env['JS_FILE']);
    }

    public function testUsesTheConfiguredVariableNames(): void
    {
        $runtime = $this->runtime(['variables' => ['repo' => 'REPO_URL', 'main' => 'ENTRY']]);
        $env = BotEnvironment::build(['REPO_URL' => '', 'ENTRY' => '', 'BRANCH' => '', 'AUTO_UPDATE' => ''], $runtime, $this->repo(), $this->in());

        $this->assertSame('https://github.com/owner/my-bot.git', $env['REPO_URL']);
        $this->assertSame('index.js', $env['ENTRY']);
    }

    public function testOptionalVariablesThatTheEggLacksAreSimplySkipped(): void
    {
        $env = BotEnvironment::build(['GIT_ADDRESS' => ''], $this->runtime(), $this->repo(), $this->in());

        $this->assertSame(['GIT_ADDRESS' => 'https://github.com/owner/my-bot.git'], $env);
    }

    public function testAnEggWithoutARepositoryVariableIsAConfigurationError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('has no "GIT_ADDRESS" variable');
        BotEnvironment::build(['BRANCH' => ''], $this->runtime(), $this->repo(), $this->in());
    }

    public function testPacksCustomEnvironmentIntoTheEggsSingleVariable(): void
    {
        $env = BotEnvironment::build($this->defaults(), $this->runtime(), $this->repo(), $this->in(['env' => ['BOT_TOKEN' => '123:abc', 'LANG' => 'en']]));

        $this->assertSame('BOT_TOKEN=123:abc;LANG=en', $env['CUSTOM_ENVIRONMENT_VARIABLES']);
    }

    public function testCustomEnvironmentIsRefusedWhenTheRuntimeHasNoSuchVariable(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('.env file');
        BotEnvironment::build($this->defaults(), $this->runtime(['variables' => ['env' => null]]), $this->repo(), $this->in(['env' => ['A' => '1']]));
    }

    public function testCustomEnvironmentIsRefusedWhenTheEggDoesNotHaveTheVariable(): void
    {
        $defaults = $this->defaults();
        unset($defaults['CUSTOM_ENVIRONMENT_VARIABLES']);

        $this->expectException(\InvalidArgumentException::class);
        BotEnvironment::build($defaults, $this->runtime(), $this->repo(), $this->in(['env' => ['A' => '1']]));
    }

    public function testValuesThatWouldBreakTheSeparatorAreRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        BotEnvironment::build($this->defaults(), $this->runtime(), $this->repo(), $this->in(['env' => ['A' => 'x;y']]));
    }

    public function testNoEnvironmentLeavesTheEggVariableUntouched(): void
    {
        $this->assertSame('', BotEnvironment::build($this->defaults(), $this->runtime(), $this->repo(), $this->in())['CUSTOM_ENVIRONMENT_VARIABLES']);
    }
}
