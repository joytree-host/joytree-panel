<?php

namespace Pterodactyl\Tests\Integration\Services\Discord;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Pterodactyl\Services\Discord\DiscordWebhookClient;
use Pterodactyl\Tests\Integration\IntegrationTestCase;
use Pterodactyl\Exceptions\Service\Discord\DiscordWebhookException;

class DiscordWebhookClientTest extends IntegrationTestCase
{
    private const URL = 'https://discord.com/api/webhooks/123456789012345678/abcdefghijklmnopqrstuvwxyz_ABCDEF-0123456789';

    private function client(): DiscordWebhookClient
    {
        return $this->app->make(DiscordWebhookClient::class);
    }

    public function testSendReturnsTheMessageId(): void
    {
        Http::fake(['discord.com/*' => Http::response(['id' => '999999999999999999'], 200)]);

        $this->assertSame('999999999999999999', $this->client()->send(self::URL, ['content' => 'hi']));
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && str_ends_with($r->url(), '?wait=true'));
    }

    public function testEveryoneAndHereCanNeverBePinged(): void
    {
        Http::fake(['discord.com/*' => Http::response(['id' => '999999999999999999'], 200)]);

        $this->client()->send(self::URL, [
            'content' => '@everyone <@111111111111111111>',
            'allowed_mentions' => ['parse' => ['everyone', 'roles', 'users'], 'users' => ['111111111111111111', 'not-an-id'], 'roles' => []],
        ]);

        Http::assertSent(function (Request $r) {
            return $r['allowed_mentions'] === ['parse' => [], 'users' => ['111111111111111111'], 'roles' => []];
        });
    }

    public function testEditPatchesTheMessage(): void
    {
        Http::fake(['discord.com/*' => Http::response([], 200)]);

        $this->client()->edit(self::URL, '999999999999999999', ['content' => 'x']);

        Http::assertSent(fn (Request $r) => $r->method() === 'PATCH' && str_ends_with($r->url(), '/messages/999999999999999999'));
    }

    public function testInvalidUrlsAreRejectedWithoutAnyRequest(): void
    {
        Http::fake();

        try {
            $this->client()->send('https://evil.example/api/webhooks/123456789012345678/abcdefghijklmnopqrstuvwxyz', []);
            $this->fail('Expected an exception.');
        } catch (DiscordWebhookException $exception) {
            $this->assertTrue($exception->webhookIsGone());
        }

        Http::assertNothingSent();
    }

    public function testRedirectsAreNeverFollowed(): void
    {
        Http::fake(['discord.com/*' => Http::response('', 302, ['Location' => 'http://169.254.169.254/'])]);

        $this->expectException(DiscordWebhookException::class);
        $this->client()->send(self::URL, []);
    }

    public function testErrorsAreClassified(): void
    {
        $cases = [
            'message deleted' => [Http::response(['code' => 10008], 404), 'messageIsGone'],
            'webhook deleted' => [Http::response(['code' => 10015], 404), 'webhookIsGone'],
            'bad token' => [Http::response(['code' => 50027], 401), 'webhookIsGone'],
            'rate limited' => [Http::response(['retry_after' => 2.5], 429), 'isRateLimited'],
        ];

        foreach ($cases as $label => [$response, $check]) {
            Http::swap(new \Illuminate\Http\Client\Factory());
            Http::fake(['discord.com/*' => $response]);
            try {
                $this->client()->edit(self::URL, '999999999999999999', []);
                $this->fail("$label: expected an exception");
            } catch (DiscordWebhookException $exception) {
                $this->assertTrue($exception->$check(), $label);
            }
        }

        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['discord.com/*' => Http::response([], 500)]);
        try {
            $this->client()->send(self::URL, []);
            $this->fail('Expected an exception.');
        } catch (DiscordWebhookException $exception) {
            $this->assertFalse($exception->webhookIsGone());
            $this->assertFalse($exception->isRateLimited());
        }
    }
}
