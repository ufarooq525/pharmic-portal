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

/** From a chosen month, payroll adds the per-pack incentive to the invoice incentive %. */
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

    public function test_from_the_start_month_payroll_adds_per_pack_to_the_invoice_percent(): void
    {
        $this->invoice('c:'.$this->direct->id, 4);          // a direct sale: 4 packs
        $this->invoice('d:'.$this->distributor->id, 30);    // a shipment to the distributor, naming the rep
        $this->confirmFile(6);                               // the distributor's customer-wise file: 6 packs to this rep's customer
        $percent = $this->incentive();
        $this->assertGreaterThan(0, $percent);               // the % of the invoices' Ex-FP, shipment included

        $this->post('/payroll/pack-preview/start', ['starts' => '2026-11'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('activity_logs', ['action' => 'Changed incentive basis']);

        // The invoice % stays, and 4 direct + 6 file packs at Rs 25 are added to it.
        $this->assertEqualsWithDelta($percent + 250, $this->incentive(), 0.001);
        $row = app(PayrollRepository::class)->month(CarbonImmutable::parse('2026-11-01'), $this->rep->id)[0];
        $this->assertEqualsWithDelta($percent, $row['percent_incentive'], 0.001);
        $this->assertEquals(250, $row['pack_incentive']);
        $preview = app(PackPreviewRepository::class)->month(CarbonImmutable::parse('2026-11-01'));
        $this->assertEquals(250, $preview['proposed']);
        $this->assertEqualsWithDelta($percent, $preview['current'], 0.001);

        // The payslip lists the % by invoice account, then the per-pack part.
        $slip = app(PayrollRepository::class)->breakdown(CarbonImmutable::parse('2026-11-01'), $this->rep->id);
        $this->assertEqualsWithDelta($percent, collect($slip)->where('basis', 'percent')->sum('incentive'), 0.001);
        $this->assertEqualsCanonicalizing([['Direct store', 100.0], ['Irfan Enterprises customers', 150.0]],
            collect($slip)->where('basis', 'pack')->map(fn ($b) => [$b->name, $b->incentive])->values()->all());
        $this->get('/payroll/'.$this->rep->id.'/payslip?period=2026-11')->assertOk()
            ->assertSeeInOrder(['Incentive % by invoice account', 'Per-pack incentive', 'Per-pack total']);
        $this->get('/payroll/pack-preview?period=2026-11')->assertOk()->assertSee('From November 2026')->assertSee('Payroll adds these per-pack amounts to the incentive %.');
        $this->get('/payroll?period=2026-11')->assertOk()->assertSee('plus</b> the per-pack incentive', false);
        $this->get('/payroll?period=2026-10')->assertOk()->assertSee('Per-pack estimates stay in the preview.');
        $this->get('/reports/performance?period=2026-11&range=month')->assertOk()->assertSee('Payroll adds these per-pack amounts to the incentive %.');

        // An invoice to a distributor keeps its rep and earns the % as before.
        $shipment = $this->invoice('d:'.$this->distributor->id, 5, '2026-11-20');
        $this->assertSame($this->rep->id, $shipment->medical_rep_id);
        $this->assertGreaterThan($percent + 250, $this->incentive());
        $this->get('/invoices?period=2026-11')->assertOk()->assertDontSee('data-packs-from', false);

        // Clearing goes back to the invoice % only.
        $withShipment = (float) app(PayrollRepository::class)->month(CarbonImmutable::parse('2026-11-01'), $this->rep->id)[0]['percent_incentive'];
        $this->post('/payroll/pack-preview/start', ['starts' => ''])->assertSessionHasNoErrors();
        $this->assertNull(IncentiveBasis::packsFrom());
        $this->assertEqualsWithDelta($withShipment, $this->incentive(), 0.001);
    }

    public function test_the_payslip_and_preview_show_how_each_incentive_is_worked_out(): void
    {
        $this->invoice('c:'.$this->direct->id, 4);
        $this->invoice('d:'.$this->distributor->id, 30);
        $this->confirmFile(6);
        $this->post('/payroll/pack-preview/start', ['starts' => '2026-11'])->assertSessionHasNoErrors();
        $month = CarbonImmutable::parse('2026-11-01');

        // Every account line carries its products, and they add up to the line.
        $slip = collect(app(PayrollRepository::class)->breakdown($month, $this->rep->id));
        foreach ($slip->whereIn('basis', ['percent', 'pack']) as $line) {
            $this->assertNotEmpty($line->products);
            $this->assertEqualsWithDelta($line->incentive, collect($line->products)->sum('amount'), 0.01);
        }
        $direct = $slip->where('basis', 'percent')->firstWhere('name', 'Direct store')->products[0];
        $this->assertSame($this->gyn->name, $direct['name']);
        $this->assertEquals(4, $direct['units']);
        $this->assertGreaterThan(0, $direct['rate']);
        $this->get('/payroll/'.$this->rep->id.'/payslip?period=2026-11')->assertOk()
            ->assertSee('How it adds up')->assertSee('4 packs × Rs 25.00')->assertSee(fmt_num($direct['rate'], 2).'%');

        // The preview's lines show the incentive % beside the per-pack amount, and filter by rep.
        $this->get('/payroll/pack-preview?period=2026-11&rep='.$this->rep->id)->assertOk()
            ->assertSee('id="details-rep"', false)->assertSee('Incentive % '.fmt_num($direct['rate'], 2).'%')->assertSee('No incentive % · customer file')
            ->assertViewHas('details', fn ($d) => collect($d->items())->every(fn ($l) => (int) $l['rep_id'] === $this->rep->id));
    }

    public function test_reports_and_dashboard_add_per_pack_from_the_start_month(): void
    {
        $this->invoice('c:'.$this->direct->id, 2, '2026-10-10');   // October: invoice % only
        $this->invoice('c:'.$this->direct->id, 4);                 // November: 4 direct packs
        $this->invoice('d:'.$this->distributor->id, 30);           // a shipment: % only, nothing per pack
        $this->confirmFile(6);                                      // 6 file packs
        // A direct sale with no rep anywhere: shown on its own row, earning nothing, so totals equal payroll.
        $noRep = app(SaveDirectCustomer::class)->handle(['name' => 'No rep store'], null);
        $this->invoice('c:'.$noRep->id, 3, '2026-11-12', '');
        $october = $this->incentive('2026-10-01');
        $november = $this->incentive();
        $this->assertGreaterThan(0, $october);
        $this->post('/payroll/pack-preview/start', ['starts' => '2026-11'])->assertSessionHasNoErrors();

        // November: the invoice % plus 10 packs × Rs 25 from the direct invoice and the file. Units are the invoices'.
        $this->get('/reports/incentive?period=2026-11&range=month')->assertOk()
            ->assertSeeInOrder(['Incentive %', 'Per pack'])->assertSee('No medical rep chosen')
            ->assertViewHas('totals', fn ($t) => abs($t['incentive'] - ($november + 250)) < 0.01 && $t['units'] == 37);
        $this->assertEqualsWithDelta($november + 250, $this->incentive(), 0.001);
        $this->get('/reports/summary?period=2026-11&range=month')->assertOk()->assertSeeInOrder(['Medical rep incentive', 'incentive % on these invoices + per pack from Nov 2026']);
        $this->get('/sales/analysis?period=2026-11')->assertOk()
            ->assertSeeInOrder(['Rep incentive', 'Incentive % + per pack'])
            ->assertSee('Medical reps · Company invoices');

        // October to November: October on its %, November % + per pack.
        $this->get('/reports/incentive?range=custom&from=2026-10-01&to=2026-11-30')->assertOk()
            ->assertViewHas('totals', fn ($t) => abs($t['incentive'] - ($october + $november + 250)) < 0.01 && $t['units'] == 39);

        // October alone is unchanged.
        $this->get('/reports/incentive?period=2026-10&range=month')->assertOk()->assertSee('Units invoiced')->assertDontSee('Per pack')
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
