<?php

namespace Pterodactyl\Services\Servers;

use Pterodactyl\Models\Egg;
use Pterodactyl\Models\User;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Location;
use Pterodactyl\Models\ServerPlan;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Services\Coins\ServerCharge;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\Objects\DeploymentObject;
use Pterodactyl\Services\Deployment\FindViableNodesService;
use Pterodactyl\Exceptions\Service\Coins\InsufficientCoinsException;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Exceptions\Service\Deployment\NoViableNodeException;
use Pterodactyl\Exceptions\Service\Deployment\NoViableAllocationException;

/**
 * Joytree: lets a normal user create their own server by choosing an egg, a location and a plan.
 *
 * The user only ever chooses WHICH of the things an admin enabled. Everything that matters is decided here: the
 * limits come from the plan, the image and startup command from the egg, the node and port are picked by the panel,
 * and only startup variables the egg marks as user-editable can be changed by the user.
 */
class SelfServiceServerService
{
    public function __construct(
        private ServerCreationService $creation,
        private ServerCharge $charge,
        private VariableValidatorService $validator,
    ) {
    }

    public static function ownedCount(User $user): int
    {
        return Server::query()->where('owner_id', $user->id)->count();
    }

    public static function maxServers(): int
    {
        return max(0, (int) config('joytree_coins.max_servers_per_user'));
    }

    /**
     * Everything the "Create server" page needs: what can be picked, what it costs, and where there is room.
     *
     * @return array<string, mixed>
     */
    public function options(User $user): array
    {
        $plans = ServerPlan::query()->available()->get();

        $locations = Location::query()
            ->whereHas('nodes', fn ($query) => $query->where('public', true))
            ->orderBy('short')
            ->get()
            ->map(fn (Location $location) => [
                'id' => $location->id,
                'short' => $location->short,
                'long' => $location->long,
                // The plans that still fit on a node here right now.
                'available_plans' => $plans->filter(fn (ServerPlan $plan) => $this->hasRoom($location, $plan))->pluck('id')->values(),
            ])->values();

        $eggs = Egg::query()->with(['nest', 'variables'])->where('user_deployable', true)->orderBy('name')->get()
            ->map(fn (Egg $egg) => [
                'id' => $egg->id,
                'name' => $egg->name,
                'description' => $egg->description,
                'nest' => $egg->nest->name ?? '',
                // Only what the user is allowed to change is ever shown.
                'variables' => $egg->variables->filter(fn ($v) => $v->user_editable && $v->user_viewable)->map(fn ($v) => [
                    'env_variable' => $v->env_variable,
                    'name' => $v->name,
                    'description' => $v->description,
                    'default_value' => (string) ($v->default_value ?? ''),
                    'rules' => $v->rules,
                ])->values(),
            ])->values();

        return [
            'balance' => (int) $user->coins,
            'owned_servers' => self::ownedCount($user),
            'max_servers' => self::maxServers(),
            'plans' => $plans->map(fn (ServerPlan $plan) => [
                'id' => $plan->id,
                'name' => $plan->name,
                'description' => $plan->description,
                'memory' => $plan->memory,
                'cpu' => $plan->cpu,
                'disk' => $plan->disk,
                'databases' => $plan->database_limit,
                'backups' => $plan->backup_limit,
                'price' => $plan->price,
            ])->values(),
            'eggs' => $eggs,
            'locations' => $locations,
        ];
    }

    /**
     * @param array{name: string, egg_id: int, location_id: int, plan_id: int, environment?: array<string, mixed>} $input
     *
     * @throws \Pterodactyl\Exceptions\DisplayException with a message that is safe to show
     * @throws \Pterodactyl\Exceptions\Service\Coins\InsufficientCoinsException
     * @throws \Illuminate\Validation\ValidationException
     */
    public function create(User $user, array $input): Server
    {
        // One creation at a time per person, so a double click or parallel requests cannot beat the server cap or
        // spend the same coins twice.
        $lock = Cache::lock('joytree_deploy:' . $user->id, 120);
        if (!$lock->get()) {
            throw new DisplayException('Your server is already being created. Give it a minute.');
        }

        try {
            return $this->createLocked($user, $input);
        } finally {
            $lock->release();
        }
    }

