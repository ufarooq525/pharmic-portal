<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Actions\SaveDirectCustomer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Sales\Enums\ReportType;
use App\Modules\Sales\Repositories\DashboardRepository;
use App\Modules\Sales\Repositories\ReportRepository;
use App\Modules\Sales\Repositories\SalesOverviewRepository;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LotviaIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private array $draft;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-11-25 10:00:00');
        $this->actingAs(User::whereHas('role', fn ($q) => $q->where('is_owner', true))->firstOrFail());
        $this->draft = [
            'kind' => 'invoice', 'issued_on' => '2026-10-12', 'action' => 'issue',
            'medical_rep' => (string) MedicalRep::where('is_active', true)->firstOrFail()->id,
            'account' => 'd:'.Distributor::whereName('Irfan Enterprises')->firstOrFail()->id,
            'lines' => [['product_id' => Product::whereCode('GYN')->firstOrFail()->id,
                'units' => 3, 'bonus' => 2, 'bonus_price' => 13.25]],
        ];
    }

    public function test_each_workflow_starts_with_only_the_fields_needed(): void
    {
        $distributor = Distributor::where('name', 'Irfan Enterprises')->value('id');
        $this->get('/dashboard?period=2026-10&distributor='.$distributor)->assertOk()
            ->assertSee('Create an invoice')->assertSee('Check balances')->assertSee('Check stock')
            ->assertSee('Working month')->assertDontSee('id="d-period"', false)
            ->assertSee('0 of 7 files confirmed');
        $this->get('/imports?period=2026-10')->assertOk()
            ->assertSee('The report must cover October 2026')->assertDontSee('data-upload-month-select');
        $this->get('/inventory?period=2026-10&reorder=1')->assertOk()
            ->assertSee('Rosfer Sachet')->assertSee('data-receipt-mode')
            ->assertSee('name="lines[0][product_id]"', false)->assertDontSee('name="lines[1][product_id]"', false);
        $invoice = $this->get('/invoices?new=1&period=2026-10')->assertOk()
            ->assertSee('name="lines[0][product_id]"', false)
            ->assertDontSee('name="lines[1][product_id]"', false)->assertDontSee('value="issue"', false);
        $this->assertMatchesRegularExpression('/id="new-invoice"\s+open\s*>/', $invoice->getContent());
    }

    public function test_checking_the_figures_shows_the_review_without_issuing(): void
    {
        $this->post('/invoices', ['action' => 'preview'] + $this->draft)->assertSessionHas('invoice_preview');
        $this->assertDatabaseCount('invoices', 0);
        $this->get('/invoices?period=2026-10')->assertOk()
            ->assertSee('data-invoice-review', false)->assertSee('value="issue"', false);
    }

    public function test_server_previews_match_issued_documents_with_dated_rates_taxes_bonus_and_incentive(): void
    {
        $product = Product::findOrFail($this->draft['lines'][0]['product_id']);
        foreach (['2026-10-11' => 150, '2026-11-01' => 250] as $date => $price) {
            $rate = $product->rates()->firstOrFail()->replicate();
            $rate->fill(['effective_from' => $date, 'trade_price' => $price, 'exfp_price' => 100,
                'sales_tax_rate' => 5, 'withholding_tax_rate' => 1, 'incentive_rate' => 3])->save();
        }

        foreach (['invoice' => 1, 'return' => -1] as $kind => $sign) {
            $draft = ['kind' => $kind] + $this->draft;
            $count = Invoice::count();
            $quote = $this->postJson('/invoices/preview', $draft)->assertOk()->json('summary');
            $this->assertDatabaseCount('invoices', $count);
            $this->post('/invoices', $draft)->assertSessionHasNoErrors();
            $invoice = Invoice::latest('id')->firstOrFail();
            $line = $invoice->lines()->firstOrFail();
            $this->assertEquals(150, $line->rate);
            $this->assertEquals(13.25, $line->bonus_price);
            $this->assertEquals($sign * 9, $line->incentive);
            foreach (['value', 'sales_tax', 'withholding_tax', 'total', 'incentive'] as $key) {
                $this->assertNotEquals(0, $line->$key);
                $this->assertStringContainsString(fmt_rs($line->$key, 2), $quote, $key);
            }
        }
    }

    public function test_blank_rows_keep_validation_on_the_visible_row_and_transfers_have_a_separate_preview(): void
    {
        $lines = [[], $this->draft['lines'][0], ['product_id' => $this->draft['lines'][0]['product_id'], 'units' => 0]];
        $this->postJson('/invoices/preview', ['lines' => $lines] + $this->draft)
            ->assertUnprocessable()->assertJsonValidationErrors('lines.2.units')->assertSee('Line 3');
        $this->postJson('/invoices/transfer-out/preview', ['note' => 'Expired stock', 'kind' => 'transfer_out'] + $this->draft)
            ->assertOk()->assertSee('Issue transfer out')->assertDontSee('MR incentive');
        $this->assertDatabaseCount('invoices', 0);
        $this->actingAs(User::factory()->role('salesman')->create());
        $this->postJson('/invoices/transfer-out/preview', $this->draft)->assertForbidden();
    }

    public function test_home_starts_at_launch_and_matches_summary_after_returns_and_cancellation(): void
    {
        $this->travelTo('2026-10-25 10:00:00');
        // Home counts direct-customer invoices as sales (shipments to distributors are apart).
        $this->draft['account'] = 'c:'.SaveDirectCustomer::run(['name' => 'Home store'], null)->id;
        $this->get('/dashboard?period=2026-09')->assertOk()->assertSee('No sales')->assertSee('Create invoice');
        $this->post('/invoices', $this->draft)->assertSessionHasNoErrors();
        $first = Invoice::firstOrFail();
        $this->post('/invoices', ['kind' => 'return'] + $this->draft)->assertSessionHasNoErrors();
        $this->post('/invoices/'.$first->id.'/cancel', ['reason' => 'Incorrect order'])->assertSessionHasNoErrors();
        $month = CarbonImmutable::parse('2026-10-01');
        $summary = app(ReportRepository::class)->build(ReportType::Summary, $month, []);
        $net = $summary['totals']['value_tp'];
        $this->assertLessThan(0, $net);
        $dashboard = app(DashboardRepository::class);
        $this->assertSame([], $dashboard->invoiceMonths($month->subMonths(2), null));
        $this->assertCount(6, $dashboard->invoiceMonths($month->addMonths(7), null));
        $home = $this->get('/dashboard?period=2026-10')->assertOk()->assertSee('Direct invoices + distributor files, at net trade price')
            ->assertDontSee('Distributor-reported sales')->assertSee(fmt_rs($net, 2));
        $this->assertSame(['2026-09', '2026-10'], array_column($home->viewData('invoiceMonths'), 'month'));
        $this->assertEquals($net, $home->viewData('invoiceMonths')[1]['value']);
        $this->get('/sales?period=2026-10')->assertOk()->assertSee('Distributor customers')
            ->assertSee('Shipped to distributors')->assertViewHas('headline', fn ($h) => $h['by_distributors'] == 0 && $h['to_direct'] == $net && $h['sales'] == $net);
    }

    public function test_credit_notes_follow_the_issue_date_in_home_and_summary(): void
    {
        $this->draft['account'] = 'c:'.SaveDirectCustomer::run(['name' => 'Home store'], null)->id;
        $this->post('/invoices', $this->draft)->assertSessionHasNoErrors();
        $invoice = Invoice::firstOrFail();
        $this->post('/invoices/'.$invoice->id.'/cancel', ['reason' => 'Incorrect order'])->assertSessionHasNoErrors();

        $months = $this->get('/dashboard?period=2026-11')->assertOk()->viewData('invoiceMonths');
        $this->assertGreaterThan(0, $months[1]['value']);
        $this->assertEquals(-$months[1]['value'], $months[2]['value']);
        foreach ($months as $point) {
            $month = CarbonImmutable::parse($point['month'].'-01');
            $summary = app(ReportRepository::class)->build(ReportType::Summary, $month, []);
            $this->assertEquals($summary['totals']['value_tp'], $point['value']);
            // The Sales overview counts the credit note in the month it was issued too, so its total matches Home.
            $overview = app(SalesOverviewRepository::class)->totals($month, []);
            $this->assertEquals($point['value'], $overview['to_direct']);
            $this->assertEquals($point['value'], $overview['sales']);
        }
    }
}
