<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Ledger\Repositories\LedgerRepository;
use App\Modules\Sales\Enums\ReportType;
use App\Modules\Sales\Models\StockMovement;
use App\Modules\Sales\Repositories\ReportRepository;
use App\Modules\Sales\Support\ReportRange;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

/** Reports: what (the tab), when (a range) and for whom (customer, product, medical rep). */
class ReportsTest extends TestCase
{
    use RefreshDatabase;

    private int $hamdan;

    private int $monal;

    private int $gyn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-11-25 10:00:00');
        $this->hamdan = Distributor::where('name', 'Hamdan Enterprises')->value('id');
        $this->monal = Distributor::where('name', 'Monal Enterprises')->value('id');
        $this->gyn = Product::where('code', 'GYN')->value('id');
        $this->actingAs(User::whereHas('role', fn ($q) => $q->where('is_owner', true))->firstOrFail());

        // Three invoices over two months and one return.
        $this->invoice($this->hamdan, '2026-10-05', 10);
        $this->invoice($this->hamdan, '2026-11-03', 20);
        $this->invoice($this->monal, '2026-11-15', 5);
        $this->post('/invoices', ['account' => 'd:'.$this->hamdan, 'kind' => 'return', 'issued_on' => '2026-11-20', 'medical_rep' => 'none', 'action' => 'issue',
            'lines' => [['product_id' => $this->gyn, 'units' => 2]]])->assertSessionHasNoErrors();
    }

    private function invoice(int $distributor, string $date, int $units): void
    {
        $this->post('/invoices', ['account' => 'd:'.$distributor, 'kind' => 'invoice', 'issued_on' => $date, 'medical_rep' => 'none', 'action' => 'issue',
            'lines' => [['product_id' => $this->gyn, 'units' => $units, 'bonus' => 0]]])->assertSessionHasNoErrors();
    }

    private function range(array $query): ReportRange
    {
        return ReportRange::fromRequest(Request::create('/', 'GET', $query), CarbonImmutable::parse('2026-11-01'));
    }

    public function test_ranges_are_counted_from_the_working_month(): void
    {
        $this->assertSame('November 2026', $this->range([])->label());
        $this->assertSame('October 2026', $this->range(['range' => 'last'])->label());
        $this->assertSame('Oct–Dec 2026', $this->range(['range' => 'quarter'])->label());
        $this->assertSame('2026', $this->range(['range' => 'year'])->label());
        $this->assertSame('Jul 2026 – Jun 2027', $this->range(['range' => 'fy'])->label());
        $this->assertSame('1 Nov – 10 Nov 2026', $this->range(['range' => 'custom', 'from' => '2026-11-10', 'to' => '2026-11-01'])->label(), 'dates the wrong way round are swapped');
    }

    public function test_totals_agree_across_reports_and_follow_the_dates_and_customer(): void
    {
        $build = fn (ReportType $t, array $q, array $f = []) => app(ReportRepository::class)->build($t, $this->range($q), $f);

        $year = $build(ReportType::Summary, ['range' => 'year']);
        $this->assertEqualsWithDelta(33, $year['totals']['units'], 0.001);   // 10 + 20 + 5 − 2
        foreach ([ReportType::Sales, ReportType::Accounts, ReportType::Months, ReportType::Invoices, ReportType::Taxes, ReportType::Incentive] as $t) {
            $this->assertEqualsWithDelta($year['totals']['value_tp'], $build($t, ['range' => 'year'])['totals']['value_tp'], 0.01, $t->value);
        }

        $this->assertEqualsWithDelta(23, $build(ReportType::Summary, [])['totals']['units'], 0.001, 'November only');
        $this->assertEqualsWithDelta(20, $build(ReportType::Summary, ['range' => 'custom', 'from' => '2026-11-01', 'to' => '2026-11-10'])['totals']['units'], 0.001);
        $this->assertEqualsWithDelta(28, $build(ReportType::Summary, ['range' => 'year'], ['account' => 'd:'.$this->hamdan])['totals']['units'], 0.001, 'Hamdan only');
        $this->assertCount(2, $build(ReportType::Months, ['range' => 'year'])['rows']);
        $this->assertCount(4, $build(ReportType::Invoices, ['range' => 'year'])['rows']);
    }

    public function test_money_owed_matches_the_ledger_and_stock_matches_the_movements(): void
    {
        $build = fn (ReportType $t) => app(ReportRepository::class)->build($t, $this->range(['range' => 'year']), []);

        $this->assertEqualsWithDelta(app(LedgerRepository::class)->balances()->sum(), $build(ReportType::Aging)['totals']['due'], 0.01);
        $this->assertEqualsWithDelta((float) StockMovement::sum('units'), $build(ReportType::Stock)['totals']['closing'], 0.001);
    }

    public function test_every_report_opens_prints_and_exports(): void
    {
        foreach (ReportType::groups() as $types) {
            foreach ($types as $t) {
                $this->get("/reports/{$t->value}?period=2026-11&range=year")->assertOk()->assertSee($t->label());
            }
        }
        $this->get('/reports?period=2026-11&range=year')->assertOk()->assertSee('Sales summary')->assertSee('Payments and claims received');
        $this->get('/reports/sales/export?period=2026-11&range=year')->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename=pharmic-sales-2026.csv');
    }

    public function test_the_last_choices_come_back_and_reports_from_other_pages_need_their_permission(): void
    {
        $this->withCookie('report_choices', json_encode(['range' => 'year', 'account' => 'd:'.$this->hamdan]))
            ->get('/reports/accounts')->assertRedirect(route('reports.show', ['type' => 'accounts', 'range' => 'year', 'account' => 'd:'.$this->hamdan]));

        $dataEntry = User::factory()->role('data_entry')->create();   // reports and stock, but not the ledger
        $this->actingAs($dataEntry)->get('/reports/stock?range=year')->assertOk()->assertDontSee('Money owed by age');
        $this->actingAs($dataEntry)->get('/reports/aging?range=year')->assertForbidden();
    }
}
