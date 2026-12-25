<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Actions\SaveDirectCustomer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Models\MedicalRep;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfitBreakdownTest extends TestCase
{
    use RefreshDatabase;

    public function test_profit_follows_saved_line_credit_across_filters_drill_down_exports_and_reversals(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-11-25 10:00:00');
        $this->actingAs(User::firstOrFail());
        $dist = Distributor::whereName('Irfan Enterprises')->firstOrFail();
        $clinic = SaveDirectCustomer::run(['name' => 'Demo Clinic'], null);
        [$first, $second] = MedicalRep::where('is_active', true)->limit(2)->get();
        $a = Product::whereCode('GYN')->firstOrFail();
        $b = Product::whereCode('PRO')->firstOrFail();
        foreach ([$a, $b] as $product) {
            $product->rates()->update(['trade_price' => 120, 'exfp_price' => 100, 'cost_price' => 80]);
        }
        $sale = ['action' => 'issue', 'kind' => 'invoice', 'issued_on' => '2026-11-10'];
        $this->post('/invoices', $sale + ['account' => 'c:'.$clinic->id, 'medical_rep' => $first->id,
            'lines' => [['product_id' => $a->id, 'units' => 2], ['product_id' => $b->id, 'units' => 3]]])->assertSessionHasNoErrors();
        $invoice = Invoice::latest('id')->firstOrFail();
        // Simulate a legacy line beside a product-specific credit on the same invoice.
        $invoice->lines()->where('product_id', $a->id)->update(['rep_source' => null, 'credited_rep_id' => null]);
        $invoice->lines()->where('product_id', $b->id)->update(['rep_source' => 'product', 'credited_rep_id' => $second->id]);
        $this->post('/invoices', $sale + ['account' => 'd:'.$dist->id, 'medical_rep' => 'none',
            'lines' => [['product_id' => $a->id, 'units' => 1]]])->assertSessionHasNoErrors();

        $url = '/reports/profit?range=month&period=2026-11';
        // Net TP 120 less cost 80 per pack. Sales are the direct invoice; the shipment to the distributor is apart.
        $page = $this->get($url.'&group=rep')->assertOk()->assertSee('Medical reps');
        $rows = $page->viewData('rows')->getCollection()->keyBy('rep_id');
        $this->assertEquals(80, $rows[$first->id]['profit']);
        $this->assertEquals(120, $rows[$second->id]['profit']);
        $this->assertArrayNotHasKey('', $rows->all());
        $this->assertEquals(200, $page->viewData('totals')['profit']);
        $this->assertEquals(600, $page->viewData('totals')['value_tp']);
        $shipped = $this->get($url.'&group=rep&channel=distributor')->assertOk()->assertSee('No medical rep');
        $this->assertEquals(40, $shipped->viewData('totals')['profit']);
        $this->get($url.'&group=account&channel=distributor&account=d:'.$dist->id)
            ->assertOk()->assertViewHas('totals', fn ($row) => $row['profit'] == 40);
        $this->get($url.'&group=items&rep=0&channel=distributor')->assertOk()->assertDontSee($invoice->number)
            ->assertViewHas('totals', fn ($row) => $row['profit'] == 40);
        $this->get($url."&group=items&channel=direct&account=c:{$clinic->id}&product={$b->id}&rep={$second->id}")
            ->assertOk()->assertSee($invoice->number)->assertViewHas('totals', fn ($row) => $row['profit'] == 120);
        $csv = $this->get('/reports/profit/export?period=2026-11&group=rep')->assertOk()->streamedContent();
        foreach ([$first->name, $second->name, 'Direct customers subtotal', 'Shipped to distributors (not in sales total)'] as $name) {
            $this->assertStringContainsString($name, $csv);
        }
        $this->assertStringContainsString('No medical rep', $this->get('/reports/profit/export?period=2026-11&group=rep&channel=distributor')->streamedContent());
        $this->post("/invoices/{$invoice->id}/cancel", ['reason' => 'Wrong order'])->assertSessionHasNoErrors();
        $this->get($url.'&group=rep&rep='.$second->id)->assertOk()->assertViewHas('totals', fn ($row) => $row['profit'] == 0);
        $this->actingAs(User::factory()->role('accountant')->create(['distributor_ids' => [$dist->id]]));
        $this->get($url.'&group=rep&channel=distributor')->assertOk()->assertViewHas('rows', fn ($rows) => $rows->total() === 1);
    }
}
