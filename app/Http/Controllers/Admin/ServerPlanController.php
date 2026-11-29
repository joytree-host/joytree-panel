<?php

namespace Pterodactyl\Http\Controllers\Admin;

use Illuminate\View\View;
use Illuminate\Http\Request;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Nest;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Location;
use Pterodactyl\Models\ServerPlan;
use Pterodactyl\Facades\Activity;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\RedirectResponse;
use Prologue\Alerts\AlertsMessageBag;
use Pterodactyl\Http\Controllers\Controller;

/**
 * Joytree: the admin side of self-service servers. Here an admin decides which sizes users can buy, and which eggs
 * they can pick. (Which nodes they can land on is the existing "Allow Automatic Allocation" setting of each node.)
 */
class ServerPlanController extends Controller
{
    public function __construct(private AlertsMessageBag $alert)
    {
    }

    public function index(): View
    {
        return view('admin.plans.index', [
            'plans' => ServerPlan::query()->orderBy('sort_order')->orderBy('id')->get(),
            'nests' => Nest::query()->with('eggs')->orderBy('name')->get(),
            'locations' => Location::query()->with(['nodes' => fn ($q) => $q->orderBy('name')])->orderBy('short')->get(),
            'maxServers' => (int) config('joytree_coins.max_servers_per_user'),
        ]);
    }

    public function create(): View
    {
        return view('admin.plans.form', [
            'plan' => new ServerPlan([
                'memory' => 512, 'swap' => 0, 'disk' => 1024, 'io' => 500, 'cpu' => 50,
                'database_limit' => 0, 'backup_limit' => 0, 'allocation_limit' => 0,
                'price' => 10, 'enabled' => true, 'sort_order' => 0,
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $plan = ServerPlan::query()->create($this->validated($request));

        Activity::event('admin:plan.create')->property(['plan' => $plan->name, 'price' => $plan->price])->log();
        $this->alert->success('Plan "' . $plan->name . '" was created.')->flash();

        return redirect()->route('admin.plans');
    }

    public function edit(ServerPlan $plan): View
    {
        return view('admin.plans.form', ['plan' => $plan]);
    }

    public function update(Request $request, ServerPlan $plan): RedirectResponse
    {
        $plan->update($this->validated($request));

        Activity::event('admin:plan.update')->property(['plan' => $plan->name, 'price' => $plan->price])->log();
        $this->alert->success('Plan "' . $plan->name . '" was saved. Servers that already exist are not changed.')->flash();

        return redirect()->route('admin.plans');
    }

    public function destroy(ServerPlan $plan): RedirectResponse
    {
        // Servers keep their own limits, so deleting a plan never touches a server that was bought with it.
        $plan->delete();

        Activity::event('admin:plan.delete')->property(['plan' => $plan->name])->log();
        $this->alert->success('Plan "' . $plan->name . '" was deleted.')->flash();

        return redirect()->route('admin.plans');
    }

    /**
     * Save which eggs users are allowed to pick.
     */
    public function eggs(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'eggs' => 'sometimes|array',
            'eggs.*' => 'integer|exists:eggs,id',
        ]);
        $ids = array_map('intval', $data['eggs'] ?? []);

        DB::transaction(function () use ($ids) {
            Egg::query()->update(['user_deployable' => false]);
            if ($ids) {
                Egg::query()->whereIn('id', $ids)->update(['user_deployable' => true]);
            }
        });

        Activity::event('admin:plan.eggs')->property(['eggs' => $ids])->log();
        $this->alert->success(count($ids) . ' egg(s) can now be picked by users.')->flash();

        return redirect()->route('admin.plans');
    }

    private function validated(Request $request): array
    {
        $rules = ServerPlan::$validationRules;
        // Checkboxes send nothing when they are off.
        $request->merge(['enabled' => $request->boolean('enabled')]);

        return $request->validate($rules);
    }
}
