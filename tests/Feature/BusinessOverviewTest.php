<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Ledger\Models\Payment;
use App\Modules\Sales\Models\SaleLine;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BusinessOverviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-30 12:00:00');
        $this->seed();
        $this->seed(DemoSeeder::class);
        $this->actingAs(User::firstOrFail());
    }

    public function test_collections_exclude_claims_and_keep_the_collector_separate_from_the_operator(): void
    {
        $collector = User::factory()->create(['name' => 'Cash runner']);
        Payment::where('amount', 50000)->update(['collected_by' => $collector->id]);
        $home = $this->get('/dashboard?period=2026-11')->assertOk()->assertSee('Cash runner')->assertSee('Present overview');
        $data = $home->viewData('business');
        $this->assertEquals(80000, $data['collected']);
        $this->assertEquals(1650, $data['discountClaims']);
        $this->assertEquals(50000, $data['collectors']->firstWhere('name', 'Cash runner')->amount);

        $this->actingAs(User::factory()->role('data_entry')->create());
        $this->get('/dashboard?period=2026-11&present=1')->assertOk()->assertDontSee('Cash runner')
            ->assertViewHas('business', fn ($b) => $b['collectors']->isEmpty() && $b['debtors']->isEmpty());
    }

    public function test_company_profit_and_rep_sales_reconcile_to_separate_reports(): void
    {
        $file = SaleLine::whereNotNull('import_id')->firstOrFail();
        $file->update(['credited_rep_id' => MedicalRep::firstOrFail()->id]);
        $page = $this->get('/dashboard?period=2026-11&present=1')->assertOk()
            ->assertSee('From stock to payment')->assertSee('Print / PDF')->assertDontSee('id="sidebar"', false);
        $data = $page->viewData('business');
        $profit = $this->get('/reports/profit?period=2026-11&range=month&group=items')->assertOk()->viewData('totals');
        foreach (['value_tp', 'cost', 'value_exfp', 'profit', 'margin'] as $key) {
            $this->assertEquals($profit[$key], $data['sales'][$key]);
        }
        $this->assertEqualsWithDelta($file->value_tp * .9, $data['credited']['reported'], .01);
        // Sales are direct invoices plus the files less 10%; shipments to distributors are a channel apart.
        $this->assertEqualsWithDelta($data['channels']['direct']['value_tp'] + $data['channels']['files']['value_tp'], $data['sales']['value_tp'], .001);
        $this->assertArrayHasKey('distributor', $data['channels']);
        $this->assertEquals($data['channels']['direct']['value_tp'] + $data['credited']['reported'], $data['credited']['net']);
        $this->assertSame(2, $data['credited']['bought']);
    }

    public function test_midmonth_ytd_uses_the_cutoff_for_cash_stock_and_complete_files(): void
    {
        SaleLine::whereNotNull('import_id')->update(['credited_rep_id' => MedicalRep::firstOrFail()->id]);
        $this->travelTo('2026-11-21 12:00:00');
        $url = '/dashboard?period=2026-11&range=';
        $full = $this->get($url.'month')->assertOk()->viewData('business');
        $this->assertGreaterThan(0, $full['credited']['reported']);
        foreach (['fytd', 'ytd'] as $range) {
            $b = $this->get($url.$range)->assertOk()->assertSee('Incomplete history')->assertSee('Partial month')->viewData('business');
            $this->assertEquals(50000, $b['collected']);
            $this->assertEquals(0, $b['discountClaims']);
            $this->assertEquals(0, $b['credited']['reported']);
            $this->assertEquals($full['packs'] + 1, $b['packs']); // Later return of five and transfer out of six.
            $this->assertNotEquals($b['value'], $full['value']);
            $detail = $this->get('/reports/performance?period=2026-11&whole_files=1&range='.$range)->assertOk();
            $this->assertEquals($detail->viewData('totals')['net'], $b['credited']['net']);
        }
    }

    public function test_scoped_advance_does_not_offset_other_accounts_and_future_receipts_are_ignored(): void
    {
        $this->travelTo('2026-12-03');
        $id = Distributor::whereName('Hamdan Enterprises')->firstOrFail()->id;
        $url = '/dashboard?period=2026-11&present=1';
        $before = $this->get($url)->assertOk()->viewData('business');
        $this->post('/ledger/payments', ['account' => 'd:'.$id, 'amount' => 300000, 'method' => 'cash', 'paid_on' => '2026-11-24'])->assertSessionHasNoErrors();
        $this->post('/ledger/payments', ['account' => 'd:'.$id, 'amount' => 900, 'method' => 'cash', 'paid_on' => '2026-12-02'])->assertSessionHasNoErrors();
        $after = $this->get($url)->assertOk()->viewData('business');
        $this->assertGreaterThan(0, $after['advances']);
        $this->assertEqualsWithDelta($before['outstanding'] - $before['advances'] - 300000, $after['outstanding'] - $after['advances'], .001);
        $this->actingAs(User::factory()->role('accountant')->create(['distributor_ids' => [$id]]));
        $scoped = $this->get($url)->assertOk()->assertDontSee('Monal Enterprises')->viewData('business');
        $this->assertEquals(350000, $scoped['collected']);
        $this->assertEquals(0, $scoped['outstanding']);
        $this->assertGreaterThan(0, $scoped['advances']);
        $this->assertArrayNotHasKey('direct', $scoped['channels']);
    }
}
