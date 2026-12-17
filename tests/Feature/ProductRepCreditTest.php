<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Actions\SaveDirectCustomer;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Distribution\Repositories\MedicalRepRepository;
use App\Modules\Imports\Actions\ConfirmImport;
use App\Modules\Imports\Enums\ImportStatus;
use App\Modules\Imports\Models\Import;
use App\Modules\Ledger\Models\Payment;
use App\Modules\Payroll\Repositories\IncentiveRepository;
use App\Modules\Payroll\Repositories\PayrollRepository;
use App\Modules\Sales\Enums\ReportType;
use App\Modules\Sales\Models\SaleLine;
use App\Modules\Sales\Repositories\ReportRepository;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductRepCreditTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private User $owner;

    private array $reps;

    private array $products;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-10-25 10:00:00');
        $this->actingAs($this->owner = User::firstOrFail());
        $this->products = Product::orderBy('id')->pluck('id')->all();
        $this->reps = MedicalRep::where('is_active', true)->orderBy('id')->limit(3)->pluck('id')->all();
        $this->customer = app(SaveDirectCustomer::class)->handle(['name' => 'Split Pharmacy'], $this->reps[0]);
    }

    private function assign(array $changes, string $date = '2026-10-01', ?Customer $customer = null): void
    {
        $this->put('/customers/'.($customer ?? $this->customer)->id.'/products', ['starts_on' => $date, 'changes' => $changes])
            ->assertRedirect()->assertSessionHasNoErrors();
    }

    private function draft(): array
    {
        return ['account' => 'c:'.$this->customer->id, 'kind' => 'invoice', 'issued_on' => '2026-10-12', 'action' => 'issue',
            'lines' => array_map(fn ($id) => ['product_id' => $id, 'units' => 2, 'bonus' => 1], $this->products)];
    }

    public function test_twelve_products_three_reps_and_a_separate_collector_then_cancel(): void
    {
        $month = CarbonImmutable::parse('2026-10-01');
        $this->assertCount(12, $this->products);
        $changes = [];
        foreach (array_chunk($this->products, 4) as $index => $group) {
            $changes += array_fill_keys($group, $this->reps[$index]);
        }
        $this->assign($changes);
        $this->get('/customers/'.$this->customer->id.'/products')->assertOk()->assertSee('Split Pharmacy');
        $draft = $this->draft() + ['medical_rep' => $this->reps[2]];
        $preview = $this->postJson('/invoices/preview', $draft)->assertOk();
        foreach (MedicalRep::findMany($this->reps) as $rep) {
            $this->assertStringContainsString($rep->name, $preview->json('breakdown'));
        }
        $this->post('/invoices', $draft)->assertSessionHasNoErrors();
        $invoice = Invoice::sole();
        $this->assertSame($changes, $invoice->lines->pluck('credited_rep_id', 'product_id')->all());
        $this->assertSame($changes, SaleLine::orderBy('id')->pluck('credited_rep_id', 'product_id')->all());
        $credits = app(IncentiveRepository::class);
        $earned = $credits->byRep($month);
        $this->assertCount(3, $earned);
        $this->assertStringContainsString('Sales credit', $preview->json('summary'));
        foreach ($this->reps as $rep) {
            $this->assertEquals(1, app(MedicalRepRepository::class)->customerCounts()[$rep]);
        }
        foreach ($this->reps as $id) {
            $this->assertEquals(8, $earned[$id]->units);
            $this->assertEqualsWithDelta($invoice->lines->where('credited_rep_id', $id)->sum('incentive'), $earned[$id]->incentive, 0.001);
            $this->assertEquals(8, $credits->total($month, ['rep' => $id])->units);
            $this->assertEquals(8, app(PayrollRepository::class)->territoryCustomers($month, $id)->sole()->units);
        }
        $this->get('/invoices/'.$invoice->id.'/print')->assertOk()->assertSee(MedicalRep::find($this->reps[1])->name);
        $this->get('/reports/incentive?period=2026-10')->assertOk();
        $reports = app(ReportRepository::class);
        $table = $reports->build(ReportType::Incentive, $month, []);
        $this->assertEquals(1, $table['totals']['invoices']);
        $this->assertEquals(24, $table['totals']['units']);
        $this->assertCount(1, $reports->build(ReportType::Invoices, $month, [])['rows']);
        $this->get('/customers/direct?period=2026-10&rep='.$this->reps[1])->assertOk()
            ->assertViewHas('totals', fn ($totals) => (float) $totals->units === 8.0)
            ->assertViewHas('customers', fn ($rows) => (float) $rows->first()->month_units === 8.0);
        $collector = User::factory()->role('salesman')->create(['name' => 'Receipt Collector']);
        $payment = ['account' => $draft['account'], 'amount' => 600, 'method' => 'cash', 'paid_on' => '2026-10-13'];
        $this->post('/ledger/payments', $payment + ['collected_by' => $collector->id])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('payments', ['recorded_by' => $this->owner->id, 'collected_by' => $collector->id, 'amount' => 600]);
        $this->get('/ledger?period=2026-10&account='.$draft['account'])->assertOk()->assertSee('Collected by Receipt Collector')->assertSee('Entered by Owner');
        $this->assign(array_fill_keys($this->products, $this->reps[0]));
        $this->assertEquals($earned, $credits->byRep($month));
        $this->post('/invoices/'.$invoice->id.'/cancel', ['reason' => 'Incorrect sale'])->assertSessionHasNoErrors();
        $this->assertSame($changes, Invoice::latest('id')->first()->lines->pluck('credited_rep_id', 'product_id')->all());
        foreach ($credits->byRep($month) as $rep) {
            $this->assertEqualsWithDelta(0, $rep->incentive, 0.001);
        }
    }

    public function test_dates_fallback_explicit_none_and_unassigned_are_distinct(): void
    {
        [$one, $two, $three] = $this->products;
        [$a, $b, $c] = $this->reps;
        $this->assign([$one => $b, $two => $b]);
        $this->assign([$one => $c, $two => 'default'], '2026-10-12');
        $this->assign([$one => $a], '2026-10-13');
        $this->post('/invoices', $this->draft() + ['medical_rep' => 'auto'])->assertSessionHasNoErrors();
        $this->assertSame([$c, $a, $a], Invoice::sole()->lines->take(3)->pluck('credited_rep_id')->all());
        $this->post('/invoices', $this->draft() + ['medical_rep' => $b])->assertSessionHasNoErrors();
        $this->assertSame([$c, $b, $b], Invoice::latest('id')->first()->lines->take(3)->pluck('credited_rep_id')->all());
        $this->post('/invoices', $this->draft() + ['medical_rep' => 'none'])->assertSessionHasNoErrors();
        $this->assertSame(12, Invoice::latest('id')->first()->lines->whereNull('credited_rep_id')->count());
        $this->customer->medicalReps()->detach();
        $this->post('/invoices', $this->draft())->assertSessionHasNoErrors();
        $this->assertSame(11, Invoice::latest('id')->first()->lines->where('rep_source', 'unassigned')->count());
    }

    public function test_monthly_file_keeps_sales_and_only_flags_changed_product(): void
    {
        $distributor = Distributor::where('name', 'Irfan Enterprises')->firstOrFail();
        $customer = Customer::create(['name' => 'Test store', 'match_key' => '101', 'code' => '101', 'distributor_id' => $distributor->id, 'first_seen' => '2026-10-01', 'last_seen' => '2026-10-01']);
        [$one, $two] = $this->products;
        $this->assign([$one => $this->reps[0], $two => $this->reps[1]], customer: $customer);
        $this->assign([$one => $this->reps[2]], '2026-10-12', $customer);
        $import = Import::create([
            'distributor_id' => $distributor->id, 'period' => '2026-10-01', 'status' => ImportStatus::NeedsReview, 'layout' => 'lineitem',
            'original_name' => 'month.PDF', 'file_path' => 'imports/2026-10/month.pdf', 'distributor_in_file' => 'IRFAN ENTERPRISES',
            'period_from' => '2026-10-01', 'period_to' => '2026-10-31', 'file_units' => 20, 'file_value' => 8340, 'parsed_units' => 20, 'parsed_value' => 8340,
            'checks' => [['key' => 'totals', 'ok' => true, 'message' => 'ok']],
            'customers' => [['code' => '101', 'name' => 'Test store', 'area' => 'TIMERGARA']], 'uploaded_by' => $this->owner->id,
        ]);
        foreach ([$one, $two] as $id) {
            $import->rows()->create(['customer_code' => '101', 'customer_name' => 'Test store', 'area' => 'TIMERGARA', 'trade_price' => 417,
                'product_name' => Product::find($id)->name, 'product_id' => $id, 'units' => 10, 'bonus' => 2, 'value' => 4170]);
        }
        app(ConfirmImport::class)->handle($import, $this->owner);
        $this->assertDatabaseHas('sale_lines', ['product_id' => $one, 'credited_rep_id' => null, 'rep_source' => 'review']);
        $this->assertDatabaseHas('sale_lines', ['product_id' => $two, 'credited_rep_id' => $this->reps[1], 'rep_source' => 'product']);
        $this->assertEquals(8340, SaleLine::sum('value_tp'));
        $this->get('/imports/'.$import->id.'?view=lines')->assertOk()->assertSee('Rep changed during the month');
        $this->assertEmpty(app(IncentiveRepository::class)->byRep(CarbonImmutable::parse('2026-10-01')));
    }

    public function test_scope_inactive_users_claims_and_invalid_assignments(): void
    {
        $path = '/customers/'.$this->customer->id.'/products';
        $data = ['starts_on' => '2026-10-01', 'changes' => [$this->products[0] => $this->reps[1]]];
        $this->put($path, ['changes' => [999999 => $this->reps[0]]] + $data)->assertSessionHasErrors('changes');
        $staff = User::factory()->role('salesman')->create(['distributor_ids' => [Distributor::where('is_direct', false)->first()->id]]);
        $this->actingAs($staff)->get($path)->assertForbidden();
        $this->put($path, $data)->assertForbidden();
        $this->assertDatabaseCount('customer_product_reps', 0);
        $this->actingAs($this->owner);
        $staff->update(['is_active' => false]);
        $receipt = ['account' => 'c:'.$this->customer->id, 'amount' => 500, 'method' => 'cash', 'paid_on' => '2026-10-12'];
        $this->post('/ledger/payments', ['collected_by' => $staff->id] + $receipt)->assertSessionHasErrors('collected_by');
        $this->post('/ledger/payments', ['type' => 'discount_claim', 'collected_by' => $this->owner->id] + $receipt);
        $this->assertNull(Payment::sole()->collected_by);
    }
}
