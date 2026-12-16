<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Actions\SaveDirectCustomer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Models\MedicalRep;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BatchFourTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::whereHas('role', fn ($q) => $q->where('is_owner', true))->firstOrFail());
    }

    public function test_bulk_undo_restores_the_individual_assignments_and_cannot_be_replayed(): void
    {
        [$a, $b] = MedicalRep::limit(2)->pluck('id');
        $one = SaveDirectCustomer::run(['name' => 'One'], null);
        $two = SaveDirectCustomer::run(['name' => 'Two'], $a);
        $this->from('/customers')->put('/customers/reps', ['rep' => $b, 'customers' => [$one->id, $two->id]])
            ->assertSessionHas('undo_token');
        $token = session('undo_token');
        $this->assertSame($b, $one->medicalReps()->first()->id);
        $this->post('/customers/reps/undo', compact('token'))->assertSessionHasNoErrors();
        $this->assertNull($one->medicalReps()->first());
        $this->assertSame($a, $two->medicalReps()->first()->id);
        $this->post('/customers/reps/undo', compact('token'))->assertSessionHasErrors('undo');
    }

    public function test_expiry_and_changed_assignments_block_undo(): void
    {
        [$a, $b] = MedicalRep::limit(2)->pluck('id');
        $customer = SaveDirectCustomer::run(['name' => 'Demo'], null);
        $request = ['rep' => $b, 'customers' => [$customer->id]];
        $this->put('/customers/reps', $request);
        $token = session('undo_token');
        $this->put('/customers/'.$customer->id.'/reps', ['rep' => $a]);
        $this->post('/customers/reps/undo', compact('token'))->assertSessionHasErrors('undo');
        $this->assertSame($a, $customer->medicalReps()->first()->id);
        $this->put('/customers/reps', $request);
        $token = session('undo_token');
        $this->travel(20)->seconds();
        $this->post('/customers/reps/undo', compact('token'))->assertSessionHasErrors('undo');
        $this->assertSame($b, $customer->medicalReps()->first()->id);
    }

    public function test_lookup_only_returns_visible_records_and_issue_offers_another_invoice(): void
    {
        $this->travelTo('2026-12-16 12:00:00');
        $customer = SaveDirectCustomer::run(['name' => 'Unique Clinic'], null);
        $this->post('/invoices', [
            'kind' => 'invoice', 'account' => 'c:'.$customer->id, 'action' => 'issue',
            'issued_on' => '2026-11-10', 'medical_rep' => 'none',
            'lines' => [['product_id' => Product::whereCode('GYN')->firstOrFail()->id, 'units' => 1]],
        ])->assertSessionHasNoErrors();
        $this->get('/invoices?period=2026-11')->assertOk()->assertSee('New invoice for the same customer')->assertSee('Done');
        $this->getJson('/find?q=Unique')->assertOk()->assertJsonFragment(['name' => 'Unique Clinic']);
        $this->getJson('/find?q=INV-')->assertOk()->assertJsonFragment(['type' => 'Invoice']);
        $this->getJson('/find?q=GYN')->assertOk()->assertJsonFragment(['type' => 'Product']);
        $id = Distributor::where('is_direct', false)->firstOrFail()->id;
        $this->actingAs(User::factory()->role('salesman')->create(['distributor_ids' => [$id]]));
        $this->getJson('/find?q=Unique')->assertOk()->assertJsonMissing(['name' => 'Unique Clinic']);
        $this->getJson('/find?q=INV-')->assertOk()->assertJsonMissing(['type' => 'Invoice']);
        $this->getJson('/find?q=a')->assertUnprocessable();
    }

    public function test_list_preferences_are_per_page_and_a_later_month_requires_a_click(): void
    {
        $this->travelTo('2026-12-16 12:00:00');
        $id = Distributor::where('is_direct', false)->firstOrFail()->id;
        $key = 'list_'.substr(sha1(auth()->id().'|customers'), 0, 16);
        $this->get('/customers?period=2026-11&per_page=50&distributor='.$id)->assertOk()
            ->assertSee('Switch to December?')->assertCookie('working_period', '2026-11')
            ->assertCookie($key, json_encode(['per_page' => 50, 'distributor' => $id]));
        $this->withCookie($key, json_encode(['per_page' => 50, 'distributor' => $id]));
        $this->get('/customers?period=2026-12')->assertOk()->assertDontSee('Switch to December?')
            ->assertViewHas('distributorId', $id)->assertViewHas('customers', fn ($rows) => $rows->perPage() === 50);
        $this->get('/customers?distributor=0')->assertOk()->assertViewHas('distributorId', null);
        $this->get('/sales')->assertOk()->assertViewHas('filters', fn ($filters) => $filters['distributor'] === null);
        $this->get('/ledger')->assertOk()->assertSee('Record payment for');
    }
}
