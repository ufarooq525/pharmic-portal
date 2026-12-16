<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Sales\Models\StockMovement;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Any product can go on an invoice as bonus: free by default, or at a price per bonus unit. */
class BonusItemsTest extends TestCase
{
    use RefreshDatabase;

    public function test_bonus_is_free_unless_priced_and_a_bonus_item_can_go_on_its_own(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-10-25 10:00:00');
        $this->actingAs(User::whereHas('role', fn ($q) => $q->where('is_owner', true))->firstOrFail());
        $irfan = Distributor::where('name', 'Irfan Enterprises')->value('id');
        $gyn = Product::where('code', 'GYN')->firstOrFail();
        $other = Product::where('id', '!=', $gyn->id)->orderBy('id')->firstOrFail();

        $this->post('/invoices', ['account' => 'd:'.$irfan, 'kind' => 'invoice', 'issued_on' => '2026-10-12', 'medical_rep' => 'none', 'action' => 'issue', 'lines' => [
            ['product_id' => $gyn->id, 'units' => 10, 'bonus' => 2, 'bonus_price' => 50],   // 2 bonus at Rs 50 each
            ['product_id' => $other->id, 'units' => 0, 'bonus' => 3],                        // a bonus item on its own, free
        ]])->assertSessionHasNoErrors();

        $invoice = Invoice::with('lines')->sole();
        [$paid, $free] = [$invoice->lines->firstWhere('product_id', $gyn->id), $invoice->lines->firstWhere('product_id', $other->id)];
        $tp = $paid->rate;
        $this->assertEqualsWithDelta(10 * $tp + 2 * 50, $paid->value, 0.01);
        $this->assertEqualsWithDelta(50, $paid->bonus_price, 0.001);
        $this->assertEqualsWithDelta(0, $free->value, 0.001);
        $this->assertEqualsWithDelta(0, $free->incentive, 0.001);

        // Every bonus unit leaves stock, priced or not.
        $this->assertEqualsWithDelta(-12, StockMovement::where('invoice_id', $invoice->id)->where('product_id', $gyn->id)->sum('units'), 0.001);
        $this->assertEqualsWithDelta(-3, StockMovement::where('invoice_id', $invoice->id)->where('product_id', $other->id)->sum('units'), 0.001);

        $this->get("/invoices/{$invoice->id}/print")->assertOk()->assertSee('Bonus item')->assertSee('@ 50');
        $this->get('/invoices?period=2026-10')->assertOk()->assertSee('Bonus price');

        // Cancelling takes everything back, the bonus price included.
        $this->post("/invoices/{$invoice->id}/cancel", ['reason' => 'Test'])->assertSessionHasNoErrors();
        $note = Invoice::with('lines')->where('credit_note_for_id', $invoice->id)->sole();
        $this->assertEqualsWithDelta(-$paid->value, $note->lines->firstWhere('product_id', $gyn->id)->value, 0.01);
        $this->assertEqualsWithDelta(50, $note->lines->firstWhere('product_id', $gyn->id)->bonus_price, 0.001);

        // A negative bonus price is refused.
        $this->post('/invoices', ['account' => 'd:'.$irfan, 'kind' => 'invoice', 'issued_on' => '2026-10-12', 'medical_rep' => 'none', 'action' => 'issue',
            'lines' => [['product_id' => $gyn->id, 'units' => 1, 'bonus' => 1, 'bonus_price' => -5]]])->assertSessionHasErrors('lines.0.bonus_price');
    }
}
