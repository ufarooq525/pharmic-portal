<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Role;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Actions\SaveDirectCustomer;
use App\Modules\Distribution\Models\MedicalRep;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The accounts ledger shows each direct customer's medical rep and salesmen. */
class AccountsLedgerPeopleTest extends TestCase
{
    use RefreshDatabase;

    public function test_direct_customers_show_their_rep_and_salesmen_and_distributors_do_not(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-12-20 10:00:00');
        $this->actingAs(User::whereHas('role', fn ($q) => $q->where('is_owner', true))->firstOrFail());
        [$sara, $uzma] = MedicalRep::where('is_active', true)->orderBy('id')->take(2)->get()->all();
        $customer = app(SaveDirectCustomer::class)->handle(['name' => 'Salwa Clinic'], $sara->id);
        $gyn = Product::whereCode('GYN')->firstOrFail();
        $salesman = User::factory()->withRole(Role::where('name', 'Salesman')->firstOrFail())->create(['name' => 'Asad Salesman']);

        // Another rep for one product, and a salesman for it.
        $this->put(route('customers.products.update', $customer), ['starts_on' => '2026-12-01', 'changes' => [$gyn->id => $uzma->id]])->assertSessionHasNoErrors();
        $this->put(route('customers.salesmen.update', $customer), ['starts_on' => '2026-12-01', 'changes' => [$gyn->id => $salesman->id]])->assertSessionHasNoErrors();

        $this->get('/ledger?type=customer&search=Salwa')->assertOk()
            ->assertSeeInOrder(['Medical rep', 'Salesman', 'Salwa Clinic', $sara->name, $uzma->name.' (some products)', 'Asad Salesman']);
        $this->get('/ledger?type=distributor')->assertOk()->assertDontSee('<th>Salesman</th>', false);
    }
}
