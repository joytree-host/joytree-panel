<?php

namespace Pterodactyl\Tests\Integration\Api\Client\Deploy;

use Mockery;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Nest;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\User;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Location;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Models\ServerPlan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\CoinTransaction;
use Pterodactyl\Services\Coins\CoinService;
use Pterodactyl\Repositories\Wings\DaemonServerRepository;
use Pterodactyl\Tests\Integration\Api\Client\ClientApiIntegrationTestCase;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;

class DeployControllerTest extends ClientApiIntegrationTestCase
{
    private User $user;
    private Location $location;
    private Node $node;
    private Egg $egg;
    private ServerPlan $plan;

    public function setUp(): void
    {
        parent::setUp();

        config()->set('joytree_coins.max_servers_per_user', 3);
        Cache::flush();

        $this->user = User::factory()->create();
        $this->location = Location::factory()->create();
        $this->node = Node::factory()->create(['location_id' => $this->location->id, 'public' => true]);
        Allocation::factory()->times(4)->create(['node_id' => $this->node->id]);

        $this->egg = Egg::factory()->create([
            'nest_id' => Nest::query()->value('id'),
            'author' => 'test@example.com',
            'config_stop' => '^C', 'config_startup' => '{}', 'config_logs' => '{}', 'config_files' => '{}',
            'docker_images' => ['Test' => 'ghcr.io/test/image:latest'],
            'startup' => 'run {{GREETING}}',
            'user_deployable' => true,
        ]);
        EggVariable::factory()->create([
            'egg_id' => $this->egg->id, 'name' => 'Greeting', 'env_variable' => 'GREETING', 'default_value' => 'hello',
            'user_viewable' => true, 'user_editable' => true, 'rules' => 'required|string|max:20',
        ]);
        EggVariable::factory()->create([
            'egg_id' => $this->egg->id, 'name' => 'Locked', 'env_variable' => 'LOCKED', 'default_value' => 'fixed',
            'user_viewable' => false, 'user_editable' => false, 'rules' => 'required|string',
        ]);

        $this->plan = ServerPlan::query()->create([
            'name' => 'T-plan', 'memory' => 512, 'swap' => 0, 'disk' => 1024, 'io' => 500, 'cpu' => 50,
            'database_limit' => 1, 'backup_limit' => 2, 'allocation_limit' => 0, 'price' => 10, 'enabled' => true, 'sort_order' => 99,
        ]);

        $this->giveCoins(25);
        $this->fakeDaemon();
    }

    public function tearDown(): void
    {
        // Servers first: they point at the egg that is deleted below.
        Server::query()->forceDelete();
        ServerPlan::query()->where('name', 'like', 'T-%')->delete();
        Egg::query()->where('author', 'test@example.com')->delete();
        Egg::query()->update(['user_deployable' => false]);

        parent::tearDown();
    }

    private function giveCoins(int $amount): void
    {
        $this->app->make(CoinService::class)->credit($this->user, $amount, CoinTransaction::TYPE_ADMIN, 'test funds');
    }

    private function fakeDaemon(?\Throwable $createFails = null): void
    {
        $mock = Mockery::mock(DaemonServerRepository::class);
        $mock->shouldReceive('setServer')->andReturnSelf();
        $createFails ? $mock->shouldReceive('create')->andThrow($createFails) : $mock->shouldReceive('create')->andReturnNull();
        $mock->shouldReceive('delete')->andReturnNull();
        $this->instance(DaemonServerRepository::class, $mock);
    }

