<?php

namespace Pterodactyl\Services\Bots;

/**
 * Which kind of server a bot needs, decided from the repository's main language. Only languages that have a "run
 * straight from a Git repository" egg are deployable; everything else is shown but cannot be deployed yet.
 */
final class Runtime
{
    public const NODE = 'node';
    public const PYTHON = 'python';

    private const BY_LANGUAGE = [
        'javascript' => self::NODE,
        'typescript' => self::NODE,
        'python' => self::PYTHON,
    ];

    public static function forLanguage(?string $language): ?string
    {
        return $language === null ? null : (self::BY_LANGUAGE[strtolower($language)] ?? null);
    }
}
