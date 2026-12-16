<?php

namespace Tests\Feature;

use App\Modules\Distribution\Enums\BonusSource;
use App\Modules\Imports\Enums\ImportStatus;
use App\Models\User;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Imports\Models\Import;
use App\Modules\Imports\Actions\ConfirmImport;
use App\Modules\Ledger\Repositories\LedgerRepository;
use App\Modules\Sales\Models\SaleLine;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    /** An Irfan Enterprises file for October 2026: one sale with a bonus, one return, one unknown spelling. */
    private function import(bool $withUnknownProduct = false): Import
    {
        $irfan = Distributor::where('name', 'Irfan Enterprises')->firstOrFail();
        $gyn = Product::where('code', 'GYN')->value('id');

        $import = Import::create([
            'distributor_id' => $irfan->id, 'period' => '2026-10-01', 'status' => ImportStatus::NeedsReview, 'layout' => 'lineitem',
            'original_name' => 'LH COSTUMER.PDF', 'file_path' => 'imports/2026-10/test.pdf', 'distributor_in_file' => 'IRFAN ENTERPRISES Timergarah',
            'period_from' => '2026-10-01', 'period_to' => '2026-10-31', 'file_units' => 8, 'file_value' => 3336, 'parsed_units' => 8, 'parsed_value' => 3336,
            'checks' => [['key' => 'totals', 'ok' => true, 'message' => 'Units and value match the grand total printed in the file.']],
            'customers' => [['code' => '101', 'name' => 'ZAMAN MEDICAL STORE', 'area' => 'TIMERGARA']],
            'uploaded_by' => User::whereHas('role', fn ($q) => $q->where('is_owner', true))->value('id'),
        ]);

        $row = ['customer_code' => '101', 'customer_name' => 'ZAMAN MEDICAL STORE', 'area' => 'TIMERGARA', 'trade_price' => 417];
        $import->rows()->create($row + ['product_name' => 'GYNOFOL TAB', 'product_id' => $gyn, 'units' => 10, 'bonus' => 2, 'value' => 4170]);
        $import->rows()->create($row + ['product_name' => 'GYNOFOL TAB', 'product_id' => $gyn, 'units' => -2, 'bonus' => 0, 'value' => -834]);

        if ($withUnknownProduct) {
            $import->rows()->create($row + ['product_name' => 'EQUAT FLORA', 'product_id' => null, 'units' => 0, 'bonus' => 0, 'value' => 0]);
        }

        return $import;
    }

    private function owner(): User
    {
        return User::whereHas('role', fn ($q) => $q->where('is_owner', true))->firstOrFail();
    }

    public function test_guests_are_sent_to_login_and_nothing_is_indexable(): void
    {
        $this->get('/')->assertRedirect(route('dashboard'));
        $this->get('/dashboard')->assertRedirect('/login');

        $this->get('/login')->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive, nosnippet, noai, noimageai')
            ->assertSee('<meta name="robots" content="noindex, nofollow, noarchive">', false)
            ->assertSee('data-password-toggle', false);
    }

    public function test_active_users_sign_in_and_deactivated_users_cannot(): void
    {
        User::factory()->role('accounts')->create(['email' => 'acc@example.com']);
        User::factory()->role('viewer')->create(['email' => 'off@example.com', 'is_active' => false]);

        $this->post('/login', ['email' => 'off@example.com', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/login', ['email' => 'acc@example.com', 'password' => 'password'])->assertRedirect('/dashboard');
        $this->assertAuthenticated();
    }

    public function test_confirming_posts_sales_taxes_and_customers_but_not_stock(): void
    {
        $import = $this->import();
        app(ConfirmImport::class)->handle($import, $this->owner());

        $this->assertSame(ImportStatus::Confirmed, $import->fresh()->status);
        $this->assertSame(1, Customer::count());
        $this->assertSame(2, SaleLine::count());

        // The distributor's file is what it sold on: stock only moves with invoices, so it stays at the opening 3294.
        $this->actingAs($this->owner())->get('/inventory?period=2026-10')->assertOk()->assertSee('3,294');
        $this->assertSame(0, \App\Modules\Sales\Models\StockMovement::whereNotNull('import_id')->count());

        // Gynofol: 0% sales tax, 0.5% withholding tax on the trade-price value (4170 - 834 = 3336).
        $this->assertEqualsWithDelta(16.68, (float) SaleLine::sum('withholding_tax'), 0.01);
        $this->assertEqualsWithDelta(0.0, (float) SaleLine::sum('sales_tax'), 0.01);
    }

    public function test_each_workflow_starts_with_only_the_fields_needed(): void
    {
        $this->actingAs($this->owner());
        $distributor = Distributor::where('name', 'Irfan Enterprises')->value('id');
        $this->get('/dashboard?period=2026-10&distributor='.$distributor)->assertOk()
            ->assertSee('Create an invoice')->assertSee('Check balances')->assertSee('Check stock')
            ->assertSee('Working month')->assertDontSee('id="d-period"', false)
            ->assertSee('0 of 7 files confirmed');
        $this->get('/imports?period=2026-10')->assertOk()
            ->assertSee('The report must cover October 2026')->assertDontSee('data-upload-month-select');
        $this->get('/inventory?period=2026-10&reorder=1')->assertOk()
            ->assertSee('Rosfer Sachet')->assertSee('data-receipt-mode')
            ->assertSee('name="lines[0][product_id]"', false)->assertDontSee('name="lines[1][product_id]"', false);
        $invoice = $this->get('/invoices?new=1&period=2026-10')->assertOk()
            ->assertSee('name="lines[0][product_id]"', false)
            ->assertDontSee('name="lines[1][product_id]"', false)->assertDontSee('value="issue"', false);
        $this->assertMatchesRegularExpression('/id="new-invoice"\s+open\s*>/', $invoice->getContent());
    }

    public function test_every_page_renders_for_the_owner(): void
    {
        app(ConfirmImport::class)->handle($this->import(), $this->owner());
        $this->actingAs($this->owner());

        $this->get('/dashboard?period=2026-10')->assertOk()->assertSee('October 2026 at a glance')->assertSee('Needs your attention')
            ->assertSee('Month-end checklist')->assertSee('Sales by distributor')->assertSee('Units by product');
        $distributor = Import::first()->distributor_id;
        $this->get('/dashboard?period=2026-10&distributor='.$distributor)->assertOk()->assertSee('Clear filters');
        $this->get('/imports/review?period=2026-10')->assertRedirect(route('imports.index', ['period' => '2026-10']));
        $this->get('/imports?period=2026-10')->assertOk()->assertSee('Irfan Enterprises');
        $this->get('/imports/'.Import::first()->id)->assertOk()->assertSee('ZAMAN MEDICAL STORE');
        $this->get('/customers?period=2026-10')->assertOk()->assertSee('ZAMAN MEDICAL STORE');
        $this->get('/inventory?period=2026-10')->assertOk()->assertSee('Gynofol Tab');
        $this->get('/inventory/products?period=2026-10')->assertOk()->assertSee('withholding tax rate');
        $this->get('/users')->assertOk()->assertSee('Limit to some distributors')->assertSee('They will be able to')->assertSee('Medical rep – sees only');
        $this->get('/users?tab=roles')->assertOk()->assertSee('Salesman')->assertSee('Medical rep')->assertSee('What this role can do')->assertSee('What it can do');
        $this->get('/users?tab=roles&role='.\App\Modules\Access\Models\Role::where('name', 'Accountant')->value('id'))->assertOk()->assertSee('Edit Accountant');
        $this->get('/invoices?period=2026-10')->assertOk()->assertSee('Gynofol Tab')->assertSee('New invoice')->assertSee('Check figures')->assertSee('Direct customers');
        $this->get('/payroll?period=2026-10')->assertOk()->assertSee('Uzma Bibi');
        $this->get('/activity')->assertOk()->assertSee('Who did what and when');
        $this->get('/medical-reps')->assertOk()->assertSee('Uzma Bibi');
        $this->get('/distributors/name-matching')->assertOk()->assertSee('GYNOF OL TAB (N)');
        $this->get('/inventory/receipts?period=2026-10')->assertOk()->assertSee('Stock receipts');
        // Old Master data addresses still work.
        $this->get('/products?period=2026-10')->assertRedirect('/inventory/products?period=2026-10');
        $this->get('/master-data/reps')->assertRedirect('/medical-reps');
        $this->get('/master-data/name-matching?distributor=1')->assertRedirect('/distributors/name-matching?distributor=1');
        $this->get('/ledger?year=2026&account=d:'.Distributor::where('name', 'Irfan Enterprises')->value('id'))->assertOk()->assertSee('Outstanding today')->assertSee('Record payment')->assertDontSee('Balances for October 2026');
        $this->get('/ledger/balances/export?period=2026-10')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->get('/distributors?distributor='.Distributor::where('name', 'Irfan Enterprises')->value('id'))->assertOk()
            ->assertSee('IRFAN ENTERPRISES')->assertSee('GYNOFOL TAB')->assertSee('955');

        foreach (['sales', 'customers', 'bonus', 'incentive', 'taxes'] as $type) {
            $this->get("/reports/{$type}?period=2026-10")->assertOk();
        }

        $this->get('/reports/sales/export?period=2026-10')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    }

    public function test_an_unknown_product_blocks_confirm_until_it_is_linked_and_the_link_is_remembered(): void
    {
        $import = $this->import(withUnknownProduct: true);
        $this->actingAs($this->owner());

        $this->get("/imports/{$import->id}")->assertOk()->assertSee('EQUAT FLORA')->assertDontSee('Confirm and post');

        $this->post("/imports/{$import->id}/map", ['product_name' => 'EQUAT FLORA', 'product_id' => Product::where('code', 'EQU')->value('id')])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('product_aliases', ['name_in_file' => 'EQUAT FLORA']);
        $this->get("/imports/{$import->id}")->assertSee('Confirm and post');
    }

    public function test_several_names_are_linked_with_one_button_and_names_left_blank_stay_unlinked(): void
    {
        $import = $this->import(withUnknownProduct: true);
        $this->actingAs($this->owner());

        $this->get("/imports/{$import->id}")->assertSee('links[0][product_id]', false);

        // Nothing chosen: nothing is linked and the page says why.
        $this->post("/imports/{$import->id}/map", ['links' => [['name' => 'EQUAT FLORA', 'product_id' => '']]])->assertSessionHasErrors('links');
        $this->assertDatabaseMissing('product_aliases', ['name_in_file' => 'EQUAT FLORA']);

        $this->post("/imports/{$import->id}/map", ['links' => [
            ['name' => 'EQUAT FLORA', 'product_id' => Product::where('code', 'EQU')->value('id')],
            ['name' => 'SOMETHING ELSE', 'product_id' => ''],
        ]])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('product_aliases', ['name_in_file' => 'EQUAT FLORA']);
        $this->assertDatabaseMissing('product_aliases', ['name_in_file' => 'SOMETHING ELSE']);
        $this->get("/imports/{$import->id}")->assertSee('Confirm and post');
    }

    public function test_roles_limit_what_each_person_can_do(): void
    {
        $import = $this->import();

        $this->actingAs(User::factory()->role('data_entry')->create())->post("/imports/{$import->id}/confirm")->assertForbidden();
        $this->actingAs(User::factory()->role('viewer')->create())->post('/imports', [])->assertForbidden();
        $this->actingAs(User::factory()->role('accounts')->create())->get('/users')->assertForbidden();

        $this->actingAs(User::factory()->role('accounts')->create())->post("/imports/{$import->id}/confirm")->assertRedirect();
        $this->assertSame(ImportStatus::Confirmed, $import->fresh()->status);
    }

    public function test_two_reps_share_a_customer_fifty_fifty(): void
    {
        app(ConfirmImport::class)->handle($this->import(), $this->owner());
        [$a, $b] = MedicalRep::orderBy('id')->take(2)->pluck('id')->all();
        $customer = Customer::firstOrFail();

        $this->actingAs($this->owner())->put("/customers/{$customer->id}/reps", ['rep_1' => $a, 'rep_2' => $b])->assertSessionHasNoErrors();

        $this->assertSame([50, 50], $customer->medicalReps()->pluck('share_percent')->map(fn ($v) => (int) $v)->all());
    }

    public function test_one_rep_is_assigned_to_many_ticked_customers_at_once(): void
    {
        app(ConfirmImport::class)->handle($this->import(), $this->owner());
        $rep = MedicalRep::orderBy('id')->value('id');
        $ids = Customer::orderBy('id')->take(2)->pluck('id')->all();
        $this->actingAs($this->owner());

        $this->get('/customers?period=2026-10')->assertSee('data-select-row', false)->assertSee('Tick customers');
        $this->put('/customers/reps', ['rep_1' => $rep])->assertSessionHasErrors('customers');

        $this->put('/customers/reps', ['customers' => $ids, 'rep_1' => $rep])->assertSessionHasNoErrors();
        foreach ($ids as $id) {
            $this->assertSame([$rep], Customer::find($id)->medicalReps()->pluck('medical_reps.id')->all());
        }
    }

    public function test_bonus_follows_each_distributors_setting(): void
    {
        $irfan = Distributor::where('name', 'Irfan Enterprises')->firstOrFail();
        $irfan->update(['bonus_source' => BonusSource::Scheme]);
        $scheme = Product::where('code', 'GYN')->firstOrFail()->rateOn(now()->setDate(2026, 10, 31))->schemeBonus(10);

        app(ConfirmImport::class)->handle($this->import(), $this->owner());

        $sale = SaleLine::where('units', 10)->firstOrFail();
        $this->assertEqualsWithDelta($scheme, (float) $sale->bonus_units, 0.01);
        $this->assertFalse((bool) $sale->bonus_from_file);

        $file = new Distributor(['bonus_source' => BonusSource::File]);
        $this->assertSame(2.0, $file->bonusFor(2.0, 5));
        $this->assertSame(0.0, $file->bonusFor(null, 5), 'No bonus printed means no bonus, not the scheme.');
        $this->assertSame(['file', 'none'], [$file->bonusRule(2.0), $file->bonusRule(null)]);
        $this->assertSame('scheme', $irfan->fresh()->bonusRule(2.0));
    }

    public function test_the_header_check_uses_the_saved_name_and_the_first_file_saves_the_format(): void
    {
        $irfan = Distributor::where('name', 'Irfan Enterprises')->firstOrFail();
        $this->assertTrue($irfan->headerMatches('IRFAN  ENTERPRISES Timergarah'));
        $this->assertFalse($irfan->headerMatches('HAMDAN ENTERPRISES'));

        $irfan->update(['layout' => null, 'header_name' => null]);
        app(ConfirmImport::class)->handle($this->import(), $this->owner());

        $irfan->refresh();
        $this->assertSame(\App\Modules\Imports\Enums\ReportLayout::LineItem, $irfan->layout);
        $this->assertSame('IRFAN ENTERPRISES Timergarah', $irfan->header_name);
    }

    public function test_a_link_keeps_the_distributors_item_code(): void
    {
        $import = $this->import(withUnknownProduct: true);
        $import->rows()->where('product_name', 'EQUAT FLORA')->update(['product_code' => '999']);

        $this->actingAs($this->owner())
            ->post("/imports/{$import->id}/map", ['product_name' => 'EQUAT FLORA', 'product_id' => Product::where('code', 'EQU')->value('id')])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('product_aliases', ['name_in_file' => 'EQUAT FLORA', 'code_in_file' => '999']);
    }

    public function test_only_the_owner_edits_a_distributor_profile(): void
    {
        $irfan = Distributor::where('name', 'Irfan Enterprises')->firstOrFail();
        $profile = ['name' => 'Irfan Enterprises', 'city' => 'Timergara', 'header_name' => 'IRFAN ENTERPRISES', 'layout' => 'lineitem', 'bonus_source' => 'scheme'];

        $this->actingAs(User::factory()->role('accounts')->create())->put("/distributors/{$irfan->id}", $profile)->assertForbidden();
        $this->actingAs($this->owner())->put("/distributors/{$irfan->id}", $profile)->assertSessionHasNoErrors();

        $this->assertSame(\App\Modules\Distribution\Enums\BonusSource::Scheme, $irfan->fresh()->bonus_source);
    }

    public function test_the_ledger_debits_invoices_and_credits_returns_and_payments(): void
    {
        $irfan = Distributor::where('name', 'Irfan Enterprises')->firstOrFail();
        $gyn = Product::where('code', 'GYN')->value('id');
        $accounts = User::factory()->role('accounts')->create();
        $this->actingAs($accounts);

        $this->post('/invoices', ['account' => 'd:'.$irfan->id, 'kind' => 'invoice', 'issued_on' => '2026-10-10', 'lines' => [['product_id' => $gyn, 'units' => 10, 'bonus' => 2]], 'action' => 'issue'])->assertSessionHasNoErrors();
        $this->post('/invoices', ['account' => 'd:'.$irfan->id, 'kind' => 'return', 'issued_on' => '2026-10-20', 'lines' => [['product_id' => $gyn, 'units' => 2]], 'action' => 'issue'])->assertSessionHasNoErrors();
        $this->post('/ledger/payments', ['account' => 'd:'.$irfan->id, 'paid_on' => '2026-11-05', 'amount' => 1000, 'method' => 'bank', 'reference' => 'TRX-1'])->assertSessionHasNoErrors();

        $statement = app(LedgerRepository::class)->statement(new \App\Modules\Ledger\Support\Account($irfan->fresh()), 2026);
        $invoice = 4170 + 20.85;    // 10 × 417, 0.5% WHT
        $return = 834 + 4.17;
        $this->assertEqualsWithDelta($invoice, $statement['debit'], 0.01);
        $this->assertEqualsWithDelta($return + 1000, $statement['credit'], 0.01);
        $this->assertEqualsWithDelta($irfan->opening_balance + $invoice - $return - 1000, $statement['closing'], 0.01);

        // A confirmed distributor file doesn't touch the ledger.
        app(ConfirmImport::class)->handle($this->import(), $this->owner());
        $this->assertEqualsWithDelta($invoice, app(LedgerRepository::class)->statement(new \App\Modules\Ledger\Support\Account($irfan->fresh()), 2026)['debit'], 0.01);

        $this->get('/ledger?account=d:'.$irfan->id.'&year=2026')->assertOk()->assertSee('INV-2610-0001')->assertSee('RET-2610-0001');
        $this->actingAs(User::factory()->role('viewer')->create())->post('/ledger/payments', ['account' => 'd:'.$irfan->id])->assertForbidden();
    }

    public function test_a_wrong_file_shows_a_warning_and_can_be_discarded(): void
    {
        $import = $this->import();
        $import->update(['status' => ImportStatus::Blocked, 'checks' => [['key' => 'distributor', 'ok' => false, 'message' => 'The file header reads “HAMDAN ENTERPRISES”, not Irfan Enterprises.']]]);
        $this->actingAs($this->owner());

        $this->get("/imports/{$import->id}")->assertOk()->assertSee('This looks like the wrong file')->assertSee('HAMDAN ENTERPRISES');
        $this->delete("/imports/{$import->id}")->assertRedirect();

        $this->assertModelMissing($import);
    }

    public function test_a_confirmed_import_cannot_be_discarded(): void
    {
        $import = $this->import();
        app(ConfirmImport::class)->handle($import, $this->owner());

        $this->actingAs($this->owner())->delete("/imports/{$import->id}")->assertStatus(422);
    }

    public function test_a_stock_receipt_adds_stock_and_can_be_reverted(): void
    {
        $gyn = Product::where('code', 'GYN')->firstOrFail();
        $accounts = User::factory()->role('accounts')->create();
        $this->actingAs($accounts);

        $this->post('/inventory/receipts', ['received_on' => '2026-10-15', 'reference' => 'GRN-1', 'lines' => [['product_id' => $gyn->id, 'units' => 500, 'unit_cost' => 74]]])
            ->assertSessionHasNoErrors();
        $receipt = \App\Modules\Sales\Models\StockReceipt::firstOrFail();
        $this->assertEqualsWithDelta(3294 + 500, (float) \App\Modules\Sales\Models\StockMovement::where('product_id', $gyn->id)->sum('units'), 0.01);

        $this->post("/inventory/receipts/{$receipt->id}/revert")->assertSessionHasNoErrors();
        $this->assertSame(\App\Modules\Sales\Enums\StockReceiptStatus::Reverted, $receipt->fresh()->status);
        $this->assertEqualsWithDelta(3294, (float) \App\Modules\Sales\Models\StockMovement::where('product_id', $gyn->id)->sum('units'), 0.01);
        $this->assertDatabaseHas('activity_logs', ['action' => 'Reverted stock receipt']);

        $this->actingAs(User::factory()->role('viewer')->create())->post('/inventory/receipts', [])->assertForbidden();
    }

    public function test_a_stock_csv_with_an_unknown_product_is_rejected_whole(): void
    {
        $csv = \Illuminate\Http\UploadedFile::fake()->createWithContent('stock.csv', "product,units,unit_cost\nGYN,100,74\nNOPE,5,1\n");

        $this->actingAs(User::factory()->role('accounts')->create())
            ->post('/inventory/receipts', ['received_on' => '2026-10-15', 'file' => $csv])
            ->assertSessionHasErrors('receipt');

        $this->assertSame(0, \App\Modules\Sales\Models\StockReceipt::count());
    }

    public function test_an_invoice_moves_stock_and_is_cancelled_with_a_credit_note(): void
    {
        $to = 'd:'.Distributor::where('name', 'Irfan Enterprises')->value('id');
        $gyn = Product::where('code', 'GYN')->value('id');
        $stock = fn () => (float) \App\Modules\Sales\Models\StockMovement::where('product_id', $gyn)->sum('units');
        $this->actingAs($this->owner());
        $line = ['account' => $to, 'kind' => 'invoice', 'issued_on' => '2026-10-10', 'lines' => [['product_id' => $gyn, 'units' => 10, 'bonus' => 2], ['product_id' => '', 'units' => '']]];

        // Checking the figures saves nothing.
        $this->post('/invoices', $line + ['action' => 'preview'])->assertSessionHasNoErrors()->assertSessionHas('invoice_preview');
        $this->assertSame(0, \App\Modules\Billing\Models\Invoice::count());
        $this->get('/invoices?period=2026-10')->assertOk()
            ->assertSee('data-invoice-review', false)->assertSee('value="issue"', false);

        $this->post('/invoices', $line + ['action' => 'issue'])->assertSessionHasNoErrors();
        $invoice = \App\Modules\Billing\Models\Invoice::firstOrFail();
        $this->assertSame('INV-2610-0001', $invoice->number);
        $this->assertSame('2026-10-10', $invoice->issued_on->toDateString());
        $this->assertEqualsWithDelta(4170 + 20.85, $invoice->total, 0.01);
        $this->assertEqualsWithDelta(3294 - 12, $stock(), 0.01);   // 10 sold + 2 bonus leave stock
        $this->assertSame(0, SaleLine::count());                    // a distributor's invoice is not a customer sale

        // Daily invoices: another one the same month is fine.
        $this->post('/invoices', $line + ['action' => 'issue', 'issued_on' => '2026-10-11'])->assertSessionHasNoErrors();
        $this->assertSame('INV-2610-0002', \App\Modules\Billing\Models\Invoice::latest('id')->value('number'));

        $this->get("/invoices/{$invoice->id}/print")->assertOk()->assertSee('INV-2610-0001');

        $this->post("/invoices/{$invoice->id}/cancel", ['reason' => 'Wrong quantity'])->assertSessionHasNoErrors();
        $this->assertSame(\App\Modules\Billing\Enums\InvoiceStatus::Cancelled, $invoice->fresh()->status);
        $this->assertDatabaseHas('invoices', ['number' => 'CN-2610-0001', 'total' => -1 * round($invoice->total, 2)]);
        $this->assertEqualsWithDelta(3294 - 12, $stock(), 0.01);   // only the second invoice's stock is still out
    }

    public function test_a_medical_rep_sees_only_their_territory(): void
    {
        app(ConfirmImport::class)->handle($this->import(), $this->owner());
        $rep = MedicalRep::orderBy('id')->firstOrFail();
        Customer::firstOrFail()->medicalReps()->sync([$rep->id => ['share_percent' => 100]]);
        $user = User::factory()->role('medical_rep')->create(['medical_rep_id' => $rep->id]);
        $this->actingAs($user);

        $this->get('/dashboard')->assertRedirect(route('my.index'));
        $this->get('/my-territory?period=2026-10')->assertOk()->assertSee('ZAMAN MEDICAL STORE');
        $this->get("/payroll/{$rep->id}/payslip?period=2026-10")->assertOk()->assertSee('Net pay');
        $this->get('/imports')->assertForbidden();
        $other = MedicalRep::where('id', '!=', $rep->id)->firstOrFail();
        $this->get("/payroll/{$other->id}/payslip")->assertForbidden();
    }

    public function test_a_user_limited_to_one_distributor_cannot_open_anothers_file(): void
    {
        $import = $this->import();
        $hamdan = Distributor::where('name', 'Hamdan Enterprises')->value('id');
        $this->actingAs(User::factory()->role('accounts')->create(['distributor_ids' => [$hamdan]]));

        $this->get("/imports/{$import->id}")->assertForbidden();
        $this->get('/imports')->assertOk()->assertDontSee('Irfan Enterprises');
    }

    public function test_the_api_refuses_another_distributors_import_and_customers(): void
    {
        $import = $this->import(withUnknownProduct: true);
        $gyn = Product::where('code', 'GYN')->value('id');
        $rep = MedicalRep::orderBy('id')->value('id');
        $hamdan = Distributor::where('name', 'Hamdan Enterprises')->value('id');
        $scoped = User::factory()->role('accounts')->create(['distributor_ids' => [$hamdan]]);
        $this->actingAs($scoped, 'sanctum');

        $this->postJson("/api/v1/imports/{$import->id}/map-product", ['product_name' => 'EQUAT FLORA', 'product_id' => $gyn])->assertForbidden();
        $this->postJson("/api/v1/imports/{$import->id}/confirm")->assertForbidden();
        $this->assertSame(ImportStatus::NeedsReview, $import->refresh()->status);
        $this->assertNull($import->rows()->where('product_name', 'EQUAT FLORA')->value('product_id'));

        app(ConfirmImport::class)->handle($this->import(), $this->owner());
        $customer = Customer::firstOrFail();
        $this->putJson("/api/v1/customers/{$customer->id}/reps", ['reps' => [['medical_rep_id' => $rep, 'share_percent' => 100]]])->assertForbidden();
        $this->assertSame(0, $customer->medicalReps()->count());

        // The web name-matching form shares the request, so it is closed to this user as well.
        $this->actingAs($scoped, 'web')->post("/imports/{$import->id}/map", ['product_name' => 'EQUAT FLORA', 'product_id' => $gyn])->assertForbidden();
    }

    public function test_reverting_an_import_leaves_invoices_and_stock_and_can_remove_the_file(): void
    {
        $import = $this->import();
        app(ConfirmImport::class)->handle($import, $this->owner());
        $gyn = Product::where('code', 'GYN')->value('id');
        $this->actingAs($this->owner());
        $this->post('/invoices', ['account' => 'd:'.$import->distributor_id, 'kind' => 'invoice', 'issued_on' => '2026-10-05', 'lines' => [['product_id' => $gyn, 'units' => 20]], 'action' => 'issue'])->assertSessionHasNoErrors();

        $this->post("/imports/{$import->id}/reverse", ['remove_file' => 1])->assertRedirect();

        $this->assertModelMissing($import);
        $this->assertSame(0, SaleLine::count());
        $this->assertEqualsWithDelta(3294 - 20, (float) \App\Modules\Sales\Models\StockMovement::where('product_id', $gyn)->sum('units'), 0.01);
        $this->assertSame(\App\Modules\Billing\Enums\InvoiceStatus::Issued, \App\Modules\Billing\Models\Invoice::firstOrFail()->status);
        $this->assertSame(0, Customer::count());
    }

    public function test_reverting_keeps_the_file_in_review_and_removes_customers_it_added(): void
    {
        $import = $this->import();
        app(ConfirmImport::class)->handle($import, $this->owner());

        $this->actingAs($this->owner())->post("/imports/{$import->id}/reverse")->assertRedirect(route('imports.show', $import));

        $this->assertSame(ImportStatus::NeedsReview, $import->fresh()->status);
        $this->assertSame(0, Customer::count());
        $this->actingAs(User::factory()->role('accounts')->create())->post("/imports/{$import->id}/confirm")->assertRedirect();
        $this->assertSame(2, SaleLine::count());
    }

    public function test_a_review_customer_opens_with_its_lines_and_the_pdf_this_site_alone_may_frame(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $import = $this->import(withUnknownProduct: true);
        \Illuminate\Support\Facades\Storage::put($import->file_path, '%PDF-1.4 test');
        $this->actingAs($this->owner());

        $this->get("/imports/{$import->id}")->assertOk()->assertSee(route('imports.customer', [$import, 0]), false);
        $this->get("/imports/{$import->id}/customers/0")->assertOk()
            ->assertSee('ZAMAN MEDICAL STORE')->assertSee('GYNOFOL TAB')->assertSee('EQUAT FLORA')->assertSee('Product not linked yet')
            ->assertSee(route('imports.view', $import), false);
        $this->get("/imports/{$import->id}/customers/9")->assertNotFound();

        $pdf = $this->get("/imports/{$import->id}/view")->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $this->assertStringStartsWith('inline', $pdf->headers->get('Content-Disposition'));
        $this->assertSame("frame-ancestors 'self'", $pdf->headers->get('Content-Security-Policy'));
        // Every other page still refuses to be framed.
        $this->get('/dashboard')->assertHeader('X-Frame-Options', 'DENY');

        // Someone limited to another distributor can't open it.
        $other = Distributor::where('name', '!=', 'Irfan Enterprises')->value('id');
        $limited = User::factory()->role('accounts')->create(['distributor_ids' => [$other]]);
        $this->actingAs($limited)->get("/imports/{$import->id}/customers/0")->assertForbidden();
        $this->actingAs($limited)->get("/imports/{$import->id}/view")->assertForbidden();
    }

    public function test_every_posted_figure_can_be_traced_back_to_the_file(): void
    {
        $import = $this->import();
        $row = ['customer_code' => '101', 'customer_name' => 'ZAMAN MEDICAL STORE', 'area' => 'TIMERGARA', 'trade_price' => 417, 'product_name' => 'GYNOFOL TAB',
            'product_id' => Product::where('code', 'GYN')->value('id')];
        // A file line with no bonus printed, read from page 2.
        $noBonus = $import->rows()->create($row + ['units' => 5, 'bonus' => null, 'value' => 2085, 'source_page' => 2, 'source_text' => 'Item : 1 / GYNOFOL TAB 5 2085']);

        app(ConfirmImport::class)->handle($import, $this->owner());

        // Printed bonus is used as is, and the sale line says so.
        $sale = SaleLine::where('units', 10)->firstOrFail();
        $this->assertSame(['file', 2.0], [$sale->bonus_rule, (float) $sale->bonus_in_file]);
        $this->assertSame(2.0, (float) $sale->bonus_units);
        $this->assertNotNull($sale->import_row_id);

        // Nothing printed: no bonus (the scheme would have given some), and the reason is kept.
        $plain = SaleLine::where('import_row_id', $noBonus->id)->firstOrFail();
        $this->assertSame(['none', 0.0], [$plain->bonus_rule, (float) $plain->bonus_units]);
        $this->assertNull($plain->bonus_in_file);

        // The return (-2) is posted as a negative sale line, linked to the line it was read from; stock moves only with invoices.
        $return = SaleLine::where('units', '<', 0)->firstOrFail();
        $this->assertSame(-2.0, (float) $return->units);
        $this->assertNotNull($return->import_row_id);
        $this->assertSame(0, \App\Modules\Sales\Models\StockMovement::whereNotNull('import_id')->count());

        // One line in the activity log says what was posted.
        $log = \App\Modules\Access\Models\ActivityLog::where('action', 'Confirmed import')->latest('id')->value('detail');
        $this->assertStringContainsString('3 lines', $log);
        $this->assertStringContainsString('1 lines with no bonus printed', $log);
        $this->assertStringContainsString('1 return (2 units)', $log);

        // The review drawer shows where each line came from and how its bonus was decided.
        $this->actingAs($this->owner())->get("/imports/{$import->id}/customers/0")->assertOk()
            ->assertSee('Page 2: Item : 1 / GYNOFOL TAB 5 2085')->assertSee('No bonus printed in the file, so no bonus')
            ->assertSee('Bonus as printed in the file: 2')->assertSee('Return: 2 units come back into stock');
    }

    public function test_each_customer_is_checked_against_its_total_printed_in_the_file(): void
    {
        $import = $this->import();   // ZAMAN MEDICAL STORE: 10 and -2 units read, value 4170 - 834
        $this->actingAs($this->owner());

        $import->update(['customers' => [['code' => '101', 'name' => 'ZAMAN MEDICAL STORE', 'area' => 'TIMERGARA', 'file_units' => 8, 'file_bonus' => 2, 'file_value' => 3336]]]);
        $this->get("/imports/{$import->id}/customers/0")->assertOk()->assertSee('Customer total')->assertSee('Printed in the PDF')->assertSee('✓ matches the lines read');
        $this->get("/imports/{$import->id}")->assertOk()->assertSee('File total · 1 customer')->assertDontSee('Total differs');

        $import->update(['customers' => [['code' => '101', 'name' => 'ZAMAN MEDICAL STORE', 'area' => 'TIMERGARA', 'file_units' => 9, 'file_bonus' => 2, 'file_value' => 3336]]]);
        $this->get("/imports/{$import->id}/customers/0")->assertOk()->assertSee('✕ does not match the lines read');
        $this->get("/imports/{$import->id}?show=attention")->assertOk()->assertSee('Total differs')->assertSee('ZAMAN MEDICAL STORE');
    }
}
