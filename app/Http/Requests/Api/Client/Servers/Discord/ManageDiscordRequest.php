<?php

namespace Pterodactyl\Http\Requests\Api\Client\Servers\Discord;

use Pterodactyl\Models\Permission;
use Pterodactyl\Contracts\Http\ClientPermissionsRequest;
use Pterodactyl\Http\Requests\Api\Client\ClientApiRequest;

/**
 * Used for sending a test message and removing the integration. Anyone who may rename the server may manage it.
 */
class ManageDiscordRequest extends ClientApiRequest implements ClientPermissionsRequest
{
    public function permission(): string
    {
        return Permission::ACTION_SETTINGS_RENAME;
    }
}
