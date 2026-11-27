<?php

namespace Pterodactyl\Http\Requests\Api\Client\Servers\Appearance;

use Pterodactyl\Models\Permission;
use Pterodactyl\Contracts\Http\ClientPermissionsRequest;
use Pterodactyl\Http\Requests\Api\Client\ClientApiRequest;

class UploadBannerRequest extends ClientApiRequest implements ClientPermissionsRequest
{
    public function permission(): string
    {
        return Permission::ACTION_SETTINGS_RENAME;
    }

    public function rules(): array
    {
        return [
            // jpeg / png / webp only (no SVG, so an uploaded file can never carry script), 1 MB, sane pixel size
            'banner' => ['required', 'file', 'mimes:jpeg,png,webp', 'max:1024', 'dimensions:max_width=4096,max_height=4096'],
        ];
    }
}
