<?php

namespace Pterodactyl\Http\Requests\Api\Client\Servers\Appearance;

use Pterodactyl\Models\Permission;
use Pterodactyl\Contracts\Http\ClientPermissionsRequest;
use Pterodactyl\Http\Requests\Api\Client\ClientApiRequest;

class UpdateAppearanceRequest extends ClientApiRequest implements ClientPermissionsRequest
{
    /**
     * Anyone who may rename the server may also change how it looks.
     */
    public function permission(): string
    {
        return Permission::ACTION_SETTINGS_RENAME;
    }

    public function rules(): array
    {
        return [
            // a short piece of text shown as the server icon (an emoji, usually); no control characters or markup
            'icon' => ['present', 'nullable', 'string', 'max:32', 'regex:/^[^\x00-\x1F\x7F<>&"\']*$/u'],
            'accent' => ['present', 'nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ];
    }
}
