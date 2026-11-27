<?php

namespace Pterodactyl\Services\Store;

use Pterodactyl\Models\Server;

/**
 * Joytree: works out what kind of Minecraft server this is (Paper, Fabric, Forge ...) and which
 * game version it runs, so the store can filter to what will actually work.
 */
final class ServerProfile
{
    public const FAMILIES = ['paper', 'velocity', 'bungeecord', 'fabric', 'quilt', 'forge', 'neoforge', 'vanilla', 'unknown'];

    public function __construct(
        public readonly string $family,
        public readonly ?string $version,
        public readonly bool $minecraft,
    ) {
    }

    public static function fromServer(Server $server): self
    {
        $server->loadMissing(['egg', 'variables']);

        $eggName = (string) $server->egg?->name;
        $variables = [];
        foreach ($server->variables as $variable) {
            $variables[strtoupper($variable->env_variable)] = (string) ($variable->server_value ?? $variable->default_value);
        }

        $version = null;
        foreach (['MINECRAFT_VERSION', 'MC_VERSION', 'VERSION', 'MC_VER'] as $key) {
            $candidate = self::normaliseVersion($variables[$key] ?? '');
            if ($candidate !== null) {
                $version = $candidate;
                break;
            }
        }

        $haystack = strtolower($eggName . ' ' . ($variables['SERVER_JARFILE'] ?? '') . ' ' . ($variables['TYPE'] ?? '') . ' ' . ($variables['MINECRAFT_TYPE'] ?? ''));

        return new self(self::detectFamily($haystack), $version, self::looksLikeMinecraft($haystack, $variables));
    }

    public static function detectFamily(string $haystack): string
    {
        $haystack = strtolower($haystack);
        $map = [
            'neoforge' => 'neoforge',
            'neo forge' => 'neoforge',
            'quilt' => 'quilt',
            'fabric' => 'fabric',
            'forge' => 'forge',
            'velocity' => 'velocity',
            'bungee' => 'bungeecord',
            'waterfall' => 'bungeecord',
            'paper' => 'paper',
            'purpur' => 'paper',
            'folia' => 'paper',
            'pufferfish' => 'paper',
            'spigot' => 'paper',
            'bukkit' => 'paper',
            'leaf' => 'paper',
            'vanilla' => 'vanilla',
        ];

        foreach ($map as $needle => $family) {
            if (str_contains($haystack, $needle)) {
                return $family;
            }
        }

        return 'unknown';
    }

    /** "1.21.4" (or a year style "26.1") stays, "latest" and anything else becomes null. */
    public static function normaliseVersion(string $value): ?string
    {
        $value = trim($value);

        return preg_match('/^\d{1,2}\.\d{1,2}(\.\d{1,2})?$/', $value) ? $value : null;
    }

    private static function looksLikeMinecraft(string $haystack, array $variables): bool
    {
        return str_contains($haystack, 'minecraft')
            || isset($variables['MINECRAFT_VERSION'])
            || self::detectFamily($haystack) !== 'unknown';
    }

    /** Which project kinds make sense on this server. */
    public function supports(): array
    {
        return match ($this->family) {
            'paper' => ['plugin', 'datapack'],
            'velocity', 'bungeecord' => ['plugin'],
            'fabric', 'quilt', 'forge', 'neoforge' => ['mod', 'modpack', 'datapack'],
            'vanilla' => ['datapack'],
            default => ['plugin', 'mod', 'modpack', 'datapack'],
        };
    }

    /** Modrinth loader categories to filter a given project kind by. */
    public function loaders(string $type): array
    {
        if ($type === 'datapack') {
            return ['datapack'];
        }

        return match ($this->family) {
            'paper' => $type === 'plugin' ? ['paper', 'spigot', 'bukkit', 'purpur', 'folia'] : [],
            'velocity' => ['velocity'],
            'bungeecord' => ['bungeecord', 'waterfall'],
            'fabric' => ['fabric'],
            'quilt' => ['quilt', 'fabric'],
            'forge' => ['forge'],
            'neoforge' => ['neoforge'],
            default => $type === 'plugin' ? ['paper', 'spigot', 'bukkit', 'purpur', 'folia', 'velocity', 'bungeecord'] : ['fabric', 'quilt', 'forge', 'neoforge'],
        };
    }

    public function toArray(): array
    {
        return [
            'family' => $this->family,
            'version' => $this->version,
            'minecraft' => $this->minecraft,
            'supports' => $this->supports(),
        ];
    }
}
