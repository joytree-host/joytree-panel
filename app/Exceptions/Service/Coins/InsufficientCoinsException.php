<?php

namespace Pterodactyl\Exceptions\Service\Coins;

use Pterodactyl\Exceptions\DisplayException;

class InsufficientCoinsException extends DisplayException
{
    public function __construct(public readonly int $balance, public readonly int $needed)
    {
        parent::__construct(sprintf('Not enough coins: %d needed, %d available.', $needed, $balance));
    }

    public function getStatusCode(): int
    {
        return 402;
    }
}
