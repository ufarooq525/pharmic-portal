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
use App\Modules\Payroll\Actions\SetPackIncentiveStart;
use App\Modules\Payroll\Repositories\IncentiveRepository;
use App\Modules\Payroll\Repositories\PayrollRepository;
use App\Modules\Sales\Support\MonthLock;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Monthly product targets for medical reps: set on the product's rates, shown on Rep performance and paid in payroll. */
class RepTargetsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Distributor $distributor;

    private Customer $direct;

    private Product $gyn;

    private Product $pro;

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
        $this->pro = Product::whereCode('PRO')->firstOrFail();
        $this->direct = app(SaveDirectCustomer::class)->handle(['name' => 'Direct store'], $this->rep->id);
        Customer::create(['name' => 'Test store', 'match_key' => '101', 'code' => '101', 'distributor_id' => $this->distributor->id,
            'first_seen' => '2026-11-01', 'last_seen' => '2026-11-01'])->medicalReps()->sync([$this->rep->id]);
    }

    protected function tearDown(): void
    {
        MonthLock::forget();
        parent::tearDown();
    }

    private function setTarget(Product $product, ?int $packs, ?float $amount, string $from = '2026-11-01'): void
    {
        $rate = $product->rates()->first()->only(['exfp_price', 'cost_price', 'trade_price', 'sales_tax_rate', 'withholding_tax_rate', 'incentive_rate', 'bonus_buy', 'bonus_free']);
        $this->post('/inventory/products/'.$product->id.'/rates', ['effective_from' => $from, 'target_packs' => $packs, 'target_amount' => $amount] + $rate)
            ->assertSessionHasNoErrors();
    }

    private function confirmFile(float $units): void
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

    private function targets(): array
    {
        return $this->get('/reports/performance?period=2026-11&rep='.$this->rep->id)->assertOk()->viewData('targets');
    }

    public function test_snapshot_batches_reps_and_matches_their_individual_payslips(): void
    {
        $month = CarbonImmutable::parse('2026-11-01');
        app(SetPackIncentiveStart::class)->handle($month);
        $this->setTarget($this->gyn, 3, 500);
        $this->confirmFile(3);
        $ids = MedicalRep::where('is_active', true)->orderBy('id')->pluck('id');
        $this->assertGreaterThanOrEqual(5, $ids->count());
        foreach ($ids->take(3) as $i => $id) {
            $this->post('/invoices', ['account' => 'd:'.$this->distributor->id, 'issued_on' => '2026-11-10',
                'kind' => 'invoice', 'medical_rep' => $id, 'action' => 'issue',
                'lines' => [['product_id' => $this->gyn->id, 'units' => $i + 1]]])->assertRedirect()->assertSessionHasNoErrors();
        }

        $payroll = app(PayrollRepository::class);
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $snapshot = $payroll->snapshot($month);
            $reads = collect(DB::getQueryLog())->pluck('query')->filter(fn ($sql) => str_starts_with(strtolower($sql), 'select'));
        } finally {
            DB::disableQueryLog();
        }
        $this->assertLessThanOrEqual(2, $reads->filter(fn ($sql) => str_contains($sql, 'payroll_adjustments'))->count());
        $this->assertLessThanOrEqual(4, $reads->filter(fn ($sql) => str_contains($sql, 'invoice_lines'))->count());
        foreach ($ids as $i => $id) {
            $lines = $snapshot['breakdown'][$id];
            $this->assertEquals(array_map(fn ($line) => (array) $line, $payroll->breakdown($month, $id)), $lines);
            if ($i < 3) {
                $this->assertEquals($i + 1, $lines[0]['products'][0]['units']);
            }
            $this->assertSame($i === 0, in_array('target', array_column($lines, 'basis'), true));
            $this->assertSame($i === 0, in_array('pack', array_column($lines, 'basis'), true));
        }
    }

    public function test_targets_are_dated_rates_and_a_row_saved_without_them_keeps_them(): void
    {
        $this->setTarget($this->gyn, 100, 5000);
        $saved = $this->gyn->fresh()->rateOn(now());
        $this->assertSame([100, 5000.0], [$saved->target_packs, $saved->target_amount]);

        // The quick row edit sends no target: a new rate from 15 Nov keeps 100 boxes / Rs 5,000.
        $rate = $this->gyn->rates()->first()->only(['exfp_price', 'cost_price', 'trade_price', 'sales_tax_rate', 'withholding_tax_rate', 'incentive_rate', 'bonus_buy', 'bonus_free']);
        $this->post('/inventory/products/'.$this->gyn->id.'/rates', ['effective_from' => '2026-11-15'] + $rate)->assertSessionHasNoErrors();
        $this->assertTrue($this->gyn->fresh()->rateOn(now())->hasTarget());
        $this->assertSame(100, $this->gyn->fresh()->rateOn(now())->target_packs);

        // Blank in the form clears it; one without the other is refused.
        $this->setTarget($this->gyn, null, null, '2026-11-16');
        $this->assertFalse($this->gyn->fresh()->rateOn(now())->hasTarget());
        $this->post('/inventory/products/'.$this->gyn->id.'/rates', ['effective_from' => '2026-11-17', 'target_packs' => 10] + $rate)->assertSessionHasErrors('target_amount');

        $this->get('/inventory/products?period=2026-11')->assertOk()->assertSee('Rep target / month');
    }

    public function test_direct_and_distributor_boxes_count_and_a_reached_target_pays_once_a_month(): void
    {
        $this->setTarget($this->gyn, 5, 500);
        $this->setTarget($this->pro, 10, 800);
        // 4 boxes + 3 bonus to a direct customer, and 3 boxes in the distributor's customer-wise file: 7 boxes count.
        $this->post('/invoices', ['account' => 'c:'.$this->direct->id, 'issued_on' => '2026-11-10', 'kind' => 'invoice', 'medical_rep' => $this->rep->id, 'action' => 'issue',
            'lines' => [['product_id' => $this->gyn->id, 'units' => 4, 'bonus' => 3]]])->assertSessionHasNoErrors();
        $this->confirmFile(3);

        $targets = $this->targets();
        $gyn = $targets['rows']->firstWhere('name', $this->gyn->name);
        $pro = $targets['rows']->firstWhere('name', $this->pro->name);
        $this->assertEquals([7, 1, 500], [$gyn['packs'], $gyn['reached'], $gyn['earned']]);   // 7 ≥ 5: earned once, not per 5 boxes
        $this->assertEquals([0, 0, 0], [$pro['packs'], $pro['reached'], $pro['earned']]);      // shown with 10 to go
        $this->assertEquals(500, $targets['earned']);
        $this->assertCount(2, $targets['rows']);   // only products with a target
        $this->get('/reports/performance?period=2026-11&rep='.$this->rep->id)
            ->assertSee('Monthly targets')->assertSee('Target bonus total')->assertSee('10 to go');

        // One box short of the target earns nothing.
        $this->setTarget($this->gyn, 8, 500, '2026-11-02');
        $this->assertEquals(0, $this->targets()['earned']);
    }

    public function test_payroll_and_the_payslip_pay_a_reached_target_on_top_of_the_incentive(): void
    {
        $this->setTarget($this->gyn, 5, 500);
        $this->setTarget($this->pro, 10, 800);
        $this->post('/invoices', ['account' => 'c:'.$this->direct->id, 'issued_on' => '2026-11-10', 'kind' => 'invoice', 'medical_rep' => $this->rep->id, 'action' => 'issue',
            'lines' => [['product_id' => $this->gyn->id, 'units' => 4, 'bonus' => 3]]])->assertSessionHasNoErrors();
        $this->confirmFile(3);
        $month = CarbonImmutable::parse('2026-11-01');

        // Payroll: incentive = invoice % + target bonus (no per-pack start month set).
        $row = app(PayrollRepository::class)->month($month, $this->rep->id)[0];
        $this->assertEquals(500, $row['target_incentive']);
        $this->assertEquals(0, $row['pack_incentive']);
        $this->assertEqualsWithDelta($row['percent_incentive'] + 500, $row['incentive'], 0.001);

        // Payslip: one line for the product reached, none for the one missed.
        $slip = collect(app(PayrollRepository::class)->breakdown($month, $this->rep->id))->where('basis', 'target')->values();
        $this->assertEquals([[$this->gyn->name, 7.0, 500.0]], $slip->map(fn ($b) => [$b->name, (float) $b->units, $b->incentive])->all());
        $this->get('/payroll/'.$this->rep->id.'/payslip?period=2026-11')->assertOk()
            ->assertSeeInOrder(['Incentive % by invoice account', 'Product targets reached', '7 packs sold · Target 5 packs']);

        // Home and reports add the same bonus, so their totals equal payroll.
        $this->assertEqualsWithDelta($row['incentive'], app(IncentiveRepository::class)->between($month, $month->endOfMonth(), ['rep' => $this->rep->id])->sum('incentive'), 0.001);
        $this->assertEqualsWithDelta(500, app(IncentiveRepository::class)->total($month)->target_incentive, 0.001);

        // One pack short: nothing.
        $this->setTarget($this->gyn, 8, 500, '2026-11-02');
        $this->assertEquals(0, app(PayrollRepository::class)->month($month, $this->rep->id)[0]['target_incentive']);
    }

    public function test_targets_need_the_pay_figures_and_a_single_rep(): void
    {
        $this->setTarget($this->gyn, 5, 500);
        $this->get('/reports/performance?period=2026-11')->assertOk()->assertViewHas('targets', null)->assertDontSee('Monthly targets');

        $role = Role::create(['name' => 'Sales only']);
        foreach (['dashboard.view', 'invoices.view', 'imports.view'] as $permission) {
            $role->permissionRows()->create(['permission' => $permission]);
        }
        $this->actingAs(User::factory()->withRole($role)->create());
        $this->get('/reports/performance?period=2026-11&rep='.$this->rep->id)->assertOk()->assertViewHas('targets', null)->assertDontSee('Monthly targets');
    }
}
