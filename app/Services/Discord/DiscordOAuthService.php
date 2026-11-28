<?php

namespace Pterodactyl\Services\Discord;

use Illuminate\Support\Str;
use Pterodactyl\Models\User;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\DiscordAccount;
use Pterodactyl\Exceptions\DisplayException;
use Illuminate\Http\Client\Factory as HttpFactory;

/**
 * JOYTREE: links a panel user to a Discord account with the standard OAuth2 code flow.
 * Only the "identify" scope is requested and the access token is revoked as soon as the profile has been read.
 */
class DiscordOAuthService
{
    public const AUTHORIZE_URL = 'https://discord.com/oauth2/authorize';
    public const API = 'https://discord.com/api/v10';
    private const STATE_TTL_SECONDS = 600;

    public function __construct(private HttpFactory $http)
    {
    }

    public function isConfigured(): bool
    {
        return filled(config('services.discord.client_id')) && filled(config('services.discord.client_secret'));
    }

    public function redirectUri(): string
    {
        return rtrim((string) config('app.url'), '/') . '/account/discord/callback';
    }

    /**
     * Starts a link attempt: the returned URL is where the browser must be sent. The random "state" is bound to the
     * user who started it and can be used once, which stops someone from linking their Discord to another person's session.
     *
     * @throws DisplayException
     */
    public function authorizeUrl(User $user): string
    {
        if (!$this->isConfigured()) {
            throw new DisplayException('Discord linking is not set up on this panel. Ask an administrator to add the Discord application keys.');
        }

        $state = Str::random(40);
        Cache::put($this->stateKey($state), $user->id, self::STATE_TTL_SECONDS);

        return self::AUTHORIZE_URL . '?' . http_build_query([
            'client_id' => config('services.discord.client_id'),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => 'identify',
            'state' => $state,
            'prompt' => 'consent',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Finishes a link attempt.
     *
     * @throws DisplayException
     */
    public function link(User $user, string $code, string $state): DiscordAccount
    {
        $owner = Cache::pull($this->stateKey($state));
        if ($owner === null || (int) $owner !== (int) $user->id) {
            throw new DisplayException('This link request expired. Please start again.');
        }

        $token = $this->http->asForm()->acceptJson()->timeout(8)->post(self::API . '/oauth2/token', [
            'client_id' => config('services.discord.client_id'),
            'client_secret' => config('services.discord.client_secret'),
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $this->redirectUri(),
        ]);
        $accessToken = $token->json('access_token');
        if (!$token->successful() || !is_string($accessToken)) {
            throw new DisplayException('Discord did not accept the login. Please try again.');
        }

        $profile = $this->http->withToken($accessToken)->acceptJson()->timeout(8)->get(self::API . '/users/@me');

        // we have what we need: do not keep a live token around, even though it is never stored
        $this->http->asForm()->timeout(5)->post(self::API . '/oauth2/token/revoke', [
            'client_id' => config('services.discord.client_id'),
            'client_secret' => config('services.discord.client_secret'),
            'token' => $accessToken,
            'token_type_hint' => 'access_token',
        ]);

        $discordId = $profile->json('id');
        if (!$profile->successful() || !is_string($discordId) || !preg_match('/^\d{15,25}$/', $discordId)) {
            throw new DisplayException('Could not read your Discord profile. Please try again.');
        }

        $takenBy = DiscordAccount::query()->where('discord_id', $discordId)->where('user_id', '!=', $user->id)->exists();
        if ($takenBy) {
            throw new DisplayException('That Discord account is already linked to another panel account.');
        }

        return DiscordAccount::query()->updateOrCreate(['user_id' => $user->id], [
            'discord_id' => $discordId,
            'username' => mb_substr((string) ($profile->json('global_name') ?: $profile->json('username') ?: 'Discord user'), 0, 64),
            'avatar' => is_string($profile->json('avatar')) ? mb_substr($profile->json('avatar'), 0, 64) : null,
        ]);
    }

    private function stateKey(string $state): string
    {
        return 'discord-oauth-state:' . hash('sha256', $state);
    }
}
