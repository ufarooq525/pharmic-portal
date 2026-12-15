<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Models\Product;
use App\Modules\Sales\Enums\StockMovementType;
use App\Modules\Sales\Models\StockMovement;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Inventory, Products & prices: adding a product with its first prices and starting stock. */
class AddProductTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function form(array $over = []): array
    {
        return $over + [
            'name' => 'Calcivit Tab', 'code' => 'cal', 'effective_from' => '2026-09-01',
            'trade_price' => 500, 'exfp_price' => 450, 'cost_price' => 300,
            'sales_tax_rate' => 0, 'withholding_tax_rate' => 0.5, 'incentive_rate' => 10,
            'bonus_buy' => 10, 'bonus_free' => 2, 'opening' => 3000,
        ];
    }

    public function test_a_product_is_added_with_its_rate_and_starting_stock(): void
    {
        $this->actingAs(User::where('email', 'owner@example.com')->firstOrFail());
        $this->get('/inventory/products?period=2026-09')->assertOk()->assertSee('Add product');

        $this->post('/inventory/products?period=2026-09', $this->form())->assertSessionHasNoErrors()->assertSessionHas('status');

        $product = Product::where('code', 'CAL')->firstOrFail();
        $this->assertSame('Calcivit Tab', $product->name);
        $this->assertSame(500.0, (float) $product->rates()->firstOrFail()->trade_price);
        $this->assertSame(3000.0, (float) StockMovement::where('product_id', $product->id)->where('type', StockMovementType::Opening)->sum('units'));
        $this->assertDatabaseHas('activity_logs', ['action' => 'Added product']);
    }

    public function test_name_and_code_must_be_new_and_nothing_is_half_saved(): void
    {
        $this->actingAs(User::where('email', 'owner@example.com')->firstOrFail());
        $existing = Product::firstOrFail();
        $count = Product::count();

        $this->post('/inventory/products', $this->form(['name' => $existing->name, 'code' => $existing->code]))
            ->assertSessionHasErrors(['name', 'code']);
        $this->assertSame($count, Product::count());
    }

    public function test_only_people_who_can_change_prices_can_add_one(): void
    {
        $this->actingAs(User::factory()->role('salesman')->create())->post('/inventory/products', $this->form())->assertForbidden();
        $this->assertNull(Product::where('code', 'CAL')->first());
    }
}
