<?php

namespace Pterodactyl\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Joytree: one thing installed from the plugin & modpack store.
 *
 * @property int $id
 * @property int $server_id
 * @property string $source
 * @property string $type
 * @property string $project_id
 * @property string|null $version_id
 * @property string $title
 * @property string|null $version_name
 * @property string|null $icon_url
 * @property string|null $project_url
 * @property string|null $directory
 * @property string|null $filename
 * @property array|null $files
 * @property string $status
 * @property int $progress
 * @property string|null $message
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property Server $server
 */
class ServerStoreInstall extends Model
{
    public const RESOURCE_NAME = 'server_store_install';

    public const STATUS_PENDING = 'pending';
    public const STATUS_RUNNING = 'running';
    public const STATUS_DONE = 'done';
    public const STATUS_FAILED = 'failed';

    protected bool $immutableDates = true;

    protected $table = 'server_store_installs';

    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected $casts = [
        'server_id' => 'integer',
        'progress' => 'integer',
        'files' => 'array',
    ];

    public static array $validationRules = [
        'server_id' => 'required|int',
        'source' => 'required|string|in:modrinth,spigot',
        'type' => 'required|string|in:plugin,mod,datapack,modpack',
        'project_id' => 'required|string|max:64',
    ];

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function isBusy(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_RUNNING], true);
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'source' => $this->source,
            'type' => $this->type,
            'project_id' => $this->project_id,
            'version_id' => $this->version_id,
            'title' => $this->title,
            'version_name' => $this->version_name,
            'icon_url' => $this->icon_url,
            'project_url' => $this->project_url,
            'directory' => $this->directory,
            'filename' => $this->filename,
            'file_count' => is_array($this->files) ? count($this->files) : ($this->filename ? 1 : 0),
            'status' => $this->status,
            'progress' => $this->progress,
            'message' => $this->message,
            'installed_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
