<?php

namespace Pterodactyl\Http\Requests\Api\Client\Servers\Store;

use Pterodactyl\Models\Permission;
use Pterodactyl\Contracts\Http\ClientPermissionsRequest;
use Pterodactyl\Http\Requests\Api\Client\ClientApiRequest;

class StoreInstallRequest extends ClientApiRequest implements ClientPermissionsRequest
{
    public function permission(): string
    {
        return Permission::ACTION_FILE_CREATE;
    }

    public function rules(): array
    {
        return [
            'source' => ['required', 'in:modrinth,spigot'],
            'type' => ['required', 'in:plugin,mod,datapack,modpack'],
            'id' => ['required', 'string', 'regex:/^[A-Za-z0-9_.\-]{1,64}$/'],
            'version_id' => ['required', 'string', 'regex:/^[A-Za-z0-9_.\-]{1,64}$/'],
        ];
    }
}
