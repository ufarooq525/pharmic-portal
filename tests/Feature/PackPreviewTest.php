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
use App\Modules\Imports\Actions\RevertImport;
use App\Modules\Imports\Enums\ImportStatus;
use App\Modules\Imports\Models\Import;
use App\Modules\Imports\Repositories\ImportReviewRepository;
use App\Modules\Payroll\Repositories\PackPreviewRepository;
use App\Modules\Payroll\Repositories\PayrollRepository;
use App\Modules\Sales\Models\SaleLine;
use App\Modules\Sales\Models\StockMovement;
use App\Modules\Sales\Support\MonthLock;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PackPreviewTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Distributor $distributor;

    private Customer $customer;

    private Customer $direct;

    private Product $product;

    private Product $other;

    private int $rep;

    private CarbonImmutable $period;

    protected function setUp(): void
    {
        parent::setUp();
        MonthLock::forget();
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-11-25 10:00:00');
        $this->actingAs($this->owner = User::firstOrFail());
        $this->period = CarbonImmutable::parse('2026-11-01');
        $this->distributor = Distributor::whereName('Irfan Enterprises')->firstOrFail();
        $this->rep = MedicalRep::where('is_active', true)->firstOrFail()->id;
        $this->product = Product::whereCode('GYN')->firstOrFail();
        $this->other = Product::whereCode('PRO')->firstOrFail();
        $this->direct = app(SaveDirectCustomer::class)->handle(['name' => 'Direct store'], $this->rep);
        $this->customer = Customer::create(['name' => 'Test store', 'match_key' => '101', 'code' => '101', 'distributor_id' => $this->distributor->id, 'first_seen' => '2026-11-01', 'last_seen' => '2026-11-01']);
        $this->customer->medicalReps()->sync([$this->rep]);
    }

    private function file(array $entries): Import
    {
        $units = array_sum(array_column($entries, 1));
        $gross = array_sum(array_column($entries, 2));
        $file = Import::create([
            'distributor_id' => $this->distributor->id, 'period' => '2026-11-01', 'status' => ImportStatus::NeedsReview, 'layout' => 'lineitem',
            'original_name' => 'monthly.PDF', 'file_path' => 'imports/2026-11/month.pdf', 'distributor_in_file' => 'IRFAN ENTERPRISES',
            'period_from' => '2026-11-01', 'period_to' => '2026-11-30', 'file_units' => $units, 'file_value' => $gross, 'parsed_units' => $units, 'parsed_value' => $gross,
            'checks' => [['key' => 'totals', 'ok' => true, 'message' => 'ok']],
            'customers' => [['code' => '101', 'name' => 'Test store', 'area' => 'TIMERGARA']], 'uploaded_by' => $this->owner->id,
        ]);
        foreach ($entries as [$product,$qty,$value]) {
            $file->rows()->create(['customer_code' => '101', 'customer_name' => 'Test store', 'area' => 'TIMERGARA',
                'trade_price' => 417, 'product_name' => $product->name, 'product_id' => $product->id, 'units' => $qty, 'bonus' => 2, 'value' => $value]);
        }

        return $file;
    }

    private function preview(): array
    {
        return app(PackPreviewRepository::class)->month($this->period);
    }

    private function sell(Product $product, int $units, string $kind = 'invoice', ?string $account = null): Invoice
    {
        $this->post('/invoices', ['account' => $account ?? 'c:'.$this->direct->id, 'issued_on' => '2026-11-12', 'kind' => $kind, 'medical_rep' => $this->rep, 'action' => 'issue',
            'lines' => [['product_id' => $product->id, 'units' => $units, 'bonus' => 1]]])->assertSessionHasNoErrors();

        return Invoice::latest('id')->firstOrFail();
    }

    public function test_uploaded_value_is_gross_even_if_it_differs_from_tp_and_paisa_reconcile(): void
    {
        $file = $this->file([[$this->product, 10, 10000.05], [$this->other, 2, 105.10]]);
        $stock = StockMovement::count();
        $this->assertEquals(0, $this->preview()['eligible']);
        app(ConfirmImport::class)->handle($file, $this->owner);
        $data = app(ImportReviewRepository::class)->build($file->fresh());
        $this->assertEquals(1000.01, $data['customers'][0]['lines'][0]['discount']);
        $this->assertEqualsWithDelta(1010.52, $data['totals']['discount'], 0.001);
        $this->assertEqualsWithDelta(9094.63, $data['customers'][0]['net'], 0.001);
        $this->get('/imports/'.$file->id)->assertOk()->assertSee('9,094.63')->assertSee('10,105.15');
        $this->get('/imports/'.$file->id.'/customers/0')->assertOk()->assertSee('9,094.63');
        $this->get('/customers/distributor?period=2026-11')->assertOk()->assertSee('9,094.63')->assertSee('1,010.52');
        $csv = $this->get('/imports/'.$file->id.'/sales-export')->assertOk()->streamedContent();
        $rows = array_map('str_getcsv', array_filter(explode("\n", trim(substr($csv, 3)))));
        $total = array_pop($rows);
        $this->assertSame(1, substr_count(implode("\n", array_map(fn ($r) => implode(',', $r), $rows)), '9094.63'));
        $this->assertStringContainsString('9000.04', $csv);
        // The file's totals sit on the last row, as on the review page.
        $this->assertSame(['Total', '1 customer', '12'], [$total[0], $total[3], $total[6]]);
        $this->assertEqualsWithDelta(10105.15, (float) $total[8], 0.001);
        $this->assertEqualsWithDelta(1010.52, (float) $total[9], 0.001);
        $this->assertEqualsWithDelta(9094.63, (float) $total[10], 0.001);
        $csv = $this->get('/customers/export?period=2026-11&register=distributor')->assertOk()->streamedContent();
        $this->assertStringContainsString('9094.63', $csv);
        $this->assertEqualsWithDelta(10105.15, SaleLine::sum('value_tp'), 0.001);
        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('stock_movements', $stock);
    }

    public function test_direct_and_confirmed_sales_count_once_and_shipments_bonus_and_dummy_are_excluded(): void
    {
        $this->sell($this->product, 10);
        $this->sell($this->product, 50, 'invoice', 'd:'.$this->distributor->id);
        $this->post('/invoices/dummy', ['kind' => 'dummy', 'issued_on' => '2026-11-12', 'account' => 'c:'.$this->direct->id, 'action' => 'issue', 'lines' => [['product_id' => $this->product->id, 'units' => 999]]])->assertSessionHasNoErrors();
        $before = app(PayrollRepository::class)->month($this->period, $this->rep)[0]['incentive'];
        app(ConfirmImport::class)->handle($this->file([[$this->product, 430, 43000]]), $this->owner);
        $view = $this->preview();
        $this->assertEquals(440, $view['eligible']);
        $this->assertEquals(11000, $view['proposed']);
        $this->assertEquals($before, $view['current']);
        $this->assertEquals(430, $view['reps'][$this->rep]['reported']);
        $this->assertEquals(10, $view['reps'][$this->rep]['direct']);
        $this->get('/payroll/pack-preview?period=2026-11')->assertOk()->assertSee('11,000.00');
        $csv = $this->get('/payroll/pack-preview/export?period=2026-11')->assertOk()->streamedContent();
        $this->assertStringContainsString('10750', $csv);
        $this->assertEquals($before, app(PayrollRepository::class)->month($this->period, $this->rep)[0]['incentive']);
    }

    public function test_month_end_rates_zero_overrides_and_replacement_are_stable(): void
    {
        $this->post('/inventory/products/pack-default', ['effective_from' => '2026-11-20', 'amount' => 30])->assertSessionHasNoErrors();
        $this->other->rates()->update(['pack_incentive' => 0]);
        $this->sell($this->product, 2);
        $file = $this->file([[$this->product, 4, 400], [$this->other, 5, 500]]);
        app(ConfirmImport::class)->handle($file, $this->owner);
        $this->assertEquals(170, $this->preview()['proposed']);
        $this->product->rates()->update(['pack_incentive' => 9]);
        $this->assertEquals(170, $this->preview()['proposed']);
        $next = $this->file([[$this->product, 5, 500]]);
        app(ConfirmImport::class)->handle($next, $this->owner);
        $this->assertEquals(95, $this->preview()['proposed']);
        $this->assertEquals(1, $this->preview()['confirmed']);
        app(RevertImport::class)->handle($next->fresh(), $this->owner);
        $this->assertEquals(50, $this->preview()['proposed']);
        $this->assertDatabaseMissing('sale_lines', ['import_id' => $file->id]);
    }

    public function test_returns_hold_only_the_same_customer_and_product_and_cancelling_restores_eligibility(): void
    {
        $original = $this->sell($this->product, 10);
        $this->sell($this->other, 5);
        $return = $this->sell($this->product, 3, 'return');
        app(ConfirmImport::class)->handle($this->file([[$this->product, 2, 200]]), $this->owner);
        $view = $this->preview();
        $this->assertEquals(3, $view['returns']);
        $this->assertCount(2, $view['held']);
        $this->assertEquals(175, $view['proposed']);
        $this->post('/invoices/'.$return->id.'/cancel', ['reason' => 'Incorrect return'])->assertSessionHasNoErrors();
        $this->assertEquals(425, $this->preview()['proposed']);
        $this->post('/invoices/'.$original->id.'/cancel', ['reason' => 'Incorrect invoice'])->assertSessionHasNoErrors();
        $this->assertEquals(175, $this->preview()['proposed']);
    }

    public function test_file_return_reverses_discount_and_holds_product_but_net_quantities_are_counted_once(): void
    {
        $file = $this->file([[$this->product, 5, 500], [$this->product, -2, -200], [$this->other, 4, 400]]);
        app(ConfirmImport::class)->handle($file, $this->owner);
        $data = app(ImportReviewRepository::class)->build($file->fresh());
        $this->assertEquals(-20, $data['customers'][0]['lines'][1]['discount']);
        $this->assertEquals(630, $data['totals']['net']);
        $this->assertEquals(100, $this->preview()['proposed']);
        $this->assertCount(2, $this->preview()['held']);
        app(ConfirmImport::class)->handle($this->file([[$this->product, 3, 300], [$this->other, 4, 400]]), $this->owner);
        $this->assertEquals(175, $this->preview()['proposed']);
    }

    public function test_preview_estimates_legacy_prices_without_writing_back_and_keeps_missing_credit_on_hold(): void
    {
        app(ConfirmImport::class)->handle($this->file([[$this->product, 8, 800]]), $this->owner);
        SaleLine::query()->update(['pack_incentive' => null]);
        $this->assertEquals(1, $this->preview()['estimated']);
        $this->assertEquals(200, $this->preview()['proposed']);
        SaleLine::query()->update(['credited_rep_id' => null, 'rep_source' => 'review']);
        $this->assertEquals(0, $this->preview()['proposed']);
        $this->get('/payroll/pack-preview?period=2026-11&review=1')->assertOk()->assertSee('Rep changed during month');
        $this->assertNull(SaleLine::sole()->pack_incentive);
    }

    public function test_multiple_product_reps_keep_their_sale_credit_separate_from_the_collector_and_closed_payroll(): void
    {
        $second = MedicalRep::where('is_active', true)->where('id', '!=', $this->rep)->firstOrFail()->id;
        $this->put('/customers/'.$this->customer->id.'/products', [
            'starts_on' => '2026-11-01', 'changes' => [$this->other->id => $second],
        ])->assertSessionHasNoErrors();
        $this->sell($this->product, 10);
        app(ConfirmImport::class)->handle($this->file([[$this->product, 4, 400], [$this->other, 9, 900]]), $this->owner);
        $this->post('/ledger/payments', ['account' => 'c:'.$this->direct->id, 'amount' => 100, 'method' => 'cash', 'paid_on' => '2026-11-13',
            'collected_by' => User::factory()->role('salesman')->create()->id])->assertSessionHasNoErrors();
        $preview = $this->preview();
        $this->assertEquals(350, $preview['reps'][$this->rep]['proposed']);
        $this->assertEquals(225, $preview['reps'][$second]['proposed']);
        $this->get('/payroll/pack-preview?period=2026-11&rep='.$second)->assertOk()->assertSee('Prolif-D Tab')->assertDontSee('Gynofol Tab');
        try {
            $this->post('/months/2026-11/close', ['note' => 'Checked'])->assertSessionHasNoErrors();
            $snapshot = MonthLock::find($this->period)->payroll;
            $this->assertTrue($this->preview()['closed']);
            $this->assertEquals($preview['current'], $this->preview()['current']);
            $this->assertSame($snapshot, MonthLock::find($this->period)->fresh()->payroll);
        } finally {
            MonthLock::forget();
        }
    }

    public function test_scope_checks_protect_payroll_and_file_exports(): void
    {
        $file = $this->file([[$this->product, 10, 100]]);
        $other = Distributor::where('is_direct', false)->where('id', '!=', $this->distributor->id)->firstOrFail();
        $this->actingAs(User::factory()->role('accounts')->create(['distributor_ids' => [$other->id]]));
        $this->get('/imports/'.$file->id.'/sales-export')->assertForbidden();
        $this->get('/payroll/pack-preview')->assertForbidden();
        $this->get('/payroll/pack-preview/export')->assertForbidden();
    }
}
