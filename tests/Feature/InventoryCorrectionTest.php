<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\ActivityLog;
use App\Modules\Access\Models\Role;
use App\Modules\Catalog\Models\Product;
use App\Modules\Sales\Actions\CloseMonth;
use App\Modules\Sales\Enums\StockMovementType;
use App\Modules\Sales\Models\StockMovement;
use App\Modules\Sales\Support\MonthLock;
use Carbon\CarbonImmutable;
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

    public function test_stock_search_uses_names_and_codes_before_pagination_and_keeps_edit_controls(): void
    {
        $this->actingAs($this->owner());
        $product = Product::orderBy('name')->get()->last();
        $product->update(['code' => 'ZX97']);
        $url = '/inventory?period=2026-10&edit=1&stock_per_page=10&stock_search=';
        $this->get($url.'zx97')->assertOk()->assertSee('1 match for')
            ->assertSee('form="product-'.$product->id.'"', false)->assertSee('Total · all products')
            ->assertSee('name="edit" value="1"', false)->assertSee('Clear search');
        $this->get($url.urlencode($product->name))->assertOk()->assertSee('form="product-'.$product->id.'"', false);
        $this->get($url.'unlisted&reorder=1')->assertOk()->assertSee('No matching products')
            ->assertSee('name="reorder" value="1"', false)->assertDontSee('form="product-', false);
    }

    public function test_the_owner_corrects_name_code_and_starting_stock_in_the_row(): void
    {
        $gyn = Product::where('code', 'GYN')->firstOrFail();
        $this->actingAs($this->owner());

        $this->get('/inventory?edit=1&period=2026-10')->assertOk()->assertSee('Change Opening, In, Out or Closing')->assertSee('form="product-'.$gyn->id.'"', false);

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

    public function test_a_counted_closing_is_saved_as_a_stock_count_adjustment(): void
    {
        $this->travelTo('2026-10-20 10:00:00');
        $gyn = Product::where('code', 'GYN')->firstOrFail();
        $this->actingAs($this->owner());
        $closing = fn () => $this->get('/inventory?period=2026-10')->viewData('rows')->firstWhere('id', $gyn->id)['closing'];
        $was = $closing();
        $this->get('/inventory?edit=1&period=2026-10')->assertOk()->assertSee('Closing (count)')->assertSee('name="closing"', false);

        // Saving the row unchanged (or only its starting stock) records no count.
        $this->put("/inventory/products/{$gyn->id}?period=2026-10", ['closing' => $was, 'closing_was' => $was])->assertSessionHasNoErrors();
        $this->assertSame(0, StockMovement::where('type', StockMovementType::Adjustment)->count());

        // Counted 7 fewer: an adjustment of -7 dated today (this month), shown as stock out and on the card.
        $this->put("/inventory/products/{$gyn->id}?period=2026-10", ['closing' => $was - 7, 'closing_was' => $was])->assertSessionHasNoErrors();
        $count = StockMovement::where('type', StockMovementType::Adjustment)->sole();
        $this->assertEquals([-7.0, '2026-10-20', 'Stock count'], [(float) $count->units, $count->moved_on->toDateString(), $count->note]);
        $this->assertEquals($was - 7, $closing());
        $this->get('/inventory/'.$gyn->id.'/card?period=2026-10')->assertOk()->assertSee('Stock count');
        $this->assertDatabaseHas('activity_logs', ['action' => 'Corrected product']);

        // A second count the same day replaces the first; a count back to the worked-out figure removes it.
        $this->put("/inventory/products/{$gyn->id}?period=2026-10", ['closing' => $was + 3, 'closing_was' => $was - 7])->assertSessionHasNoErrors();
        $this->assertEquals(3.0, (float) StockMovement::where('type', StockMovementType::Adjustment)->sole()->units);
        $this->put("/inventory/products/{$gyn->id}?period=2026-10", ['closing' => $was, 'closing_was' => $was + 3])->assertSessionHasNoErrors();
        $this->assertSame(0, StockMovement::where('type', StockMovementType::Adjustment)->count());

        // Negative counts are refused.
        $this->put("/inventory/products/{$gyn->id}?period=2026-10", ['closing' => -1, 'closing_was' => $was])->assertSessionHasErrors('closing');
    }

    public function test_opening_in_and_out_are_corrected_from_the_row_and_closing_ends_at_the_count(): void
    {
        $this->travelTo('2026-11-20 10:00:00');
        $gyn = Product::where('code', 'GYN')->firstOrFail();
        $this->actingAs($this->owner());
        $row = fn () => $this->get('/inventory?period=2026-11')->viewData('rows')->firstWhere('id', $gyn->id);
        $was = $row();
        $send = fn (array $was, array $changes) => $this->put("/inventory/products/{$gyn->id}?period=2026-11", $changes + [
            'opening' => $was['opening'], 'opening_was' => $was['opening'], 'in' => $was['stock_in'], 'in_was' => $was['stock_in'],
            'out' => $was['stock_out'], 'out_was' => $was['stock_out'], 'closing' => $was['closing'], 'closing_was' => $was['closing'],
        ]);
        $this->get('/inventory?edit=1&period=2026-11')->assertSee('name="in_was"', false)->assertSee('name="out_was"', false);

        // Opening +10 corrects October's closing; In +5 and Out +3 on today's date. Closing follows: +12.
        $send($was, ['opening' => $was['opening'] + 10, 'in' => $was['stock_in'] + 5, 'out' => $was['stock_out'] + 3])->assertSessionHasNoErrors();
        $now = $row();
        $this->assertEquals([$was['opening'] + 10, $was['stock_in'] + 5, $was['stock_out'] + 3, $was['closing'] + 12],
            [$now['opening'], $now['stock_in'], $now['stock_out'], $now['closing']]);
        $notes = StockMovement::where('type', StockMovementType::Adjustment)->orderBy('id')->get()->map(fn ($m) => [$m->note, $m->moved_on->toDateString(), (float) $m->units])->all();
        $this->assertEquals([['Opening correction', '2026-10-31', 10.0], ['In correction', '2026-11-20', 5.0], ['Out correction', '2026-11-20', -3.0]], $notes);

        // Lowering In reduces the In correction (not more Out); a count still ends exactly where entered.
        $was = $row();
        $send($was, ['in' => $was['stock_in'] - 2, 'closing' => 1000])->assertSessionHasNoErrors();
        $now = $row();
        $this->assertEquals(1000.0, $now['closing']);
        $this->assertEquals(3.0, (float) StockMovement::where('note', 'In correction')->sole()->units);   // 5 - 2, still counted as In
        $this->assertEquals(round(1000 - ($was['closing'] - 2), 2), (float) StockMovement::where('note', 'Stock count')->sole()->units);
        $this->get('/inventory/'.$gyn->id.'/card?period=2026-11')->assertSee('In correction')->assertSee('Out correction');

        // October closed: its closing (November's opening) can no longer be corrected.
        $this->travelTo('2026-12-02 10:00:00');
        CloseMonth::run(CarbonImmutable::parse('2026-10-01'), $this->owner());
        $was = $row();
        $send($was, ['opening' => $was['opening'] + 1])->assertSessionHasErrors('month');
    }

    public function test_with_last_month_closed_the_opening_is_locked_and_a_save_explains_why(): void
    {
        $this->travelTo('2026-12-20 10:00:00');
        $gyn = Product::where('code', 'GYN')->firstOrFail();
        CloseMonth::run(CarbonImmutable::parse('2026-11-01'), $this->owner());
        // Staff who edit stock (not the Owner): the closed month stays locked for them.
        $role = Role::create(['name' => 'Stock keeper']);
        foreach (['stock.view', 'stock.receive', 'months.close'] as $permission) {
            $role->permissionRows()->create(['permission' => $permission]);
        }
        $this->actingAs(User::factory()->withRole($role)->create());

        $this->get('/inventory?edit=1&period=2026-12')->assertOk()
            ->assertSee('November 2026 is closed, so Opening can’t change here', false)
            ->assertSee('readonly title="November 2026 is closed', false)->assertDontSee('name="closed_reason"', false)
            ->assertSee('How to correct stock')->assertSee('Closing checklist for November 2026')->assertSee('period=2026-11', false);

        $was = $this->get('/inventory?period=2026-12')->viewData('rows')->firstWhere('id', $gyn->id);
        $this->putJson("/inventory/products/{$gyn->id}?period=2026-12", ['opening' => $was['opening'] + 5, 'opening_was' => $was['opening']])
            ->assertStatus(423)->assertJsonPath('message', fn ($m) => str_contains($m, 'November 2026') && str_contains($m, 'Closing'));

        // A reason does not unlock it for staff.
        $this->putJson("/inventory/products/{$gyn->id}?period=2026-12", ['opening' => $was['opening'] + 5, 'opening_was' => $was['opening'], 'closed_reason' => 'Miscounted'])->assertStatus(423);

        // A count in Closing still works.
        $this->put("/inventory/products/{$gyn->id}?period=2026-12", ['closing' => $was['closing'] + 5, 'closing_was' => $was['closing']])->assertSessionHasNoErrors();
        $this->assertEquals($was['closing'] + 5, $this->get('/inventory?period=2026-12')->viewData('rows')->firstWhere('id', $gyn->id)['closing']);
    }

    public function test_the_owner_changes_a_closed_month_with_a_reason_and_it_is_logged(): void
    {
        $this->travelTo('2026-12-20 10:00:00');
        $gyn = Product::where('code', 'GYN')->firstOrFail();
        $this->actingAs($this->owner());
        CloseMonth::run(CarbonImmutable::parse('2026-11-01'), $this->owner());
        $row = fn (string $month) => $this->get("/inventory?period={$month}")->viewData('rows')->firstWhere('id', $gyn->id);

        $this->get('/inventory?edit=1&period=2026-12')->assertOk()->assertSee('name="closed_reason"', false)
            ->assertSee('As the Owner you can still change it here')->assertDontSee('readonly title="November 2026 is closed', false);

        // Without a reason: refused, and the message asks for one.
        $was = $row('2026-12');
        $this->putJson("/inventory/products/{$gyn->id}?period=2026-12", ['opening' => $was['opening'] + 5, 'opening_was' => $was['opening']])
            ->assertStatus(423)->assertJsonPath('message', fn ($m) => str_contains($m, 'give a reason'));

        // With a reason: November stays closed, its closing and December's opening move, and it is logged in detail.
        $this->put("/inventory/products/{$gyn->id}?period=2026-12", ['opening' => $was['opening'] + 5, 'opening_was' => $was['opening'], 'closed_reason' => 'Miscounted in November'])
            ->assertSessionHasNoErrors();
        $this->assertTrue(MonthLock::isClosed('2026-11-01'));
        $this->assertEquals($was['opening'] + 5, $row('2026-12')['opening']);
        $this->assertDatabaseHas('stock_movements', ['product_id' => $gyn->id, 'note' => 'Opening correction · after closing: Miscounted in November', 'units' => 5]);
        $log = ActivityLog::where('action', 'Changed closed month stock')->sole();
        $this->assertStringContainsString('opening '.fmt_num($was['opening']).' → '.fmt_num($was['opening'] + 5), $log->detail);
        $this->assertStringContainsString('November 2026 closed; reason: Miscounted in November', $log->detail);

        // In the closed month itself: In goes to the In column, with its reason on the stock card.
        $nov = $row('2026-11');
        $this->put("/inventory/products/{$gyn->id}?period=2026-11", ['in' => $nov['stock_in'] + 3, 'in_was' => $nov['stock_in'], 'closed_reason' => 'Late delivery note'])->assertSessionHasNoErrors();
        $this->assertEquals($nov['stock_in'] + 3, $row('2026-11')['stock_in']);
        $this->get("/inventory/{$gyn->id}/card?period=2026-11")->assertSee('In correction · after closing: Late delivery note');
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

        $this->assertSame(420.0, (float) $gyn->fresh()->rateOn(CarbonImmutable::parse('2026-09-30'))->trade_price);
        $this->assertNotSame(420.0, (float) $gyn->fresh()->rateOn(CarbonImmutable::parse('2026-08-31'))->trade_price, 'August keeps its own rate.');
    }
}
