<?php

namespace Pterodactyl\Http\Controllers\Api\Client;

use Illuminate\Http\JsonResponse;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Services\Servers\SelfServiceServerService;
use Pterodactyl\Http\Requests\Api\Client\Deploy\DeployServerRequest;

/**
 * Joytree: a user creating their own server with coins.
 */
class DeployController extends ClientApiController
{
    public function __construct(private SelfServiceServerService $service)
    {
        parent::__construct();
    }

    /**
     * What can be chosen, what it costs, and how many coins the user has.
     */
    public function index(\Pterodactyl\Http\Requests\Api\Client\ClientApiRequest $request): JsonResponse
    {
        return new JsonResponse($this->service->options($request->user()));
    }

    public function store(DeployServerRequest $request): JsonResponse
    {
        $user = $request->user();

        $server = $this->service->create($user, $request->only(['name', 'egg_id', 'location_id', 'plan_id', 'environment']));

        Activity::event('user:selfservice.create')
            ->subject($server)
            ->property(['plan_id' => (int) $request->input('plan_id'), 'egg_id' => $server->egg_id, 'node_id' => $server->node_id])
            ->log();

        return new JsonResponse([
            'identifier' => $server->uuid,
            'short_id' => $server->uuidShort,
            'name' => $server->name,
            'balance' => (int) $user->fresh()->coins,
        ], 201);
    }
}
