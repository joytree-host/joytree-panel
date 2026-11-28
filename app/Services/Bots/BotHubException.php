<?php

namespace Pterodactyl\Services\Bots;

/** Joytree Bot Hub: a problem talking to GitHub, with a message that is safe to show to users. */
class BotHubException extends \RuntimeException
{
    public const RATE_LIMITED = 'rate_limited';
    public const BAD_QUERY = 'bad_query';
    public const NOT_FOUND = 'not_found';
    public const UNAVAILABLE = 'unavailable';

    public function __construct(public readonly string $reason, string $message, public readonly int $retryAfter = 0)
    {
        parent::__construct($message);
    }
}
