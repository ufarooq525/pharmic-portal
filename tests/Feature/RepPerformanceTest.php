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
use App\Modules\Payroll\Repositories\PackPreviewRepository;
use App\Modules\Sales\Models\SaleLine;
use App\Modules\Sales\Support\MonthLock;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RepPerformanceTest extends TestCase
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

    private function issue(int $units = 4, string $date = '2026-11-10', string $kind = 'invoice', ?string $account = null): Invoice
    {
        $this->post('/invoices', ['account' => $account ?? 'c:'.$this->direct->id, 'issued_on' => $date, 'kind' => $kind, 'medical_rep' => $this->rep, 'action' => 'issue',
            'discount_percent' => 10, 'lines' => [['product_id' => $this->product->id, 'units' => $units, 'bonus' => 1]]])->assertSessionHasNoErrors();

        return Invoice::latest('id')->firstOrFail();
    }

    private function page(string $params = '')
    {
        return $this->get('/reports/performance?period=2026-11'.$params)->assertOk();
    }

    public function test_only_credited_direct_and_confirmed_file_sales_are_included_and_preview_agrees(): void
    {
        $invoice = $this->issue();
        $this->issue(30, account: 'd:'.$this->distributor->id);
        $file = $this->file([[$this->product, 3, 105.15], [$this->other, 2, 200]]);
        $initial = $this->page();
        $this->assertEquals(4, $initial->viewData('totals')['units']);
        $this->assertSame('None', $initial->viewData('coverage')[$this->distributor->id]['last']);
        app(ConfirmImport::class)->handle($file, $this->owner);
        $page = $this->page('&range=fytd');
        $totals = $page->viewData('totals');
        $this->assertEquals(9, $totals['units']);
        $this->assertEquals(2, $totals['bought']);
        $this->assertEquals(2, $totals['assigned']);
        $this->assertEquals(274.63, $totals['reported']);
        $this->assertEquals($invoice->lines->first()->value, $totals['direct']);
        $this->assertEqualsWithDelta($totals['direct'] + 274.63, $totals['net'], 0.001);
        $this->assertEqualsWithDelta($totals['net'] + $totals['discount'], $totals['gross'], 0.001);
        $this->assertEquals(225, $totals['preview']);
        $this->assertEquals(app(PackPreviewRepository::class)->month($this->period)['proposed'], $totals['preview']);
        $this->assertCount(2, $page->viewData('products'));
        $coverage = $page->viewData('coverage')[$this->distributor->id];
        $this->assertSame('Nov 2026', $coverage['last']);
        $this->assertSame(['Sep 2026', 'Oct 2026'], $coverage['missing']->all());
        $page->assertSee('Partial history')->assertSee('25-11-2026');
    }

    public function test_shared_customers_are_distinct_and_product_only_assignments_are_visible_without_orders(): void
    {
        $second = MedicalRep::where('is_active', true)->where('id', '!=', $this->rep)->firstOrFail();
        $this->put('/customers/'.$this->direct->id.'/products', ['starts_on' => '2026-10-01', 'changes' => [$this->other->id => $second->id, $this->product->id => $this->rep]])->assertSessionHasNoErrors();
        $this->page('&rep='.$second->id)->assertSee('Direct store')->assertViewHas('totals', fn ($t) => $t['assigned'] === 1 && $t['bought'] === 0);
        $this->post('/invoices', ['account' => 'c:'.$this->direct->id, 'issued_on' => '2026-11-11', 'kind' => 'invoice', 'action' => 'issue',
            'lines' => [['product_id' => $this->product->id, 'units' => 5], ['product_id' => $this->other->id, 'units' => 3]]])->assertSessionHasNoErrors();
        $page = $this->page();
        $this->assertEquals(1, $page->viewData('totals')['bought']);
        $this->assertEquals(2, $page->viewData('totals')['assigned']);
        $team = $page->viewData('team');
        $this->assertEquals(2, $team->sum('bought'));
        $this->assertEquals(3, $team->sum('assigned'));
        $this->assertEquals(3, $team[$second->id]['units']);
        $this->assertEquals(5, $team[$this->rep]['units']);
        $this->assertEqualsWithDelta(Invoice::sole()->total, $team->sum('outstanding'), 0.001);
    }

    public function test_monthly_holds_are_isolated_and_cancelled_invoices_are_excluded(): void
    {
        $this->issue(2, '2026-10-31');
        $this->issue(4);
        $this->issue(4, '2026-11-14', 'return');
        $bad = $this->issue(10);
        $this->post('/invoices/'.$bad->id.'/cancel', ['reason' => 'Wrong quantity'])->assertSessionHasNoErrors();
        $month = $this->page()->viewData('totals');
        $this->assertEquals(0, $month['units']);
        $this->assertEquals(0, $month['bought']);
        $this->assertEquals(2, $month['held']);
        $this->assertEquals(0, $month['preview']);
        $ytd = $this->page('&range=ytd');
        $this->assertCount(2, $ytd->viewData('months'));
        $this->assertEquals(2, $ytd->viewData('totals')['units']);
        $this->assertEquals(1, $ytd->viewData('totals')['bought']);
        $this->assertEquals(50, $ytd->viewData('totals')['preview']);
    }

    public function test_unassigned_and_legacy_distributor_sales_do_not_follow_current_default(): void
    {
        app(ConfirmImport::class)->handle($this->file([[$this->product, 3, 300], [$this->other, 2, 200]]), $this->owner);
        SaleLine::where('product_id', $this->product->id)->update(['rep_source' => null, 'credited_rep_id' => null]);
        SaleLine::where('product_id', $this->other->id)->update(['rep_source' => 'review', 'credited_rep_id' => null]);
        $page = $this->page()->assertSee('No recorded rep')->assertSee('Rep changed during month');
        $this->assertEquals(450, $page->viewData('review')->sum('net'));
        $this->assertEquals(0, $page->viewData('totals')['net']);
        $this->assertEquals(0, $this->page('&rep='.$this->rep)->viewData('review')->count());
        $this->actingAs(User::factory()->role('medical_rep')->create(['medical_rep_id' => $this->rep]));
        $this->get('/my-territory?period=2026-11')->assertOk()->assertSee('Test store')->assertDontSee('450.00')->assertViewHas('totals', fn ($t) => $t['net'] == 0);
    }

    public function test_ledger_and_payroll_fields_follow_permissions_including_export_and_scoped_files(): void
    {
        $bill = $this->issue();
        $this->post('/ledger/payments', ['amount' => 20.15, 'method' => 'cash', 'account' => 'c:'.$this->direct->id, 'paid_on' => '2026-11-15'])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta($bill->total - 20.15, $this->page()->viewData('totals')['outstanding'], 0.001);
        $url = '/reports/performance/export?period=2026-11&range=ytd';
        $ownerCsv = $this->get($url)->assertOk()->streamedContent();
        $this->assertStringContainsString('Direct outstanding', $ownerCsv);
        $this->assertStringContainsString('Pack preview', $ownerCsv);
        $this->actingAs(User::factory()->role('data_entry')->create());
        $this->page()->assertDontSee('Direct outstanding')->assertDontSee('Pack preview');
        $staff = $this->get($url)->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Direct outstanding', $staff);
        $this->assertStringNotContainsString('Pack preview', $staff);
        $this->actingAs(User::factory()->role('accountant')->create(['distributor_ids' => [$this->distributor->id]]));
        $this->page('&rep='.$this->rep)->assertSee('Test store')->assertDontSee('Direct store')->assertDontSee('Direct outstanding')->assertDontSee('Pack preview')->assertDontSee('Hamdan Enterprises');
        $scoped = $this->get($url.'&rep='.$this->rep)->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Direct store', $scoped);
        $this->assertStringNotContainsString('Pack preview', $scoped);
        $this->assertStringNotContainsString('Direct outstanding', $scoped);
    }

    public function test_return_for_another_rep_still_holds_this_customers_matching_product_and_cannot_leak_the_other_rep(): void
    {
        $other = MedicalRep::where('is_active', true)->where('id', '!=', $this->rep)->firstOrFail();
        $this->issue(5);
        $this->post('/invoices', ['account' => 'c:'.$this->direct->id, 'kind' => 'return', 'issued_on' => '2026-11-18',
            'medical_rep' => $other->id, 'action' => 'issue', 'lines' => [['product_id' => $this->product->id, 'units' => 1]]])->assertSessionHasNoErrors();
        $page = $this->page('&rep='.$this->rep);
        $this->assertEquals(5, $page->viewData('totals')['units']);
        $this->assertEquals(1, $page->viewData('totals')['held']);
        $this->assertEquals(0, $page->viewData('totals')['preview']);
        $this->actingAs(User::factory()->role('medical_rep')->create(['medical_rep_id' => $this->rep]));
        $this->get('/my-territory?period=2026-11')->assertOk()->assertDontSee($other->name)
            ->assertViewHas('totals', fn ($t) => $t['units'] == 5 && $t['eligible'] == 0);
    }

    public function test_rep_cannot_switch_identity_or_access_staff_report_or_csv(): void
    {
        $second = MedicalRep::where('id', '!=', $this->rep)->firstOrFail();
        SaveDirectCustomer::run(['name' => 'Other private clinic'], $second->id);
        $this->issue();
        $this->actingAs(User::factory()->role('medical_rep')->create(['medical_rep_id' => $this->rep]));
        $this->get('/my-territory?period=2026-11&range=fytd&rep='.$second->id)->assertOk()->assertSee('My payslip')
            ->assertSee('Direct store')->assertDontSee('Other private clinic')->assertDontSee($second->name)
            ->assertDontSee('Pack preview')->assertDontSee('Direct outstanding')->assertDontSee('File coverage')
            ->assertViewHas('totals',fn ($t) => $t['units'] == 4 && ! isset($t['preview'],$t['outstanding']));
        $this->get('/reports/performance')->assertForbidden();
        $this->get('/reports/performance/export')->assertForbidden();
    }
}
