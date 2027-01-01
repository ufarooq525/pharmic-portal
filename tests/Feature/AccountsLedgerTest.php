<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Role;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Ledger\Repositories\LedgerRepository;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccountsLedgerTest extends TestCase
{
    use RefreshDatabase;

    private Distributor $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-12-16 10:00:00');
        $this->actingAs(User::whereHas('role', fn ($q) => $q->where('is_owner', true))->firstOrFail());
        $this->owner = Distributor::sendsFiles()->firstOrFail();
    }

    public function test_ledger_controls_keep_their_form_names_and_payment_precision(): void
    {
        $this->get('/ledger')->assertOk()
            ->assertSee('id="rep-ledger" name="rep" class="field mt-1" data-search required', false)
            ->assertSee('enterkeyhint="search"', false);
        $this->get('/ledger/direct')->assertOk()
            ->assertSee('name="rep" class="field mt-1" data-search', false)
            ->assertDontSee('name="collector" class="field mt-1" data-native', false);
        $this->get('/ledger?account=d:'.$this->owner->id)->assertOk()
            ->assertSee('name="amount" type="number" required min="0.01" step="0.01" inputmode="decimal"', false)
            ->assertSee('aria-describedby="amount-hint"', false)
            ->assertSee('id="p-collector" name="collected_by" class="field"', false);
    }

    public function test_directory_pages_a_thousand_direct_accounts_without_loading_the_whole_directory(): void
    {
        $direct = Distributor::direct()->id;
        foreach (array_chunk(range(1, 1001), 100) as $ids) {
            Customer::insert(array_map(fn ($id) => [
                'distributor_id' => $direct, 'name' => sprintf('Store %04d', $id), 'code' => 'D-'.$id,
                'match_key' => 'Store-'.$id, 'phone' => '0355000'.$id, 'area' => $id === 999 ? 'Swat' : 'Kohat',
                'first_seen' => '2026-10-01', 'last_seen' => '2026-10-01', 'opening_balance' => $id === 999 ? -50 : 0,
            ], $ids));
        }
        foreach ([25, 50, 100] as $size) {
            $page = $this->get("/ledger?type=customer&sort=name&per_page=$size&page=2")->assertOk()
                ->assertDontSee('Store 0001')->assertDontSee('Store 1001')->viewData('accounts');
            $this->assertSame(1001, $page->total());
            $this->assertCount($size, $page);
            $this->assertSame(sprintf('Store %04d', $size + 1), $page->first()->name);
        }
        foreach (['Swat', 'D-999', '0355000999', 'Store%200999'] as $term) {
            $this->get('/ledger?search='.$term)->assertOk()->assertSee('Store 0999')->assertDontSee('Store 0001');
        }
        $this->get('/ledger?balance=advance')->assertOk()->assertSee('Store 0999')->assertDontSee('Store 1001');
        $this->get('/ledger?balance=settled')->assertOk()->assertDontSee('Store 0999');
    }

    public function test_the_accounts_list_filters_by_city_or_area_and_totals_follow_it(): void
    {
        foreach (['Swat Clinic' => ['Swat', 700], 'Kohat Clinic' => ['Kohat', 400]] as $name => [$area, $opening]) {
            $this->post('/customers/direct', ['name' => $name, 'area' => $area])->assertSessionHasNoErrors();
            Customer::whereName($name)->update(['opening_balance' => $opening]);
        }

        // Every city and area in use is offered.
        $this->get('/ledger')->assertOk()->assertSee('All areas')->assertSee('<option value="Swat"', false)->assertSee('<option value="Kohat"', false);

        $page = $this->get('/ledger?type=customer&area=Swat')->assertOk()->assertSee('Swat Clinic')->assertDontSee('Kohat Clinic')
            ->assertSee('Total outstanding · Swat');
        $this->assertEquals(700, $page->viewData('summary')->due);
        $this->assertEquals(1, $page->viewData('summary')->accounts);

        // Opening an account and going back keeps the area.
        $key = 'c:'.Customer::whereName('Swat Clinic')->value('id');
        $this->get('/ledger?area=Swat&account='.$key)->assertOk()->assertSee('area=Swat', false);
    }

    public function test_directory_distinguishes_search_results_from_today_and_the_month_end_export(): void
    {
        foreach (['Noor Clinic', 'City Clinic'] as $name) {
            $this->post('/customers/direct', ['name' => $name, 'area' => 'Swat'])->assertSessionHasNoErrors();
            Customer::whereName($name)->update(['opening_balance' => 400]);
        }
        $page = $this->get('/ledger?period=2026-11&type=customer&area=Swat&search=Noor&balance=outstanding')
            ->assertOk()->assertSee('Balances today · 16 Dec 2026')->assertSee('Balances on 30 Nov 2026')
            ->assertSee('Direct customers · Search and other filters do not apply.')
            ->assertSee('href="'.e(route('ledger.balances.export', ['period' => '2026-11', 'type' => 'customer'])).'"', false)
            ->assertSee('Totals above cover direct customers in Swat.')
            ->assertSee('Open ledger for Noor Clinic')->assertDontSee('Open ledger for City Clinic')
            ->assertSee('aria-expanded="true" aria-controls="book-options"', false)
            ->assertSee('data-cards="1 2 3 last"', false);
        $this->assertEquals(800, $page->viewData('summary')->due);
        $this->assertSame(1, $page->viewData('accounts')->total());

        $this->get('/ledger?type=distributor&area=NoMatches')->assertOk()
            ->assertSee('Clear filters')->assertSee('Show all accounts')
            ->assertSee('data-cards="1 2 3 last"', false)->assertDontSee('Direct sales statement');
    }

    public function test_scoped_profile_changes_never_create_another_account_or_modify_its_balance(): void
    {
        $this->post('/customers/direct', ['name' => 'Direct Clinic', 'area' => 'Swat'])->assertSessionHasNoErrors();
        $c = Customer::whereName('Direct Clinic')->firstOrFail();
        $key = 'c:'.$c->id;
        $this->get('/ledger?account=d:'.Distributor::direct()->id)->assertOk()->assertSee('Direct Clinic')->assertDontSee($this->owner->name);
        $this->post('/ledger/payments', ['account' => $key, 'paid_on' => '2026-10-01', 'amount' => 100, 'method' => 'cash'])->assertSessionHasNoErrors();
        $this->put('/ledger/accounts/'.$key, ['categories' => 'Hospital, Pharmacy, pharmacy', 'active' => 0])->assertSessionHasNoErrors();
        $this->assertSame(['Hospital', 'Pharmacy'], $c->fresh()->ledger_categories);
        $page = $this->get('/ledger?status=inactive&category=Pharmacy')->assertOk()->assertSee('Direct Clinic')->viewData('accounts');
        $this->assertSame(1, $page->total());
        $this->assertEquals(-100, $page->first()->balance);
        $this->get('/ledger?account='.$key.'&range=all')->assertOk()->assertSee('Paid in advance')->assertSee('Entry #');
        $d = $this->owner;
        $this->put('/ledger/accounts/d:'.$d->id, ['categories' => 'Retailer', 'active' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['Retailer'], $d->fresh()->ledger_categories);
        $this->actingAs(User::factory()->role('salesman')->create(['distributor_ids' => [$d->id]]));
        $this->get('/ledger')->assertOk()->assertDontSee('Direct Clinic')->assertDontSee('Supplier ledger')
            ->assertViewHas('summary', fn ($s) => $s->accounts === 1 && (int) $s->advance === 0);
        $this->get('/ledger?account='.$key)->assertNotFound();
        $this->get('/ledger/statement/export?account='.$key)->assertNotFound();
        $this->put('/ledger/accounts/'.$key, ['active' => 1])->assertNotFound();
        $this->put('/ledger/accounts/d:'.$d->id, ['active' => 0])->assertForbidden();
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_the_invoice_form_shows_todays_balance_of_the_chosen_account_to_people_who_may_see_the_ledger(): void
    {
        foreach (['Owing Clinic' => 5000, 'Advance Clinic' => 0] as $name => $opening) {
            $this->post('/customers/direct', ['name' => $name, 'area' => 'Swat'])->assertSessionHasNoErrors();
            Customer::whereName($name)->update(['opening_balance' => $opening]);
        }
        $owing = 'c:'.Customer::whereName('Owing Clinic')->value('id');
        $advance = 'c:'.Customer::whereName('Advance Clinic')->value('id');
        $this->post('/ledger/payments', ['account' => $owing, 'paid_on' => '2026-12-05', 'amount' => 1250.5, 'method' => 'cash'])->assertSessionHasNoErrors();
        $this->post('/ledger/payments', ['account' => $advance, 'paid_on' => '2026-12-05', 'amount' => 300, 'method' => 'cash'])->assertSessionHasNoErrors();

        // The same figure as the accounts list, for the account chosen and on every option.
        $this->get('/invoices?account='.$owing)->assertOk()->assertSee('Outstanding today: Rs 3,749.50')->assertSee('data-balance="3749.5"', false);
        $this->get('/invoices?account='.$advance)->assertOk()->assertSee('Paid in advance: Rs 300.00');
        $this->get('/ledger?search=Owing')->assertOk()->assertSee('3,749.50');

        // Someone who may bill but not see the ledger gets no balances.
        $role = Role::create(['name' => 'Billing only']);
        DB::table('role_permission')->insert([['role_id' => $role->id, 'permission' => 'invoices.view'], ['role_id' => $role->id, 'permission' => 'invoices.issue']]);
        $this->actingAs(User::factory()->withRole($role)->create())->get('/invoices?account='.$owing)->assertOk()
            ->assertDontSee('Outstanding today')->assertDontSee('data-balance=', false);
    }

    public function test_a_month_statement_names_its_date_and_points_to_todays_balance_from_the_list(): void
    {
        $this->post('/customers/direct', ['name' => 'Dated Clinic', 'area' => 'Swat'])->assertSessionHasNoErrors();
        $key = 'c:'.Customer::whereName('Dated Clinic')->value('id');
        $this->post('/ledger/payments', ['account' => $key, 'paid_on' => '2026-11-10', 'amount' => 100, 'method' => 'cash'])->assertSessionHasNoErrors();
        $this->post('/ledger/payments', ['account' => $key, 'paid_on' => '2026-12-05', 'amount' => 50, 'method' => 'cash'])->assertSessionHasNoErrors();

        // November, opened in December: the tile is the 30 Nov balance, and today's (as on the list) is shown beside it.
        $this->get('/ledger?period=2026-11&account='.$key)->assertOk()
            ->assertSeeInOrder(['Paid in advance on 30 Nov 2026', 'Rs 100.00'])
            ->assertSee('Today · Rs 150.00 paid in advance')->assertSee('Entries after 30 Nov 2026 are not in this statement');
        $this->get('/ledger?period=2026-11&search=Dated')->assertOk()->assertSee('150.00');

        // A statement running to today needs neither.
        $this->get('/ledger?period=2026-11&range=all&account='.$key)->assertOk()
            ->assertDontSee('Paid in advance on')->assertDontSee('Entries after');
    }

    public function test_credit_note_is_separate_from_the_goods_returned_and_carries_forward(): void
    {
        $key = 'd:'.$this->owner->id;
        $this->post('/invoices', ['account' => $key, 'kind' => 'invoice', 'action' => 'issue',
            'issued_on' => '2026-12-12', 'lines' => [['product_id' => Product::whereCode('GYN')->firstOrFail()->id, 'units' => 10]],
        ])->assertSessionHasNoErrors();
        $bill = Invoice::firstOrFail();
        $this->post("/invoices/{$bill->id}/cancel", ['reason' => 'Incorrect quantity'])->assertSessionHasNoErrors();
        $s = $this->get('/ledger?account='.$key.'&range=all&entry=credit_note')->assertOk()->viewData('statement');
        $this->assertCount(1, $s['rows']);
        $this->assertEquals($bill->total, $s['creditNotes']);
        $this->assertEquals(0, $s['goodsReturned']);
        $this->assertEquals(0, $s['closing']);
        $this->get('/ledger?account='.$key.'&period=2027-01')->assertViewHas('statement', fn ($s) => $s['opening'] == 0);
    }

    public function test_statement_and_directory_match_with_tax_return_claim_payment_and_advance(): void
    {
        $this->owner->update(['opening_balance' => 100.55]);
        $key = 'd:'.$this->owner->id;
        foreach (['invoice' => 10, 'return' => 2] as $kind => $units) {
            $this->post('/invoices', ['account' => $key, 'kind' => $kind, 'action' => 'issue',
                'issued_on' => '2026-10-12', 'lines' => [['product_id' => Product::whereCode('GYN')->firstOrFail()->id, 'units' => $units]],
            ])->assertSessionHasNoErrors();
        }
        $this->post('/ledger/payments', ['account' => $key, 'paid_on' => '2026-10-15', 'amount' => 10, 'type' => 'discount_claim'])->assertSessionHasNoErrors();
        $this->post('/ledger/payments', ['account' => $key, 'paid_on' => '2026-11-01', 'amount' => 8000, 'method' => 'cash'])->assertSessionHasNoErrors();
        $expected = round(100.55 + Invoice::sum('total') - 10, 2);
        $base = '/ledger?account='.$key.'&from=2026-10-01&to=2026-10-31';
        $oct = $this->get($base.'&period=2026-10')->assertOk()->viewData('statement');
        $this->assertEqualsWithDelta($expected, $oct['closing'], 0.001);
        $this->assertGreaterThan(0, $oct['goodsReturned']);
        $this->assertEquals(0, $oct['creditNotes']);
        $filtered = $this->get($base.'&period=2026-12&entry=discount_claim')->assertOk()->viewData('statement');
        $this->assertCount(1, $filtered['rows']);
        $this->assertEquals($oct['closing'], $filtered['rows'][0]['balance']);
        $this->assertEquals($expected, $this->get('/ledger?account='.$key.'&period=2026-11')->assertOk()->viewData('statement')['opening']);
        $csv = $this->get('/ledger/statement/export?account='.$key.'&range=all&entry=payment')->assertOk()->streamedContent();
        $this->assertStringContainsString('Payment', $csv);
        $this->assertStringNotContainsString('INV-', $csv);
        $this->get('/ledger?account='.$key.'&range=all&print=1')->assertOk()->assertSee('INV-')->assertSee('RET-');
        $response = $this->get('/ledger?sort=latest&direction=desc')->assertOk();
        $this->assertSame($key, $response->viewData('accounts')->first()->key);
        $balances = app(LedgerRepository::class)->balances();
        foreach ($response->viewData('accounts') as $row) {
            $this->assertEqualsWithDelta($balances[$row->key], $row->balance, 0.001);
        }
        $this->assertEqualsWithDelta($balances->filter(fn ($v) => $v > 0)->sum(), $response->viewData('summary')->due, 0.001);
    }
}
