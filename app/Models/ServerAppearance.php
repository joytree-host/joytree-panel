<?php

namespace Pterodactyl\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Joytree: how a single server looks in the panel.
 *
 * @property int $id
 * @property int $server_id
 * @property string|null $icon
 * @property string|null $accent
 * @property string|null $banner
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property Server $server
 */
class ServerAppearance extends Model
{
    public const RESOURCE_NAME = 'server_appearance';

    /** Folder (on the "local" disk) that holds uploaded banner images. */
    public const BANNER_DIRECTORY = 'server-banners';

    protected bool $immutableDates = true;

    protected $table = 'server_appearances';

    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected $casts = [
        'server_id' => 'integer',
    ];

    public static array $validationRules = [
        'server_id' => 'required|int',
        'icon' => 'nullable|string|max:32',
        'accent' => 'nullable|regex:/^#[0-9a-fA-F]{6}$/',
        'banner' => 'nullable|string|max:80',
    ];

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\Pterodactyl\Models\Server, $this>
     */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    /**
     * The API representation used in the server resource. The banner is returned as a URL that is served by the
     * panel itself (so it needs the same login as the rest of the API); the version query string busts the cache
     * when a new image is uploaded.
     *
     * @return array{icon: string|null, accent: string|null, banner: string|null}
     */
    public static function toApi(?self $appearance, string $serverUuid): array
    {
        return [
            'icon' => $appearance?->icon,
            'accent' => $appearance?->accent,
            'banner' => $appearance?->banner
                ? "/api/client/servers/{$serverUuid}/appearance/banner?v=" . $appearance->updated_at?->timestamp
                : null,
        ];
    }
}
