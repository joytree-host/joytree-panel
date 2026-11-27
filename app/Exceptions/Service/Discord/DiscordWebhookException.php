<?php

namespace Pterodactyl\Exceptions\Service\Discord;

use Pterodactyl\Exceptions\PterodactylException;

class DiscordWebhookException extends PterodactylException
{
    public const REASON_GONE = 'gone';
    public const REASON_MESSAGE_GONE = 'message_gone';
    public const REASON_RATE_LIMITED = 'rate_limited';
    public const REASON_FAILED = 'failed';

    public function __construct(string $message, public readonly string $reason = self::REASON_FAILED, public readonly float $retryAfter = 0.0)
    {
        parent::__construct($message);
    }

    /** The webhook was deleted or its token is no longer valid, so it must not be used again. */
    public function webhookIsGone(): bool
    {
        return $this->reason === self::REASON_GONE;
    }

    /** Only the status message was deleted: the webhook itself is fine and the message can be re-posted. */
    public function messageIsGone(): bool
    {
        return $this->reason === self::REASON_MESSAGE_GONE;
    }

    public function isRateLimited(): bool
    {
        return $this->reason === self::REASON_RATE_LIMITED;
    }
}
