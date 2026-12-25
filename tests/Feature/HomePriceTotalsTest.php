<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Actions\SaveDirectCustomer;
use App\Modules\Sales\Enums\ReportType;
use App\Modules\Sales\Repositories\ReportRepository;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomePriceTotalsTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_shows_saved_price_totals_and_flags_incomplete_cost_without_losing_trade_value(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-11-25');
        $this->actingAs(User::firstOrFail());
        $product = Product::whereCode('GYN')->firstOrFail();
        $product->rates()->update(['trade_price' => 1190, 'cost_price' => 150, 'exfp_price' => 890]);
        $this->post('/invoices', [
            'account' => 'c:'.SaveDirectCustomer::run(['name' => 'Home store'], null)->id, 'kind' => 'invoice', 'action' => 'issue',
            'issued_on' => '2026-11-15', 'discount_percent' => 10,
            'lines' => [['product_id' => $product->id, 'units' => 2, 'bonus' => 1, 'bonus_price' => 15]],
        ])->assertSessionHasNoErrors();
        $product->rates()->update(['cost_price' => 1, 'exfp_price' => 2]);
        $home = $this->get('/dashboard?period=2026-11')->assertOk()
            ->assertSeeInOrder(['Gross trade value', 'Rs 2,395.00', 'Trade discount', 'Rs 238.00',
                'Net trade value (DP)', 'Rs 2,157.00', 'Cost of billed packs', 'Rs 300.00', 'Ex-FP value', 'Rs 1,780.00'])
            ->assertSee('Rs 1,857.00');   // gross profit: net TP 2,157.00 less cost 300.00
        $point = last($home->viewData('invoiceMonths'));
        $totals = app(ReportRepository::class)->build(ReportType::Profit, CarbonImmutable::parse('2026-11-01'), [])['totals'];
        foreach (['gross_tp', 'discount', 'value_exfp', 'cost', 'profit', 'margin'] as $field) {
            $this->assertEquals($totals[$field], $point[$field]);
        }
        Invoice::sole()->lines()->update(['cost_price' => 0]);
        $this->get('/dashboard?period=2026-11')->assertOk()->assertSee('Review cost')
            ->assertSee('Rs 2,157.00')->assertSee('Rs 1,780.00')->assertSee('Review invoice lines');
    }
}
