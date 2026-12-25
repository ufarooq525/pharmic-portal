<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Actions\SaveDirectCustomer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Sales\Enums\ReportType;
use App\Modules\Sales\Repositories\ReportRepository;
use App\Modules\Sales\Support\ReportRange;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProfitReportTest extends TestCase
{
    use RefreshDatabase;

    private Distributor $distributor;

    private Product $product;

    private Product $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-11-25 10:00:00');
        $this->actingAs(User::firstOrFail());
        $this->distributor = Distributor::whereName('Irfan Enterprises')->firstOrFail();
        $this->product = Product::whereCode('GYN')->firstOrFail();
        $this->other = Product::whereCode('PRO')->firstOrFail();
        $this->product->rates()->update(['trade_price' => 1190, 'exfp_price' => 890, 'cost_price' => 150]);
        $this->other->rates()->update(['trade_price' => 120, 'exfp_price' => 100, 'cost_price' => 80]);
    }

    private function issue(array $changes = []): Invoice
    {
        $this->post('/invoices', $changes + [
            'account' => 'd:'.$this->distributor->id, 'action' => 'issue', 'kind' => 'invoice', 'issued_on' => '2026-11-10',
            'medical_rep' => 'none', 'lines' => [['product_id' => $this->product->id, 'units' => 1]],
        ])->assertSessionHasNoErrors();

        return Invoice::latest('id')->firstOrFail();
    }

    private function report(array $filters = [], ReportType $type = ReportType::Profit): array
    {
        return app(ReportRepository::class)->build($type, CarbonImmutable::parse('2026-11-01'), $filters);
    }

    public function test_saved_prices_drive_profit_and_discount_bonus_and_tax_stay_separate(): void
    {
        $invoice = $this->issue(['discount_percent' => 10, 'lines' => [['product_id' => $this->product->id, 'units' => 1, 'bonus' => 2, 'bonus_price' => 50]]]);
        $this->product->rates()->update(['trade_price' => 42, 'exfp_price' => 30, 'cost_price' => 5]);
        $row = $this->report(['group' => 'items', 'channel' => 'distributor'])['rows'][0];
        foreach (['rate' => 1190, 'gross_tp' => 1290, 'discount' => 119, 'value_tp' => 1171, 'bonus_value' => 100, 'bonus_cost' => 300,
            'cost' => 150, 'value_exfp' => 890, 'profit' => 1021, 'per_pack' => 1021, 'margin' => 87.19, 'incentive' => 0, 'billed' => $invoice->total] as $key => $value) {
            $this->assertEqualsWithDelta($value, $row[$key], 0.001, $key);
        }
        $this->assertEqualsWithDelta($row['billed'], 1171 + $row['sales_tax'] + $row['withholding_tax'], 0.001);
    }

    public function test_sales_are_direct_invoices_and_shipments_to_distributors_are_a_channel_apart(): void
    {
        $this->issue();   // a shipment to the distributor: net TP 1190 − cost 150
        $direct = SaveDirectCustomer::run(['name' => 'Test Clinic'], null);
        $this->issue(['account' => 'c:'.$direct->id, 'lines' => [['product_id' => $this->other->id, 'units' => 2]]]);   // 240 − 160
        foreach (['product', 'account', 'month', 'items'] as $group) {
            $data = $this->report(['group' => $group]);
            $this->assertCount(1, $data['rows'], $group);
            $this->assertEquals(1040, $data['channels']['distributor']['profit']);
            $this->assertEquals(80, $data['channels']['direct']['profit']);
            $this->assertEquals(80, $data['totals']['profit']);          // sales: direct only (no files here)
            $this->assertEquals(33.33, $data['totals']['margin']);
            $this->assertEquals(240, $data['totals']['value_tp']);
            $shipped = $this->report(['group' => $group, 'channel' => 'distributor']);
            $this->assertEquals(1040, $shipped['totals']['profit']);
            $this->assertEquals(87.39, $shipped['totals']['margin']);
        }
        $this->assertEquals(80, $this->report(['channel' => 'direct'])['totals']['profit']);
        $this->assertEquals(0, $this->report(['product' => $this->product->id])['totals']['profit']);
        $this->assertEquals(1040, $this->report(['product' => $this->product->id, 'channel' => 'distributor'])['totals']['profit']);
        $this->assertEquals(80, $this->report(['account' => 'c:'.$direct->id])['totals']['profit']);
        $this->assertEquals(0, $this->report(['scope' => []])['totals']['units']);
        $this->actingAs(User::factory()->role('salesman')->create());
        $this->get('/reports/profit?period=2026-11')->assertForbidden();
        $this->get('/reports/profit/export?period=2026-11')->assertForbidden();
        $this->actingAs(User::factory()->role('accountant')->create(['distributor_ids' => [$this->distributor->id]]));
        $this->get('/reports/profit?period=2026-11&group=account&channel=distributor')->assertOk()->assertDontSee('Test Clinic')->assertViewHas('totals', fn ($t) => $t['profit'] == 1040);
        $csv = $this->get('/reports/profit/export?period=2026-11&group=items&channel=distributor')->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Test Clinic', $csv);
        $this->assertStringContainsString('Irfan Enterprises', $csv);
    }

    public function test_missing_cost_blanks_only_affected_profit_and_margin_including_csv(): void
    {
        $bad = $this->issue();
        $bad->lines()->update(['cost_price' => 0]);
        $this->issue()->lines()->update(['exfp_price' => 0]);
        $this->issue(['lines' => [['product_id' => $this->other->id, 'units' => 1]]]);
        $data = $this->report(['channel' => 'distributor']);
        $this->assertEquals(3, $data['totals']['units']);
        $this->assertEquals(2, $data['totals']['flagged']);
        $this->assertEquals(2500, $data['totals']['value_tp']);
        foreach ([$data['totals'], $data['channels']['distributor'], $data['rows'][0]] as $row) {
            $this->assertNull($row['profit']);
            $this->assertNull($row['margin']);
        }
        $this->assertEquals(40, $data['rows'][1]['profit']);
        $this->get('/reports/profit?period=2026-11&group=items&channel=distributor&print=1')->assertOk()->assertSee('Missing cost')->assertSee('Missing Ex-FP')->assertSee($bad->number);
        $csv = $this->get('/reports/profit/export?period=2026-11&group=items&channel=distributor')->assertOk()->streamedContent();
        $rows = array_map(fn ($line) => str_getcsv($line, ',', '"', ''), preg_split('/\R/', trim($csv)));
        $header = array_shift($rows);
        $this->assertCount(5, $rows);
        foreach ($rows as $i => $values) {
            $row = array_combine($header, $values);
            $this->assertSame('2026-11-30', $row['Through']);
            // Profit is net TP less cost: only a missing cost blanks it. A missing Ex-FP is still flagged for review.
            $this->assertSame([0 => '1040', 2 => '40'][$i] ?? '', $row['Gross profit (net TP − cost)']);
            $this->assertSame([0 => '87.39', 2 => '33.33'][$i] ?? '', $row['Margin %']);
        }
    }

    public function test_range_includes_entire_last_day_and_transfer_credit_never_reduces_sales(): void
    {
        $invoice = $this->issue();
        DB::table('invoices')->where('id', $invoice->id)->update(['issued_on' => '2026-11-30 23:59:59']);
        $this->travelTo('2026-12-01 09:00:00');
        $this->issue(['issued_on' => '2026-12-01']);
        $this->travelTo('2026-11-30 23:59:59');
        $this->post('/invoices/transfer-out', ['issued_on' => '2026-11-10', 'note' => 'Damaged in transit', 'action' => 'issue',
            'lines' => [['product_id' => $this->product->id, 'units' => 4]]])->assertSessionHasNoErrors();
        $transfer = Invoice::latest('id')->firstOrFail();
        $this->assertNull($transfer->distributor_id);
        $this->post("/invoices/{$transfer->id}/cancel", ['reason' => 'Wrong quantity'])->assertSessionHasNoErrors();
        foreach ([ReportType::Summary, ReportType::Sales, ReportType::Profit, ReportType::Invoices] as $type) {
            $totals = $this->report(['channel' => 'distributor'], $type)['totals'];
            $this->assertEquals(1190, $totals['value_tp'], $type->value);
        }
        $this->assertCount(1, $this->report(['group' => 'items', 'channel' => 'distributor'])['rows']);
    }

    public function test_reversals_and_returns_use_signed_amounts_and_no_margin_on_nonpositive_net_trade(): void
    {
        $sale = $this->issue();
        $this->post("/invoices/{$sale->id}/cancel", ['reason' => 'Wrong quantity'])->assertSessionHasNoErrors();
        $totals = $this->report(['channel' => 'distributor'])['totals'];
        $this->assertEquals(0, $totals['profit']);
        $this->assertNull($totals['margin']);
        $this->issue(['kind' => 'return']);
        $totals = $this->report(['channel' => 'distributor'])['totals'];
        $this->assertEquals(-1040, $totals['profit']);
        $this->assertNull($totals['margin']);
    }

    public function test_ytd_cutoffs_for_current_and_historical_months_and_go_live_notice(): void
    {
        $this->issue(['issued_on' => '2026-10-31']);
        $this->issue(['issued_on' => '2026-11-25']);
        $this->travelTo('2026-11-26 09:00:00');
        $this->issue(['issued_on' => '2026-11-26']);
        $this->travelTo('2026-11-25 16:00:00');
        $response = $this->get('/reports/profit?period=2026-11&range=ytd&group=month&channel=distributor')->assertOk()->assertSee('Partial history');
        $this->assertEquals(2, $response->viewData('totals')['units']);
        $this->assertSame('ytd-2026-01-01_2026-11-25', $response->viewData('range')->slug());
        foreach (['2026-11' => '2026-07-01_2026-11-25', '2026-10' => '2026-07-01_2026-10-31', '2026-02' => '2025-07-01_2026-02-28'] as $period => $dates) {
            $range = ReportRange::fromRequest(Request::create('/','GET',['range' => 'fytd']), CarbonImmutable::parse($period.'-01'));
            $this->assertSame('fytd-'.$dates,$range->slug());
        }
    }
}
