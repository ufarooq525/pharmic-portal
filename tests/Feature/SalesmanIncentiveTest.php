<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Role;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Actions\SaveDirectCustomer;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Imports\Actions\ConfirmImport;
use App\Modules\Imports\Enums\ImportStatus;
use App\Modules\Imports\Models\Import;
use App\Modules\Sales\Support\MonthLock;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Salesmen are assigned per customer and product and earn their own per-pack rate (report only). */
class SalesmanIncentiveTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Distributor $distributor;

    private Customer $direct;

    private Customer $fileCustomer;

    private Product $gyn;

    private MedicalRep $rep;

    protected function setUp(): void
    {
        parent::setUp();
        MonthLock::forget();
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-11-25 10:00:00');
        $this->actingAs($this->owner = User::firstOrFail());
        $this->distributor = Distributor::whereName('Irfan Enterprises')->firstOrFail();
        $this->rep = MedicalRep::where('is_active', true)->orderBy('id')->firstOrFail();
        $this->gyn = Product::whereCode('GYN')->firstOrFail();
        $this->direct = app(SaveDirectCustomer::class)->handle(['name' => 'Direct store'], $this->rep->id);
        $this->fileCustomer = Customer::create(['name' => 'Test store', 'match_key' => '101', 'code' => '101', 'distributor_id' => $this->distributor->id,
            'first_seen' => '2026-11-01', 'last_seen' => '2026-11-01']);
        $this->fileCustomer->medicalReps()->sync([$this->rep->id]);
    }

    protected function tearDown(): void
    {
        MonthLock::forget();
        parent::tearDown();
    }

    private function salesman(string $name): User
    {
        return User::factory()->withRole(Role::where('name', 'Salesman')->firstOrFail())->create(['name' => $name]);
    }

    private function rate(array $changes): void
    {
        $rate = $this->gyn->rateOn(now()->toImmutable());
        $this->post(route('products.rates', $this->gyn), ['effective_from' => '2026-11-01'] + $changes + collect($rate->only([
            'exfp_price', 'trade_price', 'cost_price', 'sales_tax_rate', 'withholding_tax_rate', 'incentive_rate', 'bonus_buy', 'bonus_free',
        ]))->map(fn ($v) => $v ?? 0)->all())->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->gyn->unsetRelation('rates');
    }

    private function assign(Customer $customer, string $from, int|string $salesman): void
    {
        $this->put(route('customers.salesmen.update', $customer), ['starts_on' => $from, 'changes' => [$this->gyn->id => $salesman]])->assertSessionHasNoErrors();
    }

    private function invoice(int $units, string $date): void
    {
        $this->post('/invoices', ['account' => 'c:'.$this->direct->id, 'issued_on' => $date, 'kind' => 'invoice', 'medical_rep' => $this->rep->id, 'action' => 'issue',
            'lines' => [['product_id' => $this->gyn->id, 'units' => $units]]])->assertSessionHasNoErrors();
    }

    private function confirmFile(int $units): void
    {
        $file = Import::create([
            'distributor_id' => $this->distributor->id, 'period' => '2026-11-01', 'status' => ImportStatus::NeedsReview, 'layout' => 'lineitem',
            'original_name' => 'monthly.PDF', 'file_path' => 'imports/2026-11/month.pdf', 'distributor_in_file' => 'IRFAN ENTERPRISES',
            'period_from' => '2026-11-01', 'period_to' => '2026-11-30', 'file_units' => $units, 'file_value' => $units * 417, 'parsed_units' => $units, 'parsed_value' => $units * 417,
            'checks' => [['key' => 'totals', 'ok' => true, 'message' => 'ok']],
            'customers' => [['code' => '101', 'name' => 'Test store', 'area' => 'TIMERGARA']], 'uploaded_by' => $this->owner->id,
        ]);
        $file->rows()->create(['customer_code' => '101', 'customer_name' => 'Test store', 'area' => 'TIMERGARA',
            'trade_price' => 417, 'product_name' => $this->gyn->name, 'product_id' => $this->gyn->id, 'units' => $units, 'bonus' => 0, 'value' => $units * 417]);
        app(ConfirmImport::class)->handle($file, $this->owner);
    }

    public function test_salesmen_earn_their_own_rate_on_the_packs_of_the_customers_and_products_they_hold(): void
    {
        $asad = $this->salesman('Asad Salesman');
        $bilal = $this->salesman('Bilal Salesman');
        $this->rate(['salesman_per_pack' => 10]);
        $this->assertEquals(10, $this->gyn->rateOn(now()->toImmutable())->salesman_per_pack);

        $this->get(route('customers.salesmen.edit', $this->direct))->assertOk()->assertSee('Product salesmen')->assertSee('Asad Salesman');
        $this->assign($this->direct, '2026-11-01', $asad->id);
        $this->assign($this->direct, '2026-11-15', $bilal->id);   // a mid-month change applies from its date
        $this->assign($this->fileCustomer, '2026-11-01', $asad->id);
        $this->assertDatabaseHas('activity_logs', ['action' => 'Changed product salesmen']);

        $this->invoice(4, '2026-11-10');   // Asad
        $this->invoice(3, '2026-11-20');   // Bilal
        $this->confirmFile(6);             // Asad, held at month end

        $this->get('/payroll/pack-preview?period=2026-11')->assertOk()
            ->assertSeeInOrder(['Salesman incentive', 'Asad Salesman', '4', '6', 'Rs 100.00', 'Bilal Salesman', '3', '0', 'Rs 30.00', 'Total', 'Rs 130.00']);
    }

    public function test_the_row_editor_keeps_the_salesman_rate_and_unrated_packs_are_flagged(): void
    {
        $asad = $this->salesman('Asad Salesman');
        $this->assign($this->direct, '2026-11-01', $asad->id);
        $this->invoice(4, '2026-11-10');
        $this->get('/payroll/pack-preview?period=2026-11')->assertOk()->assertSee('4 packs without a salesman rate');

        $this->rate(['salesman_per_pack' => 12.5]);
        $this->rate(['cost_price' => 17.25]);   // the row editor sends no salesman field
        $saved = $this->gyn->rates()->whereDate('effective_from', '2026-11-01')->sole();
        $this->assertEquals(17.25, $saved->cost_price);
        $this->assertEquals(12.5, $saved->salesman_per_pack);
        $this->get('/inventory/products?period=2026-11')->assertOk()->assertSee('Salesman Rs 12.50');
    }

    public function test_only_active_salesmen_can_be_assigned_and_ending_an_assignment_stops_the_credit(): void
    {
        $asad = $this->salesman('Asad Salesman');
        $this->put(route('customers.salesmen.update', $this->direct), ['starts_on' => '2026-11-01', 'changes' => [$this->gyn->id => $this->owner->id]])
            ->assertSessionHasErrors('changes');

        $this->rate(['salesman_per_pack' => 10]);
        $this->assign($this->direct, '2026-11-01', $asad->id);
        $this->assign($this->direct, '2026-11-05', 'default');
        $this->invoice(4, '2026-11-10');
        $this->get('/payroll/pack-preview?period=2026-11')->assertOk()
            ->assertSee('No packs credited to a salesman')->assertSee('4 eligible packs have no salesman assigned.');
    }
}
