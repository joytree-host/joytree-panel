<?php

namespace Pterodactyl\Http\Requests\Api\Client\Bots;

use Pterodactyl\Http\Requests\Api\Client\ClientApiRequest;

class DeployBotRequest extends ClientApiRequest
{
    /** Only shape is checked here; the real validation is DeployInput::validate(). */
    public function rules(): array
    {
        return [
            'repo' => ['required', 'string', 'max:160'],
            'name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'branch' => ['sometimes', 'nullable', 'string', 'max:100'],
            'main' => ['sometimes', 'nullable', 'string', 'max:100'],
            'env' => ['sometimes', 'array', 'max:20'],
            'env.*' => ['nullable', 'string', 'max:500'],
        ];
    }
}
