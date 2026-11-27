<?php

namespace Pterodactyl\Http\Requests\Api\Client\Servers\Store;

use Pterodactyl\Models\Permission;
use Pterodactyl\Contracts\Http\ClientPermissionsRequest;
use Pterodactyl\Http\Requests\Api\Client\ClientApiRequest;

class StoreBrowseRequest extends ClientApiRequest implements ClientPermissionsRequest
{
    /** Browsing is read-only, so anyone who can read the server's files may do it. */
    public function permission(): string
    {
        return Permission::ACTION_FILE_READ;
    }

    public function rules(): array
    {
        return [
            'source' => ['sometimes', 'in:modrinth,spigot'],
            'type' => ['sometimes', 'in:plugin,mod,datapack,modpack'],
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'id' => ['sometimes', 'string', 'regex:/^[A-Za-z0-9_.\-]{1,64}$/'],
            'version' => ['sometimes', 'nullable', 'regex:/^\d{1,2}\.\d{1,2}(\.\d{1,2})?$/'],
            'loader' => ['sometimes', 'nullable', 'in:paper,spigot,bukkit,purpur,folia,velocity,bungeecord,waterfall,fabric,quilt,forge,neoforge'],
            'sort' => ['sometimes', 'in:relevance,downloads,follows,newest,updated'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:500'],
        ];
    }
}
