<?php

namespace Pterodactyl\Http\Requests\Api\Client\Deploy;

use Pterodactyl\Http\Requests\Api\Client\ClientApiRequest;

class DeployServerRequest extends ClientApiRequest
{
    /**
     * Only the shape is checked here. Whether the plan, egg and location can really be used is decided by
     * SelfServiceServerService, which also ignores anything else a client might send (limits, image, startup...).
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:1', 'max:100'],
            'egg_id' => ['required', 'integer', 'min:1'],
            'location_id' => ['required', 'integer', 'min:1'],
            'plan_id' => ['required', 'integer', 'min:1'],
            'environment' => ['sometimes', 'array', 'max:50'],
            'environment.*' => ['nullable'],
        ];
    }
}
