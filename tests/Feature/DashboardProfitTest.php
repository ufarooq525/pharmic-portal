<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Actions\SaveDirectCustomer;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Sales\Enums\ReportType;
use App\Modules\Sales\Repositories\ReportRepository;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardProfitTest extends TestCase
{
    use RefreshDatabase;

    private Distributor $distributor;

    private Product $product;

    private Customer $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-11-25');
        $this->actingAs(User::firstOrFail());
        $this->distributor = Distributor::whereName('Irfan Enterprises')->firstOrFail();
        $this->product = Product::whereCode('GYN')->firstOrFail();
        $this->product->rates()->update(['exfp_price' => 890, 'cost_price' => 150]);
        // Home counts direct-customer invoices (and distributor files) as sales; shipments to distributors are apart.
        $this->store = SaveDirectCustomer::run(['name' => 'Main store'], null);
    }

    private function issue(string $date, string $kind = 'invoice', ?string $account = null): Invoice
    {
        $this->post('/invoices', [
            'account' => $account ?? 'c:'.$this->store->id, 'action' => 'issue',
            'kind' => $kind, 'issued_on' => $date, 'medical_rep' => 'none',
            'lines' => [['product_id' => $this->product->id, 'units' => 2, 'bonus' => 1]],
        ])->assertSessionHasNoErrors();

        return Invoice::latest('id')->firstOrFail();
    }

    public function test_each_month_opens_the_matching_profit_report_and_respects_distributor_scope(): void
    {
        $this->issue('2026-10-31');
        $this->issue('2026-11-02', 'return');
        $this->product->rates()->update(['exfp_price' => 500, 'cost_price' => 200]);
        $this->issue('2026-11-22');
        $this->issue('2026-11-23', account: 'd:'.$this->distributor->id);   // a shipment: not in Home's sales
        $home = $this->get('/dashboard?period=2026-11')->assertOk()->assertSee('Monthly gross profit')
            ->assertSee('View profit report')->assertSee('-Rs 100.00');   // return −(834 − 300) + sale 834 − 400
        $months = $home->viewData('invoiceMonths');
        $this->assertNull($months[0]['profit']);
        foreach (array_slice($months, 1) as $point) {
            $report = app(ReportRepository::class)->build(ReportType::Profit, CarbonImmutable::parse($point['month'].'-01'), []);
            $this->assertEquals($report['totals']['profit'], $point['profit']);
            $this->assertEquals($report['totals']['margin'], $point['margin']);
            $home->assertSee(route('reports.show', ['type' => 'profit', 'period' => $point['month'], 'range' => 'month', 'group' => 'product']));
        }
        $this->actingAs(User::factory()->role('accountant')->create(['distributor_ids' => [$this->distributor->id]]));
        // Scoped to one distributor: no direct customers, so no sales; its shipment stays out.
        $this->get('/dashboard?period=2026-11')->assertOk()->assertDontSee('-Rs 100.00')->assertDontSee('Rs 434.00');
    }

    public function test_missing_prices_are_not_displayed_as_zero_and_prior_month_survives_empty_month(): void
    {
        $this->get('/dashboard?period=2026-08')->assertOk()->assertDontSee('Monthly gross profit');
        $this->get('/dashboard?period=2026-09')->assertOk()->assertSee('No sales');
        $this->issue('2026-10-10');
        $this->get('/dashboard?period=2026-11')->assertOk()->assertSee('Rs 534.00')->assertSee('No sales');
        $this->issue('2026-11-10')->lines()->update(['cost_price' => 0]);
        $home = $this->get('/dashboard?period=2026-11')->assertOk()->assertSee('Review prices')
            ->assertSee('Review invoice lines')->assertSee('Rs 534.00')
            ->assertSee(route('reports.show', ['type' => 'profit', 'period' => '2026-11', 'range' => 'month', 'group' => 'items']));
        $point = last($home->viewData('invoiceMonths'));
        $this->assertSame(1, $point['flagged']);
        $this->assertNull($point['profit']);
        $this->assertNull($point['margin']);
    }

    public function test_credit_note_reverses_in_its_own_month_and_a_real_zero_is_distinct(): void
    {
        $invoice = $this->issue('2026-10-10');
        $this->post('/invoices/'.$invoice->id.'/cancel', ['reason' => 'Wrong order'])->assertSessionHasNoErrors();
        $points = $this->get('/dashboard?period=2026-11')->assertOk()->viewData('invoiceMonths');
        // Net TP 2 × 417 = 834 less cost 2 × 150: profit 534, margin 64.03% of net TP.
        $this->assertEquals(-534, $points[2]['profit']);
        $this->assertEquals(64.03, $points[1]['margin']);
        $this->issue('2026-11-25');
        $point = last($this->get('/dashboard?period=2026-11')->assertOk()->viewData('invoiceMonths'));
        $this->assertSame(0.0, $point['profit']);
        $this->assertNull($point['margin']);
    }
}
