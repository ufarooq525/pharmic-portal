<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Actions\SaveDirectCustomer;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Imports\Actions\ConfirmImport;
use App\Modules\Imports\Enums\ImportStatus;
use App\Modules\Imports\Models\Import;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sales = direct invoices + distributor customer-wise files less 10%. Invoices to distributors are shown apart. */
class SalesTotalTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_and_sales_overview_count_direct_invoices_and_files_less_ten_percent_but_not_shipments(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-11-25 10:00:00');
        $this->actingAs($owner = User::firstOrFail());
        $distributor = Distributor::whereName('Irfan Enterprises')->firstOrFail();
        $rep = MedicalRep::where('is_active', true)->orderBy('id')->firstOrFail();
        $gyn = Product::whereCode('GYN')->firstOrFail();
        $gyn->rates()->update(['trade_price' => 100, 'exfp_price' => 80, 'cost_price' => 60, 'sales_tax_rate' => 0, 'withholding_tax_rate' => 0]);
        $direct = app(SaveDirectCustomer::class)->handle(['name' => 'Direct store'], $rep->id);
        Customer::create(['name' => 'Test store', 'match_key' => '101', 'code' => '101', 'distributor_id' => $distributor->id,
            'first_seen' => '2026-11-01', 'last_seen' => '2026-11-01']);

        foreach (['c:'.$direct->id => 4, 'd:'.$distributor->id => 30] as $account => $units) {
            $this->post('/invoices', ['account' => $account, 'issued_on' => '2026-11-10', 'kind' => 'invoice', 'medical_rep' => 'none', 'action' => 'issue',
                'lines' => [['product_id' => $gyn->id, 'units' => $units]]])->assertSessionHasNoErrors();
        }
        $file = Import::create([
            'distributor_id' => $distributor->id, 'period' => '2026-11-01', 'status' => ImportStatus::NeedsReview, 'layout' => 'lineitem',
            'original_name' => 'monthly.PDF', 'file_path' => 'imports/2026-11/month.pdf', 'distributor_in_file' => 'IRFAN ENTERPRISES',
            'period_from' => '2026-11-01', 'period_to' => '2026-11-30', 'file_units' => 10, 'file_value' => 1051.5, 'parsed_units' => 10, 'parsed_value' => 1051.5,
            'checks' => [['key' => 'totals', 'ok' => true, 'message' => 'ok']],
            'customers' => [['code' => '101', 'name' => 'Test store', 'area' => 'TIMERGARA']], 'uploaded_by' => $owner->id,
        ]);
        $file->rows()->create(['customer_code' => '101', 'customer_name' => 'Test store', 'area' => 'TIMERGARA',
            'trade_price' => 105.15, 'product_name' => $gyn->name, 'product_id' => $gyn->id, 'units' => 10, 'bonus' => 0, 'value' => 1051.5]);
        app(ConfirmImport::class)->handle($file, $owner);

        // Direct 400.00 + files 1,051.50 less 105.15 (946.35) = 1,346.35. The 3,000.00 shipment stays apart.
        $this->get('/dashboard?range=month&period=2026-11')->assertOk()
            ->assertSeeInOrder(['Company sales', 'Rs 1,346.35', 'Direct invoices + distributor files less 10%'])
            ->assertSeeInOrder(['Direct customers', '400.00', 'Distributor customers', '1,051.50', '105.15', '946.35', 'Sales total', '1,346.35'])
            ->assertSeeInOrder(['Shipped to distributors', 'Invoices to distributors', '3,000.00']);
        // Profit is net TP less cost: direct 400.00 − 240.00 = 160.00 (40%); files 946.35 − 600.00 = 346.35 (36.6%);
        // total 506.35 on 1,346.35 = 37.61%. The shipment's 3,000.00 − 1,800.00 = 1,200.00 is shown apart.
        $this->get('/dashboard?range=month&period=2026-11')->assertOk()
            ->assertSeeInOrder(['Gross profit', 'Rs 506.35', 'Margin 37.61%'])
            ->assertSeeInOrder(['Gross profit by channel', 'Direct customers', '400.00', '320.00', '240.00', '160.00', '40%',
                'Distributor customers', '946.35', '600.00', '346.35', '36.6%', 'Company total', '1,346.35', '840.00', '506.35', '37.61%',
                'Shipped to distributors', 'Invoices to distributors', '3,000.00', '2,400.00', '1,800.00', '1,200.00', '40%']);
        // Reports → Profit uses the same split. A product's direct and file sales become one row.
        $report = $this->get('/reports/profit?period=2026-11&range=month')->assertOk()->assertSee('Sales (direct + files)');
        $this->assertEquals([1346.35, 506.35], [$report->viewData('totals')['value_tp'], $report->viewData('totals')['profit']]);
        $this->assertEquals([1346.35, 14], [$report->viewData('rows')[0]['value_tp'], $report->viewData('rows')[0]['units']]);
        $this->get('/reports/profit?period=2026-11&range=month&group=items&channel=files')->assertOk()
            ->assertSee('monthly.PDF')->assertSee('Test store · Irfan Enterprises')->assertViewHas('totals', fn ($t) => $t['profit'] == 346.35);
        $this->get('/reports/profit?period=2026-11&range=month&group=rep&channel=distributor')->assertOk()
            ->assertViewHas('totals', fn ($t) => $t['value_tp'] == 3000 && $t['profit'] == 1200);
        $csv = $this->get('/reports/profit/export?period=2026-11&range=month')->assertOk()->streamedContent();
        $this->assertStringContainsString('Distributor customers subtotal', $csv);
        $this->assertStringContainsString('Shipped to distributors (not in sales total)', $csv);
        // The Summary report leads with the same sales total; its document table still lists every invoice (3,400 at TP).
        $this->get('/reports/summary?period=2026-11&range=month')->assertOk()
            ->assertSeeInOrder(['Sales total', 'Rs 1,346.35', 'Direct customers + distributor customers less 10%', 'Invoiced at trade price', 'Rs 3,400.00', 'incl. shipments to distributors'])
            ->assertSeeInOrder(['Net TP by channel', 'Direct customers', '400.00', 'Distributor customers', '946.35', 'Shipped to distributors (not in sales total)', '3,000.00']);
        $this->get('/sales?period=2026-11')->assertOk()
            ->assertSeeInOrder(['Sales total', 'Rs 1,346.35', 'Direct customers', 'Rs 400.00', 'Distributor customers', 'Rs 946.35', 'Shipped to distributors', 'Rs 3,000.00', 'Excluded from the sales total'])
            ->assertDontSee('Company invoice breakdown')->assertViewMissing('analytics');
    }

    public function test_sales_analysis_is_separate_and_keeps_the_working_month_and_filters(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::firstOrFail());
        $filters = ['period' => '2026-10', 'distributor' => Distributor::sendsFiles()->firstOrFail()->id,
            'product' => Product::firstOrFail()->id, 'rep' => MedicalRep::firstOrFail()->id];
        $this->get(route('workspace.sales', $filters))->assertOk()
            ->assertSee(route('sales.analysis', $filters))
            ->assertSee(route('sales.export', ['view' => 'distributors'] + $filters))
            ->assertSee('data-cards="1 3 5"', false);
        $direct = ['view' => 'direct'] + array_diff_key($filters, ['distributor' => true]);
        $this->get(route('sales.analysis', $filters))->assertOk()
            ->assertSee('Six-month invoice trend')->assertSee('Stock watch')
            ->assertSee(route('sales.index', $direct))
            ->assertSee(route('sales.index', ['view' => 'distributors'] + $filters))
            ->assertViewHas('analytics')->assertViewMissing('headline')->assertViewMissing('rows');
        $this->get(route('sales.index', $direct))->assertOk()
            ->assertSee(route('sales.export', $direct))
            ->assertDontSee('Company invoice breakdown')->assertDontSee('id="f-distributor"', false);
        $this->actingAs(User::factory()->role('accountant')->create(['distributor_ids' => [$filters['distributor']]]));
        $this->get('/sales/analysis?period=2026-10')->assertOk()
            ->assertViewHas('distributors', fn ($list) => $list->modelKeys() === [$filters['distributor']])
            ->assertViewHas('filters', fn ($values) => $values['scope'] === [$filters['distributor']]);
        $this->actingAs(User::factory()->role('salesman')->create());
        $this->get('/sales/analysis')->assertForbidden();
    }
}
