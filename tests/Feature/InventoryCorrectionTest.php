<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Models\Product;
use App\Modules\Sales\Enums\StockMovementType;
use App\Modules\Sales\Models\StockMovement;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Inventory rows corrected straight in the table: product name and code, starting stock, prices and taxes. */
class InventoryCorrectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function owner(): User
    {
        return User::whereHas('role', fn ($q) => $q->where('is_owner', true))->firstOrFail();
    }

    public function test_the_owner_corrects_name_code_and_starting_stock_in_the_row(): void
    {
        $gyn = Product::where('code', 'GYN')->firstOrFail();
        $this->actingAs($this->owner());

        $this->get('/inventory?edit=1&period=2026-10')->assertOk()->assertSee('Starting stock')->assertSee('form="product-'.$gyn->id.'"', false);

        $this->put("/inventory/products/{$gyn->id}?period=2026-10", ['name' => 'Gynofol 1000mcg Tab', 'code' => 'GYN1', 'opening' => 3300])->assertRedirect();

        $gyn->refresh();
        $this->assertSame('Gynofol 1000mcg Tab', $gyn->name);
        $this->assertSame('GYN1', $gyn->code);
        $this->assertSame(3300.0, StockMovement::where('product_id', $gyn->id)->where('type', StockMovementType::Opening)->value('units') + 0.0);
        $this->assertDatabaseHas('activity_logs', ['action' => 'Corrected product']);

        // A code another product already has is refused.
        $other = Product::where('id', '!=', $gyn->id)->firstOrFail();
        $this->put("/inventory/products/{$gyn->id}", ['name' => 'X', 'code' => $other->code])->assertSessionHasErrors('code');
    }

    public function test_each_product_shows_its_closing_stock_at_ex_fp_and_the_total_adds_up(): void
    {
        $this->actingAs($this->owner());
        $page = $this->get('/inventory?period=2026-10')->assertOk()->assertSee('Value at Ex-FP');
        $rows = $page->viewData('rows');

        $gyn = $rows->firstWhere('code', 'GYN');
        $exfp = Product::where('code', 'GYN')->firstOrFail()->rateOn(now()->setDate(2026, 10, 31))->exfp_price;
        $this->assertGreaterThan(0, $gyn['closing']);
        $this->assertEqualsWithDelta($gyn['closing'] * $exfp, $gyn['value_exfp'], 0.001);
        $page->assertSee(fmt_num($gyn['value_exfp']))->assertSee(fmt_num($rows->sum('value_exfp')));
    }

    public function test_each_field_needs_its_own_permission(): void
    {
        $gyn = Product::where('code', 'GYN')->firstOrFail();

        // Accounts may post stock but not change the catalogue.
        $this->actingAs(User::factory()->role('accounts')->create());
        $this->put("/inventory/products/{$gyn->id}", ['opening' => 10])->assertRedirect();
        $this->put("/inventory/products/{$gyn->id}", ['name' => 'Renamed', 'code' => 'GYN'])->assertForbidden();
        $this->assertNotSame('Renamed', $gyn->fresh()->name);

        // Data entry may change neither, and sees no edit button.
        $this->actingAs(User::factory()->role('data_entry')->create());
        $this->put("/inventory/products/{$gyn->id}", ['opening' => 99])->assertForbidden();
        $this->get('/inventory')->assertOk()->assertDontSee('Correct starting stock');
    }

    public function test_a_price_row_saved_in_the_table_applies_from_the_first_of_the_month_shown(): void
    {
        $gyn = Product::where('code', 'GYN')->firstOrFail();
        $this->actingAs($this->owner());

        $this->get('/inventory/products?edit_rows=1&period=2026-09')->assertOk()->assertSee('on save: from 1 Sep 2026');

        $this->post("/inventory/products/{$gyn->id}/rates?period=2026-09", [
            'effective_from' => '2026-09-01', 'exfp_price' => 330, 'trade_price' => 420, 'cost_price' => 75,
            'sales_tax_rate' => 0, 'withholding_tax_rate' => 0, 'incentive_rate' => 5, 'bonus_buy' => 10, 'bonus_free' => 2,
        ])->assertRedirect();

        $this->assertSame(420.0, (float) $gyn->fresh()->rateOn(\Carbon\CarbonImmutable::parse('2026-09-30'))->trade_price);
        $this->assertNotSame(420.0, (float) $gyn->fresh()->rateOn(\Carbon\CarbonImmutable::parse('2026-08-31'))->trade_price, 'August keeps its own rate.');
    }
}