    private function deploy(array $overrides = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->user)->postJson('/api/client/deploy', array_merge([
            'name' => 'My first server',
            'egg_id' => $this->egg->id,
            'location_id' => $this->location->id,
            'plan_id' => $this->plan->id,
            'environment' => ['GREETING' => 'hi there'],
        ], $overrides));
    }

    private function ledger()
    {
        return CoinTransaction::query()->where('user_id', $this->user->id)->orderBy('id');
    }

    public function testUserCreatesAServerWithCoins(): void
    {
        $response = $this->deploy()->assertStatus(201)->assertJsonPath('balance', 15)->assertJsonPath('name', 'My first server');

        $server = Server::query()->where('uuidShort', $response->json('short_id'))->firstOrFail();
        $this->assertSame($this->user->id, $server->owner_id);
        $this->assertSame($this->node->id, $server->node_id);
        $this->assertSame($this->egg->id, $server->egg_id);
        $this->assertSame('ghcr.io/test/image:latest', $server->image);
        $this->assertSame('run {{GREETING}}', $server->startup);
        $this->assertSame([512, 0, 1024, 500, 50], [$server->memory, $server->swap, $server->disk, $server->io, $server->cpu]);
        $this->assertSame([1, 2, 0], [$server->database_limit, $server->backup_limit, $server->allocation_limit]);
        $this->assertFalse((bool) $server->oom_disabled);
        $this->assertSame(1, Allocation::query()->where('server_id', $server->id)->count());

        $variables = DB::table('server_variables')->join('egg_variables', 'egg_variables.id', '=', 'server_variables.variable_id')
            ->where('server_variables.server_id', $server->id)->pluck('server_variables.variable_value', 'egg_variables.env_variable');
        $this->assertSame('hi there', $variables['GREETING']);
        $this->assertSame('fixed', $variables['LOCKED']);

        $this->assertSame(15, $this->user->fresh()->coins);
        $charge = $this->ledger()->where('type', CoinTransaction::TYPE_SERVER)->sole();
        $this->assertSame(-10, $charge->amount);
        $this->assertSame(15, $charge->balance_after);
        $this->assertStringContainsString('My first server', $charge->description);
    }

    public function testNotEnoughCoinsCreatesNothing(): void
    {
        $poor = User::factory()->create();
        $this->app->make(CoinService::class)->credit($poor, 5, CoinTransaction::TYPE_ADMIN);

        $this->deploy([], $poor)->assertStatus(402);

        $this->assertSame(5, $poor->fresh()->coins);
        $this->assertSame(0, Server::query()->where('owner_id', $poor->id)->count());
        $this->assertSame(1, CoinTransaction::query()->where('user_id', $poor->id)->count());
    }

    public function testCoinsAreRefundedWhenTheNodeCannotSetTheServerUp(): void
    {
        $this->fakeDaemon(new DaemonConnectionException(new \GuzzleHttp\Exception\TransferException('Connection failed')));

        $this->deploy()->assertStatus(400)->assertSee('refunded');

        $this->assertSame(25, $this->user->fresh()->coins);
        $this->assertSame(0, Server::query()->where('owner_id', $this->user->id)->count());
        $this->assertSame([25, -10, 10], $this->ledger()->pluck('amount')->all());
        $this->assertSame(CoinTransaction::TYPE_REFUND, $this->ledger()->get()->last()->type);
        // Nothing stays reserved: the port is free again.
        $this->assertSame(4, Allocation::query()->where('node_id', $this->node->id)->whereNull('server_id')->count());
    }

    public function testEggMustBeEnabledByAnAdmin(): void
    {
        $this->egg->forceFill(['user_deployable' => false])->save();

        $this->deploy()->assertStatus(400);

        $this->assertSame(25, $this->user->fresh()->coins);
        $this->assertSame(1, $this->ledger()->count());
    }

    public function testPlanMustBeOnSale(): void
    {
        $this->plan->update(['enabled' => false]);

        $this->deploy()->assertStatus(400);

        $this->assertSame(25, $this->user->fresh()->coins);
    }

    public function testNodesAdminsKeepPrivateAreNeverUsed(): void
    {
        $this->node->forceFill(['public' => false])->save();

        $this->deploy()->assertStatus(400);

        $this->assertSame(0, Server::query()->where('owner_id', $this->user->id)->count());
        $this->assertSame(25, $this->user->fresh()->coins);
    }

    public function testRoomIsCheckedBeforeAnythingIsCharged(): void
    {
        // The node has 1024 MB; this plan needs more than it can ever have.
        $this->plan->update(['memory' => 4096]);

        $this->deploy()->assertStatus(400)->assertSee('no room');

        // Not even a charge and a refund: the ledger only has the funding row.
        $this->assertSame(1, $this->ledger()->count());
        $this->assertSame(25, $this->user->fresh()->coins);
    }

    public function testServerCapIsEnforced(): void
    {
        config()->set('joytree_coins.max_servers_per_user', 1);

        $this->deploy()->assertStatus(201);
        $this->deploy(['name' => 'Second'])->assertStatus(400)->assertSee('already have 1 server');

        $this->assertSame(1, Server::query()->where('owner_id', $this->user->id)->count());
        $this->assertSame(15, $this->user->fresh()->coins);
    }

    public function testRequestCannotChooseLimitsImageStartupOrOwner(): void
    {
        $other = User::factory()->create();
        $response = $this->deploy([
            'memory' => 99999, 'cpu' => 0, 'disk' => 0, 'swap' => 5000, 'io' => 1000, 'database_limit' => 99, 'price' => 0,
            'image' => 'evil/image', 'startup' => 'rm -rf /', 'owner_id' => $other->id, 'node_id' => 999, 'allocation_id' => 1,
        ])->assertStatus(201);

        $server = Server::query()->where('uuidShort', $response->json('short_id'))->firstOrFail();
        $this->assertSame($this->user->id, $server->owner_id);
        $this->assertSame([512, 0, 1024, 50, 1], [$server->memory, $server->swap, $server->disk, $server->cpu, $server->database_limit]);
        $this->assertSame('ghcr.io/test/image:latest', $server->image);
        $this->assertSame('run {{GREETING}}', $server->startup);
        $this->assertSame(15, $this->user->fresh()->coins);
    }

    public function testOnlyVariablesTheEggAllowsAreApplied(): void
    {
        $response = $this->deploy(['environment' => ['GREETING' => 'allowed', 'LOCKED' => 'hacked', 'NOT_A_VARIABLE' => 'x']])->assertStatus(201);

        $server = Server::query()->where('uuidShort', $response->json('short_id'))->firstOrFail();
        $variables = DB::table('server_variables')->join('egg_variables', 'egg_variables.id', '=', 'server_variables.variable_id')
            ->where('server_variables.server_id', $server->id)->pluck('server_variables.variable_value', 'egg_variables.env_variable');
        $this->assertSame('allowed', $variables['GREETING']);
        $this->assertSame('fixed', $variables['LOCKED']);
        $this->assertArrayNotHasKey('NOT_A_VARIABLE', $variables->all());
    }

    public function testVariableRulesAreEnforcedBeforeAnythingIsCharged(): void
    {
        $this->deploy(['environment' => ['GREETING' => str_repeat('a', 50)]])->assertStatus(422);

        $this->assertSame(25, $this->user->fresh()->coins);
        $this->assertSame(1, $this->ledger()->count());
    }

    public function testFreePlanWritesNoLedgerRows(): void
    {
        $this->plan->update(['price' => 0]);

        $this->deploy()->assertStatus(201)->assertJsonPath('balance', 25);

        $this->assertSame(1, $this->ledger()->count());
    }

    public function testOnlyOneCreationAtATimePerPerson(): void
    {
        $lock = Cache::lock('joytree_deploy:' . $this->user->id, 120);
        $this->assertTrue($lock->get());

        $this->deploy()->assertStatus(400)->assertSee('already being created');

        $this->assertSame(25, $this->user->fresh()->coins);
        $lock->release();
        $this->deploy()->assertStatus(201);
    }

    public function testRequestShapeIsValidated(): void
    {
        $this->actingAs($this->user)->postJson('/api/client/deploy', [])->assertStatus(422);
        $this->deploy(['plan_id' => 'abc'])->assertStatus(422);
        $this->deploy(['name' => ''])->assertStatus(422);
        $this->deploy(['plan_id' => 999999])->assertStatus(400);
    }

    public function testOptionsShowOnlyWhatUsersMayPick(): void
    {
        $hidden = ServerPlan::query()->create(array_merge($this->plan->only(['memory', 'disk', 'cpu', 'io', 'swap', 'database_limit', 'backup_limit', 'allocation_limit']), [
            'name' => 'T-hidden', 'price' => 1, 'enabled' => false, 'sort_order' => 98,
        ]));
        $otherEgg = Egg::factory()->create(['nest_id' => Nest::query()->value('id'), 'author' => 'test@example.com', 'config_stop' => '^C', 'config_startup' => '{}', 'config_logs' => '{}', 'config_files' => '{}', 'docker_images' => ['Test' => 'ghcr.io/test/other:latest'], 'user_deployable' => false]);
        $privateLocation = Location::factory()->create();
        Node::factory()->create(['location_id' => $privateLocation->id, 'public' => false]);

        $json = $this->actingAs($this->user)->getJson('/api/client/deploy')->assertOk()->json();

        $this->assertSame(25, $json['balance']);
        $this->assertSame(3, $json['max_servers']);
        $this->assertSame(0, $json['owned_servers']);

        $planIds = collect($json['plans'])->pluck('id');
        $this->assertTrue($planIds->contains($this->plan->id));
        $this->assertFalse($planIds->contains($hidden->id));

        $eggIds = collect($json['eggs'])->pluck('id');
        $this->assertTrue($eggIds->contains($this->egg->id));
        $this->assertFalse($eggIds->contains($otherEgg->id));

        // Variables an egg does not let users change are never revealed.
        $egg = collect($json['eggs'])->firstWhere('id', $this->egg->id);
        $this->assertSame(['GREETING'], collect($egg['variables'])->pluck('env_variable')->all());

        $locationIds = collect($json['locations'])->pluck('id');
        $this->assertTrue($locationIds->contains($this->location->id));
        $this->assertFalse($locationIds->contains($privateLocation->id));
        $mine = collect($json['locations'])->firstWhere('id', $this->location->id);
        $this->assertContains($this->plan->id, $mine['available_plans']);
    }

    public function testGuestsCannotUseIt(): void
    {
        $this->getJson('/api/client/deploy')->assertStatus(401);
        $this->postJson('/api/client/deploy', [])->assertStatus(401);
    }
}
