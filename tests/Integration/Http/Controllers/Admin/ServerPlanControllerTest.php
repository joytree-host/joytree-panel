<?php

namespace Pterodactyl\Tests\Integration\Http\Controllers\Admin;

use Pterodactyl\Models\Egg;
use Pterodactyl\Models\User;
use Pterodactyl\Models\ServerPlan;
use Pterodactyl\Tests\Integration\Http\HttpTestCase;
use Pterodactyl\Tests\Traits\Integration\CleansUpCoinData;

class ServerPlanControllerTest extends HttpTestCase
{
    use CleansUpCoinData;

    private array $createdPlanIds = [];

    public function setUp(): void
    {
        parent::setUp();

        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
    }

    public function tearDown(): void
    {
        ServerPlan::query()->whereIn('id', $this->createdPlanIds)->delete();
        Egg::query()->update(['user_deployable' => false]);

        parent::tearDown();
    }

    private function validPlan(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Test plan', 'description' => 'For tests', 'memory' => 512, 'swap' => 0, 'disk' => 1024,
            'io' => 500, 'cpu' => 50, 'database_limit' => 0, 'backup_limit' => 1, 'allocation_limit' => 0,
            'price' => 10, 'enabled' => 1, 'sort_order' => 9,
        ], $overrides);
    }

    private function makePlan(array $overrides = []): ServerPlan
    {
        $plan = ServerPlan::query()->create($this->validPlan($overrides));
        $this->createdPlanIds[] = $plan->id;

        return $plan;
    }

    public function testDefaultPlansExist(): void
    {
        $this->assertTrue(ServerPlan::query()->where('name', 'Starter')->where('memory', 512)->where('price', 10)->exists());
        $this->assertTrue(ServerPlan::query()->where('name', 'Standard')->where('price', 25)->exists());
        $this->assertTrue(ServerPlan::query()->where('name', 'Plus')->where('price', 50)->exists());
    }

    public function testAdminCanCreateAPlan(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('admin.plans.new'), $this->validPlan(['name' => 'Test created']))
            ->assertRedirect(route('admin.plans'));

        $plan = ServerPlan::query()->where('name', 'Test created')->firstOrFail();
        $this->createdPlanIds[] = $plan->id;
        $this->assertSame(512, $plan->memory);
        $this->assertSame(10, $plan->price);
        $this->assertTrue($plan->enabled);
    }

    public function testUntickedPlanIsStoredAsHidden(): void
    {
        $admin = User::factory()->admin()->create();
        $data = $this->validPlan(['name' => 'Test hidden']);
        unset($data['enabled']);

        $this->actingAs($admin)->post(route('admin.plans.new'), $data)->assertRedirect(route('admin.plans'));

        $plan = ServerPlan::query()->where('name', 'Test hidden')->firstOrFail();
        $this->createdPlanIds[] = $plan->id;
        $this->assertFalse($plan->enabled);
    }

    /**
     * Zero means "unlimited" in Pterodactyl, so a plan must never be able to carry it.
     */
    public function testPlansCannotBeUnlimitedOrTiny(): void
    {
        $admin = User::factory()->admin()->create();

        foreach ([['memory' => 0], ['disk' => 0], ['cpu' => 0], ['memory' => 64], ['price' => -1], ['price' => 'free'], ['name' => '']] as $bad) {
            $this->actingAs($admin)->post(route('admin.plans.new'), $this->validPlan(array_merge(['name' => 'Test bad'], $bad)))
                ->assertStatus(422);
        }

        $this->assertSame(0, ServerPlan::query()->where('name', 'Test bad')->count());
    }

    public function testAdminCanEditAndDeleteAPlan(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = $this->makePlan(['name' => 'Test edit']);

        $this->actingAs($admin)->patch(route('admin.plans.edit', $plan->id), $this->validPlan(['name' => 'Test edited', 'price' => 99]))
            ->assertRedirect(route('admin.plans'));
        $this->assertSame(99, $plan->fresh()->price);
        $this->assertSame('Test edited', $plan->fresh()->name);

        $this->actingAs($admin)->delete(route('admin.plans.delete', $plan->id))->assertRedirect(route('admin.plans'));
        $this->assertNull(ServerPlan::query()->find($plan->id));
    }

    public function testAdminChoosesWhichEggsUsersCanPick(): void
    {
        $admin = User::factory()->admin()->create();
        $eggs = Egg::query()->limit(2)->get();
        $this->assertCount(2, $eggs);

        $this->actingAs($admin)->post(route('admin.plans.eggs'), ['eggs' => [$eggs[0]->id]])->assertRedirect(route('admin.plans'));
        $this->assertTrue($eggs[0]->fresh()->user_deployable);
        $this->assertFalse($eggs[1]->fresh()->user_deployable);
        $this->assertSame(1, Egg::query()->where('user_deployable', true)->count());

        // Unticking everything switches them all off again.
        $this->actingAs($admin)->post(route('admin.plans.eggs'), [])->assertRedirect(route('admin.plans'));
        $this->assertSame(0, Egg::query()->where('user_deployable', true)->count());
    }

    public function testUnknownEggIdsAreRefused(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('admin.plans.eggs'), ['eggs' => [999999]])->assertStatus(422);
    }

    public function testEggsAreNotDeployableByDefault(): void
    {
        $this->assertSame(0, Egg::query()->where('user_deployable', true)->count());
    }

    public function testRegularUsersCannotManagePlans(): void
    {
        $user = User::factory()->create();
        $plan = $this->makePlan(['name' => 'Test guarded']);

        $this->actingAs($user)->get(route('admin.plans'))->assertStatus(403);
        $this->actingAs($user)->post(route('admin.plans.new'), $this->validPlan(['name' => 'Test sneaky', 'price' => 0]))->assertStatus(403);
        $this->actingAs($user)->patch(route('admin.plans.edit', $plan->id), $this->validPlan(['price' => 0]))->assertStatus(403);
        $this->actingAs($user)->delete(route('admin.plans.delete', $plan->id))->assertStatus(403);
        $this->actingAs($user)->post(route('admin.plans.eggs'), ['eggs' => [Egg::query()->value('id')]])->assertStatus(403);

        $this->assertSame(10, $plan->fresh()->price);
        $this->assertSame(0, ServerPlan::query()->where('name', 'Test sneaky')->count());
        $this->assertSame(0, Egg::query()->where('user_deployable', true)->count());
    }

    public function testAdminPagesRender(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = $this->makePlan(['name' => 'Test render']);

        $this->actingAs($admin)->get(route('admin.plans'))->assertOk()->assertSee('Test render')->assertSee('Starter');
        $this->actingAs($admin)->get(route('admin.plans.new'))->assertOk();
        $this->actingAs($admin)->get(route('admin.plans.edit', $plan->id))->assertOk()->assertSee('Test render');
    }
}
