<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Models\Distributor;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductPriceDisplayTest extends TestCase
{
    use RefreshDatabase;

    public function test_distribution_price_is_trade_price_and_old_retail_values_stay_private(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-11-25');
        $this->actingAs(User::firstOrFail());
        $product = Product::whereCode('GYN')->firstOrFail();
        $product->rates()->update(['retail_price' => 1456.78, 'trade_price' => 1190.50, 'cost_price' => 150.15, 'exfp_price' => 890.25]);
        $products = '/inventory/products?period=2026-11';
        foreach (['', '&edit='.$product->id, '&edit_rows=1'] as $mode) {
            $this->get($products.$mode)->assertOk()->assertSee('Trade price (DP)')->assertSee('Profit / pack')
                ->assertSee('1,040.35')->assertDontSee('retail_price')->assertDontSee('Retail')->assertDontSee('DP / Ex-FP');
        }

        $draft = ['account' => 'd:'.Distributor::sendsFiles()->firstOrFail()->id, 'kind' => 'invoice',
            'action' => 'issue', 'issued_on' => '2026-11-10', 'lines' => [['product_id' => $product->id, 'units' => 1]]];
        $preview = $this->postJson('/invoices/preview', $draft)->assertOk()->json('breakdown');
        $this->assertStringNotContainsString('Retail', $preview);
        $this->post('/invoices', $draft)->assertSessionHasNoErrors();
        $invoice = Invoice::sole();
        $line = $invoice->lines->sole();
        $this->assertEquals(1190.50, $line->rate);
        $this->assertEquals(1456.78, $line->retail_price);
        $this->get('/invoices/'.$invoice->id.'/print')->assertOk()
            ->assertSee('1,190.50')->assertDontSee('Retail')->assertDontSee('1,456.78')
            ->assertDontSee('150.15')->assertDontSee('890.25')->assertDontSee('1,040.35');
        $this->get('/reports/profit?period=2026-11&group=items&channel=distributor')->assertOk()->assertSee('Trade price (DP)')
            ->assertSee('Cost per pack')->assertSee('Ex-FP per pack')->assertSee('1,040.35')->assertDontSee('DP / Ex-FP');
        $csv = $this->get('/reports/profit/export?period=2026-11&group=items&channel=distributor')->assertOk()->streamedContent();
        $this->assertStringContainsString('Trade price (DP)', $csv);
        $this->assertStringContainsString('Unit Ex-FP', $csv);
        $this->assertStringNotContainsString('DP / Ex-FP', $csv);
    }
}
