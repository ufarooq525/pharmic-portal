<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Role;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Ledger\Models\SupplierAccount;
use App\Modules\Ledger\Repositories\LedgerRepository;
use App\Modules\Sales\Actions\CloseMonth;
use App\Modules\Sales\Models\StockReceipt;
use App\Modules\Sales\Support\MonthLock;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SupplierLedgerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-17 10:00:00');
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::whereHas('role', fn ($q) => $q->where('is_owner', true))->firstOrFail());
    }

    public function test_statement_picker_keeps_dates_and_opens_the_selected_account_path(): void
    {
        $supplier = SupplierAccount::create(['name' => 'North factory']);
        $dates = ['period' => '2026-10', 'from' => '2026-09-05', 'to' => '2026-10-15'];
        $this->get('/ledger/suppliers/all')->assertOk()->assertSee('name="statement" data-search', false)
            ->assertDontSee('Record supplier payment');
        $this->get(route('suppliers.index', ['statement' => $supplier->id] + $dates))
            ->assertRedirect(route('suppliers.index', [$supplier] + $dates));
        $this->get(route('suppliers.index', ['statement' => 'all'] + $dates))
            ->assertRedirect(route('suppliers.all', $dates));
        $this->get('/ledger/suppliers?statement=invalid')->assertNotFound();
    }

    private function receipt(?float $cost = 138): array
    {
        return ['received_on' => '2026-09-23', 'reference' => '18601', 'lines' => [
            ['product_id' => Product::firstOrFail()->id, 'units' => 3077, 'unit_cost' => $cost],
        ]];
    }

    public function test_purchases_payments_advances_and_period_openings_match_the_statement(): void
    {
        $this->get('/ledger/suppliers')->assertOk()->assertSee('Add supplier');
        $this->post('/ledger/suppliers', ['name' => 'Example factory', 'opening_on' => '2026-09-01', 'direction' => 'advance', 'opening_balance' => '437350'])->assertSessionHasNoErrors();
        $supplier = SupplierAccount::firstOrFail();
        $url = '/ledger/suppliers/'.$supplier->id;
        $this->post('/inventory/receipts', $this->receipt() + ['supplier_account_id' => $supplier->id])->assertSessionHasNoErrors();
        $this->get($url.'?period=2026-09')->assertOk()->assertSee('18601')->assertSee('424,626.00')->assertViewHas('closing', '(12,724.00)');
        $this->post($url.'/payments', ['paid_on' => '2026-10-10', 'amount' => '5.10'])->assertSessionHasNoErrors();
        $this->get($url.'?period=2026-10')->assertViewHas('opening', '(12,724.00)')->assertViewHas('closing', '(12,729.10)');
        $this->get($url.'?period=2026-09')->assertViewHas('closing', '(12,724.00)');
        $this->assertStringContainsString('18601', $this->get($url.'?from=2026-09-23&to=2026-09-23&export=1')->assertOk()->streamedContent());
        $this->assertDatabaseCount('payments', 0);
        $this->post('/inventory/receipts/'.StockReceipt::firstOrFail()->id.'/revert')->assertSessionHasNoErrors();
        $this->get($url.'?period=2026-09')->assertViewHas('closing', '(437,350.00)');
    }

    public function test_a_wrong_supplier_payment_is_corrected_or_removed_and_the_log_keeps_the_old_figures(): void
    {
        $supplier = SupplierAccount::create(['name' => 'Medlea pharma', 'opening_on' => '2026-09-01', 'opening_balance' => 1000]);
        $url = '/ledger/suppliers/'.$supplier->id;
        $this->post($url.'/payments', ['paid_on' => '2026-12-10', 'amount' => '3960000', 'reference' => 'CHQ-1'])->assertSessionHasNoErrors();
        $id = DB::table('supplier_payments')->value('id');
        $this->get($url.'?period=2026-12')->assertSee('Correct payment #'.$id)->assertSee('Remove this payment')->assertViewHas('closing', '(3,959,000.00)');

        // Typed one zero too many and the wrong date.
        $this->put("{$url}/payments/{$id}", ['paid_on' => '2026-12-11', 'amount' => '396000', 'reference' => 'CHQ-1'])->assertSessionHasNoErrors();
        $this->get($url.'?period=2026-12')->assertViewHas('closing', '(395,000.00)');
        $log = DB::table('activity_logs')->where('action', 'Edited supplier payment')->value('detail');
        $this->assertStringContainsString('date 10 Dec 2026 → 11 Dec 2026', $log);
        $this->assertStringContainsString('amount '.fmt_rs(3960000, 2).' → '.fmt_rs(396000, 2), $log);

        // Another supplier's URL can't reach it.
        $other = SupplierAccount::create(['name' => 'Other', 'opening_on' => '2026-09-01', 'opening_balance' => 0]);
        $this->put("/ledger/suppliers/{$other->id}/payments/{$id}", ['paid_on' => '2026-12-11', 'amount' => '1'])->assertNotFound();

        // Removed: the balance goes back, the log keeps what it was.
        $this->delete("{$url}/payments/{$id}")->assertSessionHasNoErrors();
        $this->assertDatabaseCount('supplier_payments', 0);
        $this->get($url.'?period=2026-12')->assertViewHas('closing', '1,000.00');
        $this->assertStringContainsString(fmt_rs(396000, 2).' of 11 Dec 2026, reference “CHQ-1”', DB::table('activity_logs')->where('action', 'Removed supplier payment')->value('detail'));

        // A closed month can't change, and staff without ledger.remove get no Edit.
        $this->post($url.'/payments', ['paid_on' => '2026-11-10', 'amount' => '50'])->assertSessionHasNoErrors();
        $id = DB::table('supplier_payments')->value('id');
        CloseMonth::run(CarbonImmutable::parse('2026-11-01'), auth()->user());
        $this->put("{$url}/payments/{$id}", ['paid_on' => '2026-11-10', 'amount' => '60'])->assertSessionHasErrors('month');
        $role = Role::create(['name' => 'Accounts clerk']);
        foreach (['ledger.view', 'ledger.record'] as $permission) {
            $role->permissionRows()->create(['permission' => $permission]);
        }
        $this->actingAs(User::factory()->withRole($role)->create());
        $this->get($url.'?period=2026-11')->assertOk()->assertDontSee('Remove this payment');
        $this->delete("{$url}/payments/{$id}")->assertForbidden();
    }

    public function test_all_suppliers_total_matches_each_statement_and_shows_what_the_market_owes(): void
    {
        Distributor::where('is_direct', false)->orderBy('id')->firstOrFail()->update(['opening_balance' => 2500]);
        $owed = SupplierAccount::create(['name' => 'Owed factory', 'opening_on' => '2026-09-01', 'opening_balance' => 1000]);
        $ahead = SupplierAccount::create(['name' => 'Advance factory', 'opening_on' => '2026-09-01', 'opening_balance' => -500000]);
        $this->post('/inventory/receipts', $this->receipt(105.10) + ['supplier_account_id' => $owed->id])->assertSessionHasNoErrors();
        $this->post('/ledger/suppliers/'.$owed->id.'/payments', ['paid_on' => '2026-10-10', 'amount' => '0.30'])->assertSessionHasNoErrors();
        // A payment after the end date is left out of both the statement and the total.
        $this->post('/ledger/suppliers/'.$ahead->id.'/payments', ['paid_on' => '2026-12-01', 'amount' => '50'])->assertSessionHasNoErrors();

        $page = $this->get('/ledger/suppliers/'.$owed->id.'?period=2026-10')->assertOk();
        $statement = $this->get('/ledger/suppliers/'.$ahead->id.'?period=2026-10')->viewData('closing');
        // 3077 × 105.10 = 323,392.70, plus the 1,000 opening, less 0.30 paid.
        $this->assertSame('324,392.40', $page->viewData('closing'));
        $this->assertSame('(500,000.00)', $statement);
        $page->assertViewHas('overall', fn ($o) => $o['owed'] === '324,392.40' && $o['advance'] === '500,000.00')
            ->assertSee('We owe suppliers')->assertSee('(175,607.60)');

        $market = collect(app(LedgerRepository::class)
            ->month(CarbonImmutable::parse('2026-10-01'), null, CarbonImmutable::parse('2026-10-31')))
            ->where('balance', '>', 0)->sum('balance');
        $this->assertGreaterThanOrEqual(2500, $market);
        $page->assertViewHas('overall', fn ($o) => $o['market'] === number_format($market, 2));
    }

    public function test_all_suppliers_statement_lists_every_supplier_by_date_with_matching_figures(): void
    {
        $owed = SupplierAccount::create(['name' => 'Owed factory', 'opening_on' => '2026-09-01', 'opening_balance' => 1000]);
        $ahead = SupplierAccount::create(['name' => 'Advance factory', 'opening_on' => '2026-09-01', 'opening_balance' => -500000]);
        $this->post('/inventory/receipts', $this->receipt(105.10) + ['supplier_account_id' => $owed->id])->assertSessionHasNoErrors();
        $this->post('/ledger/suppliers/'.$ahead->id.'/payments', ['paid_on' => '2026-09-10', 'amount' => '50', 'reference' => 'CHQ-9'])->assertSessionHasNoErrors();
        $this->post('/ledger/suppliers/'.$owed->id.'/payments', ['paid_on' => '2026-10-10', 'amount' => '0.30'])->assertSessionHasNoErrors();

        $page = $this->get('/ledger/suppliers/all?from=2026-09-01&to=2026-09-30')->assertOk()
            ->assertSee('All suppliers · Account statement')->assertDontSee('Record supplier payment')
            ->assertViewHas('opening', '(499,000.00)')->assertViewHas('debit', '323,392.70')->assertViewHas('credit', '50.00')
            ->assertViewHas('closing', '(175,657.30)');
        foreach ([$owed, $ahead] as $supplier) {
            $own = $this->get('/ledger/suppliers/'.$supplier->id.'?from=2026-09-01&to=2026-09-30');
            $line = collect($page->viewData('summary'))->firstWhere('supplier.id', $supplier->id);
            $this->assertSame($own->viewData('closing'), $line['closing']);
            $this->assertSame($own->viewData('debit'), $line['debit']);
        }
        // The payment on 10 Sep comes before the delivery on 23 Sep, each with its supplier named.
        $rows = $page->viewData('rows');
        $this->assertSame(['Advance factory', 'Owed factory'], array_column($rows, 0));
        $this->assertSame('CHQ-9', $rows[0][3]);
        // The October payment is outside the dates.
        $this->assertCount(2, $rows);

        $csv = $this->get('/ledger/suppliers/all?from=2026-09-01&to=2026-09-30&export=1')->assertOk()->streamedContent();
        $this->assertStringContainsString('CHQ-9', $csv);
        $this->assertStringContainsString('18601', $csv);
        $this->get('/ledger/suppliers/'.$owed->id)->assertOk()->assertSee('All suppliers</a>', false);
    }

    public function test_no_duplicate_stock_or_automatic_historical_link_and_month_protection(): void
    {
        $supplier = SupplierAccount::create(['name' => 'Factory']);
        $link = ['supplier_account_id' => $supplier->id];
        $this->post('/inventory/receipts', $this->receipt(null) + $link)->assertSessionHasErrors('receipt');
        $this->assertDatabaseCount('stock_receipts', 0);
        $this->post('/inventory/receipts', $this->receipt(105.10))->assertSessionHasNoErrors();
        $receipt = StockReceipt::firstOrFail();
        $this->assertNull($receipt->supplier_account_id);
        $url = '/inventory/receipts/'.$receipt->id.'/supplier';
        $this->post($url, $link)->assertSessionHasNoErrors();
        $this->post($url, $link)->assertSessionHasErrors('supplier_account_id');
        $this->assertCount(1, $receipt->movements);
        $this->get('/inventory/receipts')->assertOk()->assertSee('Linked');
        $this->post('/months/2026-10/close')->assertSessionHasNoErrors();
        MonthLock::forget();
        $this->post('/ledger/suppliers/'.$supplier->id.'/payments', ['paid_on' => '2026-10-12', 'amount' => 1])->assertSessionHasErrors();
        $this->assertDatabaseCount('supplier_payments', 0);
    }

    public function test_stock_receivers_can_link_without_access_to_supplier_balances(): void
    {
        $role = Role::create(['name' => 'Limited staff']);
        foreach (['stock.view', 'stock.receive', 'ledger.view', 'ledger.record'] as $permission) {
            $role->permissionRows()->create(['permission' => $permission]);
        }
        $this->actingAs(User::factory()->withRole($role)->create(['distributor_ids' => [1]]));
        $this->post('/inventory/receipts', $this->receipt() + ['new_supplier' => 'New factory'])->assertSessionHasNoErrors();
        $supplier = SupplierAccount::firstOrFail();
        $this->assertDatabaseHas('stock_receipts', ['supplier_account_id' => $supplier->id]);
        $this->get('/ledger/suppliers')->assertForbidden();
        $this->get('/ledger/suppliers/'.$supplier->id.'?export=1')->assertForbidden();
        $this->post('/ledger/suppliers/'.$supplier->id.'/payments', ['paid_on' => '2026-10-12', 'amount' => 1])->assertForbidden();
    }
}