    private function createLocked(User $user, array $input): Server
    {
        $plan = ServerPlan::query()->available()->find($input['plan_id']);
        if (!$plan) {
            throw new DisplayException('That plan is not available.');
        }

        /** @var Egg|null $egg */
        $egg = Egg::query()->with('variables')->where('user_deployable', true)->find($input['egg_id']);
        if (!$egg) {
            throw new DisplayException('That software is not available.');
        }

        $location = Location::query()->whereHas('nodes', fn ($query) => $query->where('public', true))->find($input['location_id']);
        if (!$location) {
            throw new DisplayException('That location is not available.');
        }

        $max = self::maxServers();
        if (self::ownedCount($user) >= $max) {
            throw new DisplayException('You already have ' . $max . ' server' . ($max === 1 ? '' : 's') . '. Delete one to create another.');
        }

        // Check the cheap, certain things before anything is charged.
        $user->refresh();
        if ($user->coins < $plan->price) {
            throw new InsufficientCoinsException((int) $user->coins, $plan->price);
        }
        if (!$this->hasRoom($location, $plan)) {
            throw new DisplayException('There is no room for that size in that location right now. Try another location or a smaller size.');
        }

        $environment = $this->buildEnvironment($egg, (array) ($input['environment'] ?? []));
        $images = array_values($egg->docker_images ?? []);
        $name = trim($input['name']);

        $data = [
            'name' => $name,
            'description' => '',
            'owner_id' => $user->id,
            'egg_id' => $egg->id,
            'image' => $images[0] ?? $egg->docker_image,
            'startup' => $egg->startup,
            'environment' => $environment,
            // Limits always come from the plan, never from the request.
            'memory' => $plan->memory,
            'swap' => $plan->swap,
            'disk' => $plan->disk,
            'io' => $plan->io,
            'cpu' => $plan->cpu,
            'threads' => null,
            'skip_scripts' => false,
            // With the OOM killer on, a runaway server is stopped inside its own limit instead of hanging the node.
            'oom_disabled' => false,
            'database_limit' => $plan->database_limit,
            'allocation_limit' => $plan->allocation_limit,
            'backup_limit' => $plan->backup_limit,
            'start_on_completion' => true,
        ];

        $deployment = (new DeploymentObject())->setLocations([$location->id])->setDedicated(false)->setPorts([]);

        try {
            return $this->charge->run(
                $user,
                $plan->price,
                'Server: ' . $name . ' (' . $plan->name . ')',
                fn () => $this->creation->handle($data, $deployment)
            );
        } catch (NoViableNodeException|NoViableAllocationException) {
            throw new DisplayException('There is no room for that size in that location right now.' . $this->refundNote($plan));
        } catch (DaemonConnectionException $exception) {
            report($exception);

            throw new DisplayException('The server could not be set up on the node. Please try again in a moment.' . $this->refundNote($plan));
        }
    }

    /**
     * Start from the egg's defaults and apply only the values the user is allowed to set.
     *
     * @return array<string, string>
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    private function buildEnvironment(Egg $egg, array $supplied): array
    {
        $environment = [];
        $editable = [];
        foreach ($egg->variables as $variable) {
            $environment[$variable->env_variable] = (string) ($variable->default_value ?? '');
            if ($variable->user_editable && $variable->user_viewable) {
                $editable[$variable->env_variable] = true;
            }
        }

        foreach ($supplied as $key => $value) {
            // Anything the egg does not let a user change is ignored, not applied.
            if (isset($editable[$key]) && is_scalar($value)) {
                $environment[$key] = (string) $value;
            }
        }

        // Check what the user may change against each variable's own rules (this throws a 422 with the reason).
        $this->validator->setUserLevel(User::USER_LEVEL_USER)->handle($egg->id, $environment);

        return $environment;
    }

    private function hasRoom(Location $location, ServerPlan $plan): bool
    {
        try {
            app(FindViableNodesService::class)->setLocations([$location->id])->setDisk($plan->disk)->setMemory($plan->memory)->handle();

            return true;
        } catch (NoViableNodeException) {
            return false;
        }
    }

    private function refundNote(ServerPlan $plan): string
    {
        return $plan->price > 0 ? ' Your coins were refunded.' : '';
    }
}
