<?php

namespace Pterodactyl\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * JOYTREE: Discord webhook, live status embed and crash alert settings of one server.
 *
 * @property int $id
 * @property int $server_id
 * @property string|null $webhook_url
 * @property bool $status_enabled
 * @property bool $alerts_enabled
 * @property bool $show_address
 * @property bool $mention_owner
 * @property string|null $mention_role_id
 * @property string|null $status_message_id
 * @property string|null $last_state
 * @property int|null $last_uptime
 * @property \Carbon\CarbonImmutable|null $last_alert_at
 * @property \Carbon\CarbonImmutable|null $synced_at
 * @property bool $incident_open
 * @property int $failure_count
 * @property string|null $last_error
 * @property Server $server
 */
class ServerDiscordSetting extends Model
{
    public const RESOURCE_NAME = 'server_discord_setting';

    protected bool $immutableDates = true;

    protected $table = 'server_discord_settings';

    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected $hidden = ['webhook_url'];

    protected $casts = [
        'server_id' => 'integer',
        // a webhook URL is a secret, keep it encrypted at rest
        'webhook_url' => 'encrypted',
        'status_enabled' => 'boolean',
        'alerts_enabled' => 'boolean',
        'show_address' => 'boolean',
        'mention_owner' => 'boolean',
        'incident_open' => 'boolean',
        'last_uptime' => 'integer',
        'failure_count' => 'integer',
        'last_alert_at' => 'datetime',
        'synced_at' => 'datetime',
    ];

    public static array $validationRules = [
        'server_id' => 'required|int',
        'webhook_url' => 'nullable|string',
        'status_enabled' => 'boolean',
        'alerts_enabled' => 'boolean',
        'show_address' => 'boolean',
        'mention_owner' => 'boolean',
        'mention_role_id' => 'nullable|string|regex:/^\d{15,25}$/',
    ];

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\Pterodactyl\Models\Server, $this>
     */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function isActive(): bool
    {
        return !empty($this->webhook_url) && ($this->status_enabled || $this->alerts_enabled);
    }

    /**
     * Hides all but the last four characters of the webhook token so the secret is never sent back to the browser.
     */
    public function maskedWebhook(): ?string
    {
        if (empty($this->webhook_url)) {
            return null;
        }

        return preg_replace('#/([A-Za-z0-9_\-]+)$#', '/••••••••' . substr($this->webhook_url, -4), $this->webhook_url);
    }

    /**
     * @return array<string, mixed>
     */
    public static function toApi(?self $settings): array
    {
        return [
            'webhook' => $settings?->maskedWebhook(),
            'status_enabled' => (bool) $settings?->status_enabled,
            'alerts_enabled' => (bool) $settings?->alerts_enabled,
            'show_address' => (bool) $settings?->show_address,
            'mention_owner' => (bool) $settings?->mention_owner,
            'mention_role_id' => $settings?->mention_role_id,
            'last_state' => $settings?->last_state,
            'synced_at' => $settings?->synced_at?->toIso8601String(),
            'last_error' => $settings?->last_error,
        ];
    }
}
