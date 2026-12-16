<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Role;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Ledger\Repositories\LedgerRepository;
use App\Modules\Sales\Support\MonthLock;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountControlsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        MonthLock::forget();
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-12-16 10:00:00');
        $this->actingAs(User::whereHas('role', fn ($q) => $q->where('is_owner', true))->firstOrFail());
    }

    protected function tearDown(): void
    {
        MonthLock::forget();
        parent::tearDown();
    }

    private function staff(array $permissions, ?array $scope = null): User
    {
        $role = Role::create(['name' => 'Account staff '.Role::count()]);
        foreach ($permissions as $permission) {
            $role->permissionRows()->create(['permission' => $permission]);
        }

        return User::factory()->withRole($role)->create(['distributor_ids' => $scope]);
    }

    public function test_distributor_and_direct_customer_start_with_balances_and_can_be_edited(): void
    {
        $this->get('/distributors')->assertOk()->assertSee('New distributor')->assertSee('Opening balance (Rs)');
        $this->get('/customers?add=direct')->assertOk()->assertSee('Opening balance (Rs)');
        $data = ['name' => 'West Agencies', 'city' => 'Swat', 'opening_balance' => '1200.45'];
        $this->post('/distributors', $data)->assertSessionHasNoErrors();
        $d = Distributor::whereName('West Agencies')->firstOrFail();
        $this->assertFalse($d->is_direct);
        $this->post('/distributors', $data)->assertSessionHasErrors('name');
        $this->post('/customers/direct', ['name' => 'Test Pharmacy', 'opening_balance' => '49.75', 'opening_direction' => 'advance'])->assertSessionHasNoErrors();
        $c = Customer::whereName('Test Pharmacy')->firstOrFail();
        $balances = app(LedgerRepository::class)->balances();
        $this->assertEquals(1200.45, $balances['d:'.$d->id]);
        $this->assertEquals(-49.75, $balances['c:'.$c->id]);
        $this->get('/customers?edit_direct='.$c->id)->assertOk()->assertSee('value="49.75"', false)->assertSee('Mark inactive');
        $this->put('/customers/'.$c->id.'/direct', ['name' => 'Updated Pharmacy'])->assertSessionHasNoErrors();
        $this->assertEquals(-49.75, $c->fresh()->opening_balance);
        $this->put('/customers/'.$c->id.'/direct', ['name' => 'Updated Pharmacy', 'opening_balance' => 0])->assertSessionHasNoErrors();
        $this->assertEquals(0, $c->fresh()->opening_balance);
        $this->put('/distributors/'.$d->id, ['opening_balance' => 300, 'opening_direction' => 'advance', 'bonus_source' => 'file'] + $data)->assertSessionHasNoErrors();
        $this->assertEquals(-300, $d->fresh()->opening_balance);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_status_changes_are_reversible_and_preserve_history_and_the_direct_sales_group(): void
    {
        $this->post('/customers/direct', ['name' => 'Clinic', 'opening_balance' => 100])->assertSessionHasNoErrors();
        $c = Customer::whereName('Clinic')->firstOrFail();
        $d = Distributor::sendsFiles()->firstOrFail();
        foreach (['customers' => $c, 'distributors' => $d] as $path => $model) {
            $key = ($model instanceof Customer ? 'c:' : 'd:').$model->id;
            $this->post('/ledger/payments', ['account' => $key, 'paid_on' => '2026-11-03', 'amount' => 20, 'method' => 'cash'])->assertSessionHasNoErrors();
            $balance = app(LedgerRepository::class)->balances()[$key];
            $this->patch("/$path/{$model->id}/status", ['active' => 0])->assertSessionHasNoErrors();
            $this->assertFalse($model->fresh()->ledger_active);
            $this->get('/ledger?status=inactive')->assertOk()->assertSee($model->name);
            $this->get('/ledger?range=all&account='.$key)->assertOk()->assertSee('Entry #')->assertViewHas('statement', fn ($s) => $s['closing'] === $balance);
            $this->patch("/$path/{$model->id}/status", ['active' => 1])->assertSessionHasNoErrors();
            $this->assertTrue($model->fresh()->ledger_active);
        }
        $this->assertDatabaseCount('payments', 2);
        $this->patch('/distributors/'.Distributor::direct()->id.'/status', ['active' => 0])->assertNotFound();
        $imported = $d->customers()->create(['name' => 'Shop', 'match_key' => 'Shop', 'first_seen' => today(), 'last_seen' => today()]);
        $this->patch('/customers/'.$imported->id.'/status', ['active' => 0])->assertNotFound();
    }

    public function test_editing_never_implies_openings_creation_or_status_access(): void
    {
        $d = Distributor::sendsFiles()->firstOrFail();
        $this->post('/customers/direct', ['name' => 'Clinic', 'opening_balance' => 100]);
        $c = Customer::whereName('Clinic')->firstOrFail();
        $this->actingAs($this->staff(['customers.add', 'distributors.edit', 'ledger.view']));
        $this->get('/customers')->assertOk()->assertDontSee('name="opening_balance"', false)->assertDontSee('Mark inactive');
        $this->get('/distributors')->assertOk()->assertDontSee('New distributor')->assertDontSee('Mark inactive')->assertDontSee('name="opening_balance"', false);
        $this->post('/distributors', ['name' => 'Denied', 'city' => 'Swat'])->assertForbidden();
        $this->post('/customers/direct', ['name' => 'Denied', 'opening_balance' => 1])->assertForbidden();
        $this->put('/customers/'.$c->id.'/direct', ['name' => 'Clinic', 'opening_balance' => 0])->assertForbidden();
        $this->put('/distributors/'.$d->id, ['opening_balance' => 400])->assertForbidden();
        $this->patch('/customers/'.$c->id.'/status', ['active' => 0])->assertForbidden();
        $this->patch('/distributors/'.$d->id.'/status', ['active' => 0])->assertForbidden();
        $this->put('/ledger/accounts/c:'.$c->id, ['active' => 0])->assertForbidden();
        $this->put('/ledger/accounts/d:'.$d->id, ['active' => 0])->assertForbidden();
        $this->put('/ledger/accounts/c:'.$c->id, ['categories' => 'Clinic'])->assertSessionHasNoErrors();
        $this->assertTrue($c->fresh()->ledger_active);
        $this->assertEquals(100, $c->fresh()->opening_balance);
    }

    public function test_new_permissions_can_be_assigned_independently_and_respect_scope(): void
    {
        $d = Distributor::sendsFiles()->firstOrFail();
        $this->actingAs($this->staff(['distributors.create']));
        $this->post('/distributors', ['name' => 'New supplier', 'city' => 'Swat'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('distributors', ['name' => 'New supplier', 'opening_balance' => 0]);
        $this->patch('/distributors/'.$d->id.'/status', ['active' => 0])->assertForbidden();
        $this->actingAs($this->staff(['distributors.delete', 'distributors.create', 'customers.add'], [$d->id]));
        $this->post('/customers/direct', ['name' => 'Blocked'])->assertForbidden();
        $this->post('/distributors', ['name' => 'Outside', 'city' => 'Swat'])->assertForbidden();
        $this->patch('/distributors/'.Distributor::whereName('New supplier')->firstOrFail()->id.'/status', ['active' => 0])->assertForbidden();
        $this->patch('/distributors/'.$d->id.'/status', ['active' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($d->fresh()->ledger_active);
    }

    public function test_invalid_or_locked_openings_do_not_partially_save_profiles(): void
    {
        $this->post('/customers/direct', ['name' => 'Clinic', 'opening_balance' => '10.001'])->assertSessionHasErrors('opening_balance');
        $this->post('/customers/direct', ['name' => 'Clinic', 'opening_balance' => 55])->assertSessionHasNoErrors();
        $c = Customer::whereName('Clinic')->firstOrFail();
        $this->post('/months/2026-10/close')->assertSessionHasNoErrors();
        $this->get('/distributors')->assertOk()->assertSee('Opening balances are locked');
        $this->put('/customers/'.$c->id.'/direct', ['name' => 'Changed', 'opening_balance' => 80])->assertSessionHasErrors();
        $this->assertEquals('Clinic', $c->fresh()->name);
        $this->post('/distributors', ['name' => 'Blocked', 'city' => 'Swat', 'opening_balance' => 900])->assertSessionHasErrors();
        $this->assertDatabaseMissing('distributors', ['name' => 'Blocked']);
        $this->put('/customers/'.$c->id.'/direct', ['name' => 'Updated'])->assertSessionHasNoErrors();
        $this->assertEquals(55, $c->fresh()->opening_balance);
    }
}
