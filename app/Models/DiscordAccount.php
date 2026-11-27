<?php

namespace Pterodactyl\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Joytree: the Discord account a panel user has linked.
 *
 * @property int $id
 * @property int $user_id
 * @property string $discord_id
 * @property string $username
 * @property string|null $avatar
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property User $user
 */
class DiscordAccount extends Model
{
    public const RESOURCE_NAME = 'discord_account';

    protected bool $immutableDates = true;

    protected $table = 'discord_accounts';

    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected $casts = [
        'user_id' => 'integer',
    ];

    public static array $validationRules = [
        'user_id' => 'required|int',
        'discord_id' => 'required|string|regex:/^\d{15,25}$/',
        'username' => 'required|string|max:64',
        'avatar' => 'nullable|string|max:64',
    ];

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\Pterodactyl\Models\User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function avatarUrl(): ?string
    {
        if (!$this->avatar) {
            return null;
        }

        return sprintf('https://cdn.discordapp.com/avatars/%s/%s.png?size=128', $this->discord_id, $this->avatar);
    }

    /**
     * @return array{linked: true, discord_id: string, username: string, avatar: string|null, linked_at: string|null}
     */
    public function toApi(): array
    {
        return [
            'linked' => true,
            'discord_id' => $this->discord_id,
            'username' => $this->username,
            'avatar' => $this->avatarUrl(),
            'linked_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
