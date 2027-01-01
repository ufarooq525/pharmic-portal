<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Actions\SaveDirectCustomer;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Imports\Actions\ConfirmImport;
use App\Modules\Imports\Enums\ImportStatus;
use App\Modules\Imports\Models\Import;
use App\Modules\Ledger\Repositories\RepSales;
use App\Modules\Sales\Support\MonthLock;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The medical rep ledger: the direct statement for one rep, with their direct and distributor sales. */
class RepLedgerTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Distributor $distributor;

    private Customer $direct;

    private Product $product;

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
        $this->product = Product::whereCode('GYN')->firstOrFail();
        $this->direct = app(SaveDirectCustomer::class)->handle(['name' => 'Direct store'], $this->rep->id);
        Customer::create(['name' => 'Test store', 'match_key' => '101', 'code' => '101', 'distributor_id' => $this->distributor->id,
            'first_seen' => '2026-11-01', 'last_seen' => '2026-11-01'])->medicalReps()->sync([$this->rep->id]);
    }

    protected function tearDown(): void
    {
        MonthLock::forget();
        parent::tearDown();
    }

    private function confirmFile(): void
    {
        $file = Import::create([
            'distributor_id' => $this->distributor->id, 'period' => '2026-11-01', 'status' => ImportStatus::NeedsReview, 'layout' => 'lineitem',
            'original_name' => 'monthly.PDF', 'file_path' => 'imports/2026-11/month.pdf', 'distributor_in_file' => 'IRFAN ENTERPRISES',
            'period_from' => '2026-11-01', 'period_to' => '2026-11-30', 'file_units' => 3, 'file_value' => 105.15, 'parsed_units' => 3, 'parsed_value' => 105.15,
            'checks' => [['key' => 'totals', 'ok' => true, 'message' => 'ok']],
            'customers' => [['code' => '101', 'name' => 'Test store', 'area' => 'TIMERGARA']], 'uploaded_by' => $this->owner->id,
        ]);
        $file->rows()->create(['customer_code' => '101', 'customer_name' => 'Test store', 'area' => 'TIMERGARA',
            'trade_price' => 417, 'product_name' => $this->product->name, 'product_id' => $this->product->id, 'units' => 3, 'bonus' => 0, 'value' => 105.15]);
        app(ConfirmImport::class)->handle($file, $this->owner);
    }

    private function issue(string $account): Invoice
    {
        $this->post('/invoices', ['account' => $account, 'issued_on' => '2026-11-10', 'kind' => 'invoice', 'medical_rep' => $this->rep->id, 'action' => 'issue',
            'discount_percent' => 10, 'lines' => [['product_id' => $this->product->id, 'units' => 4]]])->assertSessionHasNoErrors();

        return Invoice::latest('id')->firstOrFail();
    }

    public function test_a_reps_ledger_shows_direct_and_distributor_sales_apart_and_together(): void
    {
        $invoice = $this->issue('c:'.$this->direct->id);
        $this->issue('d:'.$this->distributor->id);   // a shipment to a distributor is not the rep's sale
        $this->confirmFile();
        $this->post('/ledger/payments', ['account' => 'c:'.$this->direct->id, 'amount' => 100, 'method' => 'cash', 'paid_on' => '2026-11-15'])->assertSessionHasNoErrors();

        $page = $this->get('/ledger/direct?period=2026-11&rep='.$this->rep->id)->assertOk();
        $sales = $page->viewData('repSales');
        $this->assertEqualsWithDelta((float) $invoice->lines->first()->value, $sales['direct'], 0.001);
        $this->assertEqualsWithDelta(94.63, $sales['distributor'], 0.001);   // 105.15 less the 10% distributor discount (10.52)
        $this->assertEqualsWithDelta($sales['direct'] + $sales['distributor'], $sales['total'], 0.001);
        $this->assertEqualsWithDelta(100, $sales['collected'], 0.001);
        $this->assertSame([['Test store', 'Irfan Enterprises', 94.63]], $sales['customers']->map(fn ($c) => [$c['customer'], $c['distributor'], $c['net']])->all());
        $this->assertEqualsWithDelta($invoice->total - 100, $page->viewData('share') / 100, 0.01);
        $page->assertSee('Due by customer')->assertSee('Total sales')->assertDontSee('Test store');
        $this->get('/ledger/direct?period=2026-11&rep='.$this->rep->id.'&view=sales')->assertOk()
            ->assertSee('Distributor sales')->assertSee('Total sales')->assertSee('Test store')->assertDontSee('Due by customer');

        // The same figures as Rep performance for the month.
        $totals = $this->get('/reports/performance?period=2026-11&rep='.$this->rep->id)->assertOk()->viewData('totals');
        $this->assertEqualsWithDelta($totals['direct'], $sales['direct'], 0.001);
        $this->assertEqualsWithDelta($totals['reported'], $sales['distributor'], 0.001);

        // The download starts with the rep's summary and distributor customers, then the statement.
        $rows = app(RepSales::class)->exportRows($sales, $page->viewData('share'));
        $this->assertSame(['Direct sales', 'Distributor sales', 'Total sales', 'Collected', 'Still due', 'Test store'], array_column($rows, 0));
        $this->assertSame('94.63', $rows[1][3]);
        $this->get('/ledger/direct?period=2026-11&rep='.$this->rep->id.'&format=pdf')->assertOk();
    }

    public function test_a_monthly_file_counts_only_when_the_dates_cover_its_whole_month(): void
    {
        $this->issue('c:'.$this->direct->id);
        $this->confirmFile();

        $part = $this->get('/ledger/direct?period=2026-11&rep='.$this->rep->id.'&from=2026-11-05&to=2026-11-30')->assertOk();
        $this->assertEquals(0, $part->viewData('repSales')['distributor']);
        $this->assertGreaterThan(0, $part->viewData('repSales')['direct']);
        $this->assertSame(['Nov 2026'], $part->viewData('repSales')['partial']);
        $part->assertSee('Nov 2026 is left out');

        // Direct sales follow the exact dates.
        $this->assertEquals(0, $this->get('/ledger/direct?period=2026-11&rep='.$this->rep->id.'&from=2026-11-11&to=2026-11-30')->viewData('repSales')['direct']);
    }

    public function test_the_ledger_page_offers_every_active_rep_and_unassigned_has_no_sales_summary(): void
    {
        $onlyDistributors = MedicalRep::where('is_active', true)->where('id', '!=', $this->rep->id)->orderBy('id')->firstOrFail();

        $this->get('/ledger?period=2026-11')->assertOk()->assertSee('Medical rep ledger')->assertSee('Open rep ledger')->assertSee($onlyDistributors->name);
        $this->get('/ledger/direct?period=2026-11&rep='.$onlyDistributors->id)->assertOk()
            ->assertViewHas('reps', fn ($reps) => $reps->has($onlyDistributors->id))->assertViewHas('repSales', fn ($s) => $s['total'] == 0);
        $this->get('/ledger/direct?period=2026-11&rep=0')->assertOk()->assertViewHas('repSales', null);
        $this->get('/ledger/direct?period=2026-11')->assertOk()->assertViewHas('repSales', null)->assertDontSee('Distributor sales');
    }
}
