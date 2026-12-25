<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Role;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Actions\SaveDirectCustomer;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Imports\Actions\ConfirmImport;
use App\Modules\Imports\Enums\ImportStatus;
use App\Modules\Imports\Models\Import;
use App\Modules\Payroll\Repositories\PackPreviewRepository;
use App\Modules\Payroll\Repositories\PayrollRepository;
use App\Modules\Payroll\Support\IncentiveBasis;
use App\Modules\Sales\Support\MonthLock;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Payroll switches from the invoice incentive % to the per-pack incentive from a chosen month. */
class PerPackIncentiveTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Distributor $distributor;

    private Customer $direct;

    private Product $gyn;

    private MedicalRep $rep;

    protected function setUp(): void
    {
        parent::setUp();
        MonthLock::forget();
        IncentiveBasis::forget();
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-11-25 10:00:00');
        $this->actingAs($this->owner = User::firstOrFail());
        $this->distributor = Distributor::whereName('Irfan Enterprises')->firstOrFail();
        $this->rep = MedicalRep::where('is_active', true)->orderBy('id')->firstOrFail();
        $this->gyn = Product::whereCode('GYN')->firstOrFail();
        $this->direct = app(SaveDirectCustomer::class)->handle(['name' => 'Direct store'], $this->rep->id);
        Customer::create(['name' => 'Test store', 'match_key' => '101', 'code' => '101', 'distributor_id' => $this->distributor->id,
            'first_seen' => '2026-11-01', 'last_seen' => '2026-11-01'])->medicalReps()->sync([$this->rep->id]);
        $this->post('/inventory/products/pack-default', ['effective_from' => '2026-01-01', 'amount' => 25])->assertSessionHasNoErrors();
    }

    protected function tearDown(): void
    {
        MonthLock::forget();
        IncentiveBasis::forget();
        parent::tearDown();
    }

    private function invoice(string $account, int $units, string $date = '2026-11-10', $rep = null): Invoice
    {
        $this->post('/invoices', ['account' => $account, 'issued_on' => $date, 'kind' => 'invoice', 'medical_rep' => $rep ?? $this->rep->id, 'action' => 'issue',
            'lines' => [['product_id' => $this->gyn->id, 'units' => $units]]])->assertSessionHasNoErrors();

        return Invoice::latest('id')->firstOrFail();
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

    private function incentive(string $month = '2026-11-01'): float
    {
        return (float) app(PayrollRepository::class)->month(CarbonImmutable::parse($month), $this->rep->id)[0]['incentive'];
    }

    public function test_from_the_start_month_payroll_pays_per_pack_on_direct_and_distributor_customer_sales(): void
    {
        $this->invoice('c:'.$this->direct->id, 4);          // a direct sale: 4 packs
        $this->invoice('d:'.$this->distributor->id, 30);    // a shipment to the distributor, still naming the rep before the switch
        $this->confirmFile(6);                               // the distributor's customer-wise file: 6 packs to this rep's customer
        $percent = $this->incentive();
        $this->assertGreaterThan(0, $percent);               // today: % of the invoices' Ex-FP, shipment included

        $this->post('/payroll/pack-preview/start', ['starts' => '2026-11'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('activity_logs', ['action' => 'Changed incentive basis']);

        // 4 direct + 6 file packs at Rs 25. The shipment to the distributor earns nothing now.
        $this->assertEquals(250, $this->incentive());
        $this->assertEquals(250, app(PackPreviewRepository::class)->month(CarbonImmutable::parse('2026-11-01'))['proposed']);
        $slip = app(PayrollRepository::class)->breakdown(CarbonImmutable::parse('2026-11-01'), $this->rep->id);
        $this->assertEqualsCanonicalizing([['Direct store', 100.0], ['Irfan Enterprises customers', 150.0]], array_map(fn ($b) => [$b->name, $b->incentive], $slip));
        $this->get('/payroll/pack-preview?period=2026-11')->assertOk()->assertSee('From November 2026')->assertSee('Payroll pays these per-pack amounts.');
        $this->get('/payroll?period=2026-11')->assertOk()->assertSee('Incentives are paid per pack this month', false);
        $this->get('/payroll?period=2026-10')->assertOk()->assertSee('Distributor files and per-pack estimates stay in the preview.');
        $this->get('/reports/performance?period=2026-11&range=month')->assertOk()->assertSee('Payroll pays these per-pack amounts.');

        // An invoice to a distributor from the start month names no rep, whatever the form sends.
        $shipment = $this->invoice('d:'.$this->distributor->id, 5, '2026-11-20');
        $this->assertNull($shipment->medical_rep_id);
        $this->assertEquals(250, $this->incentive());   // the shipment adds nothing to the rep's pay
        $this->get('/invoices?period=2026-11')->assertOk()->assertSee('data-packs-from="2026-11-01"', false);

        // Clearing goes back to the invoice %.
        $this->post('/payroll/pack-preview/start', ['starts' => ''])->assertSessionHasNoErrors();
        $this->assertNull(IncentiveBasis::packsFrom());
        $this->assertGreaterThan(0, $this->incentive());
    }

    public function test_reports_and_dashboard_follow_the_basis_of_each_month(): void
    {
        $this->invoice('c:'.$this->direct->id, 2, '2026-10-10');   // October: still the invoice %
        $this->invoice('c:'.$this->direct->id, 4);                 // November: 4 direct packs
        $this->invoice('d:'.$this->distributor->id, 30);           // a shipment: nothing per pack
        $this->confirmFile(6);                                      // 6 file packs
        $october = $this->incentive('2026-10-01');
        $this->assertGreaterThan(0, $october);
        $this->post('/payroll/pack-preview/start', ['starts' => '2026-11'])->assertSessionHasNoErrors();

        // A direct sale with no rep anywhere: shown on its own row, earning nothing, so totals equal payroll.
        $noRep = app(SaveDirectCustomer::class)->handle(['name' => 'No rep store'], null);
        $this->invoice('c:'.$noRep->id, 3, '2026-11-12', '');

        // November alone: 10 packs × Rs 25, from the direct invoice and the file; 3 packs with no rep earn nothing.
        $this->get('/reports/incentive?period=2026-11&range=month')->assertOk()
            ->assertSee('Invoices and files')->assertSee('No medical rep chosen')
            ->assertViewHas('totals', fn ($t) => $t['incentive'] == 250 && $t['units'] == 13);
        $this->assertEquals(250, $this->incentive());
        $this->get('/reports/summary?period=2026-11&range=month')->assertOk()->assertSeeInOrder(['Medical rep incentive', 'Rs 250.00', 'per pack from Nov 2026']);
        $this->get('/sales?period=2026-11')->assertOk()
            ->assertSeeInOrder(['Rep incentive', 'Rs 250', 'Per pack, direct + distributor files'])
            ->assertSee('Medical reps · Packs sold (direct + distributor files)');

        // October to November: October on its invoice %, November per pack.
        $this->get('/reports/incentive?range=custom&from=2026-10-01&to=2026-11-30')->assertOk()
            ->assertViewHas('totals', fn ($t) => abs($t['incentive'] - ($october + 250)) < 0.01 && $t['units'] == 15);

        // October alone is unchanged.
        $this->get('/reports/incentive?period=2026-10&range=month')->assertOk()->assertSee('Units invoiced')
            ->assertViewHas('totals', fn ($t) => abs($t['incentive'] - $october) < 0.01);
    }

    public function test_months_before_the_start_keep_the_invoice_percent(): void
    {
        $this->invoice('c:'.$this->direct->id, 4, '2026-10-10');
        $october = $this->incentive('2026-10-01');
        $this->post('/payroll/pack-preview/start', ['starts' => '2026-11'])->assertSessionHasNoErrors();
        $this->assertEquals($october, $this->incentive('2026-10-01'));
        $this->assertFalse(IncentiveBasis::perPack(CarbonImmutable::parse('2026-10-31')));
        $this->assertTrue(IncentiveBasis::perPack(CarbonImmutable::parse('2026-12-01')));
    }

    public function test_a_closed_month_cannot_start_and_only_payroll_adjusters_can_set_it(): void
    {
        $this->post('/months/2026-10/close')->assertSessionHasNoErrors();
        MonthLock::forget();
        $this->post('/payroll/pack-preview/start', ['starts' => '2026-10'])->assertSessionHasErrors();
        $this->assertNull(IncentiveBasis::packsFrom());

        $role = Role::create(['name' => 'Payroll viewer']);
        foreach (['payroll.view', 'invoices.view', 'imports.view'] as $permission) {
            $role->permissionRows()->create(['permission' => $permission]);
        }
        $this->actingAs(User::factory()->withRole($role)->create());
        $this->get('/payroll/pack-preview?period=2026-11')->assertOk()->assertSee('Not started')->assertDontSee('Save start month');
        $this->post('/payroll/pack-preview/start', ['starts' => '2026-12'])->assertForbidden();
    }
}
