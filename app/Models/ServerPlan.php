<?php

namespace Pterodactyl\Models;

/**
 * Joytree: a size users can pick when they create their own server.
 *
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property int $memory
 * @property int $swap
 * @property int $disk
 * @property int $io
 * @property int $cpu
 * @property int $database_limit
 * @property int $backup_limit
 * @property int $allocation_limit
 * @property int $price
 * @property bool $enabled
 * @property int $sort_order
 */
class ServerPlan extends Model
{
    public const RESOURCE_NAME = 'server_plan';

    protected $table = 'server_plans';

    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected $casts = [
        'memory' => 'integer',
        'swap' => 'integer',
        'disk' => 'integer',
        'io' => 'integer',
        'cpu' => 'integer',
        'database_limit' => 'integer',
        'backup_limit' => 'integer',
        'allocation_limit' => 'integer',
        'price' => 'integer',
        'enabled' => 'boolean',
        'sort_order' => 'integer',
    ];

    /**
     * Never allow zero here: in Pterodactyl 0 means "unlimited", and a user must never get that.
     */
    public static array $validationRules = [
        'name' => 'required|string|min:1|max:40',
        'description' => 'nullable|string|max:191',
        'memory' => 'required|integer|min:128|max:65536',
        'swap' => 'required|integer|min:0|max:65536',
        'disk' => 'required|integer|min:256|max:1048576',
        'io' => 'required|integer|min:10|max:1000',
        'cpu' => 'required|integer|min:10|max:800',
        'database_limit' => 'required|integer|min:0|max:20',
        'backup_limit' => 'required|integer|min:0|max:20',
        'allocation_limit' => 'required|integer|min:0|max:10',
        'price' => 'required|integer|min:0|max:1000000',
        'enabled' => 'required|boolean',
        'sort_order' => 'required|integer|min:0|max:65535',
    ];

    public function scopeAvailable($query)
    {
        return $query->where('enabled', true)->orderBy('sort_order')->orderBy('id');
    }
}
