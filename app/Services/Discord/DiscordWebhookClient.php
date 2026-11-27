<?php

namespace Pterodactyl\Services\Discord;

use Illuminate\Http\Client\Response;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Factory as HttpFactory;
use Pterodactyl\Exceptions\Service\Discord\DiscordWebhookException;

/**
 * Joytree: talks to a Discord webhook. Everything a user can influence is locked down:
 * only https://discord.com/api/webhooks/<id>/<token> style URLs are ever called (no redirects),
 * and no message can ping anyone that was not explicitly allowed.
 */
class DiscordWebhookClient
{
    public const WEBHOOK_PATTERN = '#^https://(?:(?:canary|ptb)\.)?discord(?:app)?\.com/api(?:/v\d+)?/webhooks/(\d{15,25})/([A-Za-z0-9_\-]{20,120})$#';

    public function __construct(private HttpFactory $http)
    {
    }

    public static function isValidWebhookUrl(?string $url): bool
    {
        return is_string($url) && preg_match(self::WEBHOOK_PATTERN, $url) === 1;
    }

    /**
     * Posts a new message and returns its id.
     *
     * @param array<string, mixed> $payload
     *
     * @throws DiscordWebhookException
     */
    public function send(string $webhookUrl, array $payload): string
    {
        $response = $this->request($webhookUrl)->post($webhookUrl . '?wait=true', $this->sanitize($payload));
        $this->assertSuccessful($response);

        $id = $response->json('id');
        if (!is_string($id) || $id === '') {
            throw new DiscordWebhookException('Discord did not return a message id.');
        }

        return $id;
    }

    /**
     * Edits a message that was posted by this webhook earlier.
     *
     * @param array<string, mixed> $payload
     *
     * @throws DiscordWebhookException
     */
    public function edit(string $webhookUrl, string $messageId, array $payload): void
    {
        if (!preg_match('/^\d{15,25}$/', $messageId)) {
            throw new DiscordWebhookException('Invalid message id.', DiscordWebhookException::REASON_MESSAGE_GONE);
        }

        $response = $this->request($webhookUrl)->patch($webhookUrl . '/messages/' . $messageId, $this->sanitize($payload));
        $this->assertSuccessful($response);
    }

    private function request(string $webhookUrl): PendingRequest
    {
        if (!self::isValidWebhookUrl($webhookUrl)) {
            throw new DiscordWebhookException('That is not a Discord webhook URL.', DiscordWebhookException::REASON_GONE);
        }

        return $this->http->acceptJson()->asJson()->timeout(8)->connectTimeout(4)->withoutRedirecting();
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    private function sanitize(array $payload): array
    {
        // Mentions only work if they were explicitly listed by the caller; "@everyone" and "@here" never do.
        $allowed = $payload['allowed_mentions'] ?? [];
        $payload['allowed_mentions'] = [
            'parse' => [],
            'users' => array_values(array_filter($allowed['users'] ?? [], fn ($id) => preg_match('/^\d{15,25}$/', (string) $id))),
            'roles' => array_values(array_filter($allowed['roles'] ?? [], fn ($id) => preg_match('/^\d{15,25}$/', (string) $id))),
        ];
        $payload['username'] = $payload['username'] ?? 'Joytree';

        return $payload;
    }

    /**
     * @throws DiscordWebhookException
     */
    private function assertSuccessful(Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        $status = $response->status();
        $code = (int) $response->json('code', 0);

        if ($status === 429) {
            $retry = (float) ($response->json('retry_after') ?? $response->header('Retry-After') ?: 1);
            throw new DiscordWebhookException('Discord is rate limiting this webhook.', DiscordWebhookException::REASON_RATE_LIMITED, $retry);
        }

        if ($status === 404 && $code === 10008) {
            throw new DiscordWebhookException('The status message was deleted.', DiscordWebhookException::REASON_MESSAGE_GONE);
        }

        if (in_array($status, [401, 403, 404], true)) {
            throw new DiscordWebhookException('The webhook no longer exists or its token is invalid.', DiscordWebhookException::REASON_GONE);
        }

        throw new DiscordWebhookException(sprintf('Discord answered with HTTP %d.', $status));
    }
}
