<?php

namespace Pterodactyl\Tests\Integration\Http\Controllers\Admin;

use Pterodactyl\Models\User;
use Pterodactyl\Tests\Traits\Integration\CleansUpCoinData;
use Pterodactyl\Models\CoinTransaction;
use Pterodactyl\Services\Coins\CoinService;
use Pterodactyl\Tests\Integration\Http\HttpTestCase;

class CoinControllerTest extends HttpTestCase
{
    use CleansUpCoinData;

    public function setUp(): void
    {
        parent::setUp();

        // Only the web entry point defines this, and the admin layout prints it in the footer.
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
    }

    private function adjust(User $admin, array $data)
    {
        return $this->actingAs($admin)->post(route('admin.coins.adjust'), $data);
    }

    public function testAdminCanAddCoinsAndItIsWrittenToTheLedgerWithTheirName(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create(['username' => 'target1']);

        $this->adjust($admin, ['user' => 'Target1', 'direction' => 'add', 'amount' => 50, 'reason' => 'Contest prize'])
            ->assertRedirect(route('admin.coins'));

        $this->assertSame(50, $user->fresh()->coins);
        $row = CoinTransaction::query()->where('user_id', $user->id)->sole();
        $this->assertSame(CoinTransaction::TYPE_ADMIN, $row->type);
        $this->assertSame($admin->id, $row->actor_id);
        $this->assertSame('Contest prize', $row->description);
    }

    public function testAdminCanRemoveCoinsButNotMoreThanTheBalance(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create(['username' => 'target2']);
        $this->app->make(CoinService::class)->credit($user, 10, CoinTransaction::TYPE_ADMIN);

        $this->adjust($admin, ['user' => 'target2', 'direction' => 'remove', 'amount' => 4, 'reason' => 'Refund'])
            ->assertRedirect();
        $this->assertSame(6, $user->fresh()->coins);

        $this->adjust($admin, ['user' => 'target2', 'direction' => 'remove', 'amount' => 100, 'reason' => 'Too much'])
            ->assertRedirect();
        $this->assertSame(6, $user->fresh()->coins);
    }

    public function testAccountCanBeFoundByEmailOrId(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create(['email' => 'someone@example.com']);

        $this->adjust($admin, ['user' => 'someone@example.com', 'direction' => 'add', 'amount' => 1, 'reason' => 'x']);
        $this->adjust($admin, ['user' => (string) $user->id, 'direction' => 'add', 'amount' => 1, 'reason' => 'x']);

        $this->assertSame(2, $user->fresh()->coins);
    }

    public function testUnknownAccountChangesNothing(): void
    {
        $admin = User::factory()->admin()->create();

        $this->adjust($admin, ['user' => 'nobody-here', 'direction' => 'add', 'amount' => 5, 'reason' => 'x'])
            ->assertRedirect();

        $this->assertSame(0, $this->newTransactions()->count());
    }

    public function testInvalidAmountsAreRefused(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create(['username' => 'target3']);

        foreach ([0, -5, 'abc', 1.5, 1_000_001] as $amount) {
            $this->adjust($admin, ['user' => 'target3', 'direction' => 'add', 'amount' => $amount, 'reason' => 'x'])
                ->assertStatus(422)
                ->assertJsonPath('errors.0.meta.source_field', 'amount');
        }
        $this->adjust($admin, ['user' => 'target3', 'direction' => 'add', 'amount' => 5, 'reason' => ''])
            ->assertStatus(422)
            ->assertJsonPath('errors.0.meta.source_field', 'reason');

        $this->assertSame(0, $user->fresh()->coins);
    }

    public function testRegularUsersCannotUseTheCoinPages(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('admin.coins'))->assertStatus(403);
        $this->actingAs($user)->post(route('admin.coins.adjust'), [
            'user' => $user->username, 'direction' => 'add', 'amount' => 100, 'reason' => 'self-service',
        ])->assertStatus(403);

        $this->assertSame(0, $user->fresh()->coins);
    }

    public function testAdminPagesRender(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();
        $this->app->make(CoinService::class)->credit($user, 10, CoinTransaction::TYPE_SIGNUP_BONUS, 'Welcome bonus');

        $this->actingAs($admin)->get(route('admin.coins'))->assertOk()->assertSee($user->username);
        $this->actingAs($admin)->get(route('admin.coins.user', $user->id))->assertOk()->assertSee('Welcome bonus');
    }
}
