<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Billing\Actions\CancelInvoice;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Actions\SaveDirectCustomer;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Sales\Support\MonthLock;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A medical rep's due, customer by customer, and each customer's ledger with that rep. */
class RepCustomerLedgerTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private MedicalRep $rep;

    private MedicalRep $other;

    protected function setUp(): void
    {
        parent::setUp();
        MonthLock::forget();
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-11-25 10:00:00');
        $this->actingAs($this->owner = User::firstOrFail());
        [$this->rep, $this->other] = MedicalRep::where('is_active', true)->orderBy('id')->take(2)->get()->all();
    }

    protected function tearDown(): void
    {
        MonthLock::forget();
        parent::tearDown();
    }

    private function issue(Customer $customer, MedicalRep $rep, string $date, int $units): Invoice
    {
        $this->post('/invoices', ['account' => 'c:'.$customer->id, 'issued_on' => $date, 'kind' => 'invoice', 'medical_rep' => $rep->id, 'action' => 'issue',
            'lines' => [['product_id' => Product::whereCode('GYN')->value('id'), 'units' => $units]]])->assertSessionHasNoErrors();

        return Invoice::latest('id')->firstOrFail();
    }

    private function ledger(Customer $customer, string $query = '')
    {
        return $this->get('/ledger/direct/reps/'.$this->rep->id.'/customers/'.$customer->id.'?period=2026-11'.$query)->assertOk();
    }

    public function test_rep_tabs_keep_the_filters_and_outstanding_only_keeps_the_same_due(): void
    {
        $open = SaveDirectCustomer::run(['name' => 'North Clinic'], $this->rep->id);
        $paid = SaveDirectCustomer::run(['name' => 'North Pharmacy'], $this->rep->id);
        $this->issue($open, $this->rep, '2026-11-05', 3);
        $bill = $this->issue($paid, $this->rep, '2026-11-06', 2);
        $this->post('/ledger/payments', ['account' => 'c:'.$paid->id, 'amount' => $bill->total,
            'method' => 'cash', 'paid_on' => '2026-11-12'])->assertSessionHasNoErrors();

        $dates = ['period' => '2026-11', 'from' => '2026-11-01', 'to' => '2026-11-24'];
        $scope = $dates + ['search' => 'North', 'rep' => $this->rep->id];
        $all = $this->get(route('ledger.direct', $scope))->assertOk()->assertSee('North Pharmacy')
            ->assertSee('Settled')->assertDontSee('Account activity')->assertSee('Show outstanding only');
        $this->get(route('ledger.direct', $scope + ['outstanding' => 1]))->assertOk()
            ->assertSee('North Clinic')->assertDontSee('North Pharmacy')->assertSee('Show all invoiced customers')
            ->assertSee(route('ledger.direct', $scope + ['view' => 'activity', 'outstanding' => 1]))
            ->assertSee(route('ledger.rep-customer', [$this->rep->id, $open->id] + $dates + ['search' => 'North', 'outstanding' => 1]))
            ->assertViewHas('share', $all->viewData('share'));
        $this->ledger($open, '&from=2026-11-01&to=2026-11-24&search=North&outstanding=1')
            ->assertSee(route('ledger.direct', $dates + ['rep' => $this->rep->id, 'view' => 'customers', 'search' => 'North', 'outstanding' => 1]));
        $this->get(route('ledger.direct', $scope + ['view' => 'activity']))->assertOk()
            ->assertSee('Account activity')->assertSee('Rep ledger')->assertDontSee('Due by customer');
        $this->get(route('ledger.direct', $scope + ['collector' => 0]))->assertOk()
            ->assertSee('Only receipts for the selected collector')->assertDontSee('Due by customer');
        $this->get(route('ledger.direct', $dates + ['rep' => 0, 'view' => 'sales']))->assertOk()
            ->assertSee('Unassigned')->assertSee('Due by customer')->assertDontSee('Distributor sales');
    }

    public function test_unmatched_money_is_dated_and_the_link_returns_to_the_same_customer_activity(): void
    {
        $customer = SaveDirectCustomer::run(['name' => 'South Clinic'], $this->rep->id);
        $this->issue($customer, $this->rep, '2026-11-05', 3);
        $this->post('/ledger/payments', ['account' => 'c:'.$customer->id, 'amount' => 108.25,
            'method' => 'cash', 'paid_on' => '2026-11-12', 'allocation' => 'account'])->assertSessionHasNoErrors();
        $dates = ['period' => '2026-11', 'from' => '2026-11-01', 'to' => '2026-11-19'];
        $this->ledger($customer, '&from=2026-11-01&to=2026-11-19&activity=1&single=1&collector=0&page=2')
            ->assertSee('Rs 108.25 unmatched on 19 Nov 2026')->assertSee('Full customer balance')
            ->assertSee(route('ledger.index', $dates + ['account' => 'c:'.$customer->id]))
            ->assertSee(route('ledger.direct', $dates + ['rep' => $this->rep->id, 'view' => 'activity', 'collector' => 0, 'page' => 2, 'customer' => $customer->id]));
        $this->ledger($customer, '&from=2026-11-01&to=2026-11-10')->assertDontSee('unmatched on');
    }

    public function test_due_by_customer_adds_up_to_the_reps_due_and_each_ledger_explains_the_balance(): void
    {
        $store = SaveDirectCustomer::run(['name' => 'Cedar Store', 'area' => 'Mardan'], $this->rep->id);
        $store->update(['opening_balance' => 500]);
        $oak = SaveDirectCustomer::run(['name' => 'Oak Pharmacy', 'area' => 'Swat'], $this->rep->id);
        $first = $this->issue($store, $this->rep, '2026-11-05', 4);
        $this->issue($store, $this->rep, '2026-11-12', 2);
        $others = $this->issue($store, $this->other, '2026-11-08', 3);
        $this->issue($oak, $this->rep, '2026-11-10', 1);
        $this->post('/ledger/payments', ['account' => 'c:'.$store->id, 'amount' => 100, 'method' => 'cash', 'paid_on' => '2026-11-15'])->assertSessionHasNoErrors();

        // Due by customer: one row per customer, adding up to the rep's Due.
        $page = $this->get('/ledger/direct?period=2026-11&rep='.$this->rep->id)->assertOk()
            ->assertSee('Due by customer')->assertSee(route('ledger.rep-customer', [$this->rep->id, $store->id]), false);
        $due = $page->viewData('dueByCustomer');
        $this->assertSame(['Cedar Store', 'Oak Pharmacy'], $due->pluck('name')->all());
        $this->assertSame($page->viewData('share'), $due->sum('due'));
        $this->assertSame(2, $due->first()->invoices);
        $this->assertSame('2026-11-05', $due->first()->oldest);
        // With the customer's last payment to us.
        $this->assertSame(['2026-11-15', 10000], [$due->first()->last_paid_on, $due->first()->last_paid]);
        $this->assertNull($due->last()->last_paid_on);
        $page->assertSee('Last payment')->assertSee('No payment yet');
        // The other rep sees only the customer they invoiced.
        $this->assertSame(['Cedar Store'], $this->get('/ledger/direct?period=2026-11&rep='.$this->other->id)->viewData('dueByCustomer')->pluck('name')->all());

        // A customer who has paid this rep's invoices in full still shows, at 0.
        $this->post('/ledger/payments', ['account' => 'c:'.$oak->id, 'amount' => $due->last()->due / 100, 'method' => 'cash', 'paid_on' => '2026-11-20'])->assertSessionHasNoErrors();
        $paid = $this->get('/ledger/direct?period=2026-11&rep='.$this->rep->id)->viewData('dueByCustomer')->firstWhere('name', 'Oak Pharmacy');
        $this->assertSame([0, 0, '2026-11-20'], [$paid->due, $paid->invoices, $paid->last_paid_on]);

        // The customer's ledger with this rep closes on the same due, and the balance is explained.
        $ledger = $this->ledger($store)->assertSee('Cedar Store')->assertSee('Opening balance from before the portal');
        $statement = $ledger->viewData('statement');
        $this->assertSame($due->first()->due, $statement['closing']);
        $this->assertSame(['invoice', 'invoice', 'payment'], $statement['rows']->pluck('type')->all());
        $reconcile = $ledger->viewData('reconcile');
        $this->assertSame((int) round(100 * (500 + Invoice::where('customer_id', $store->id)->sum('total') - 100)), $reconcile['balance']);
        $this->assertSame(50000, $reconcile['outside']);   // the opening balance alone
        $this->assertSame($statement['closing'], $reconcile['reps'][$this->rep->id]);
        $this->assertSame((int) round($others->total * 100), $reconcile['reps'][$this->other->id] ?? 0);

        // From a later date the ledger opens on what was due before it.
        $later = $this->ledger($store, '&from=2026-11-10&to=2026-11-30')->viewData('statement');
        $this->assertSame((int) round($first->total * 100), $later['opening']);
        $this->assertSame($statement['closing'], $later['closing']);
        $this->ledger($store, '&format=pdf')->assertHeader('content-type', 'application/pdf');
        $this->get('/ledger/direct?period=2026-11&rep='.$this->rep->id.'&format=pdf')->assertOk();

        // A credit note removes the invoice from the rep's ledger; its receipt goes back to the account, unmatched.
        CancelInvoice::run($first->fresh(), 'Wrong customer', $this->owner);
        $after = $this->ledger($store);
        $closing = $after->viewData('statement')['closing'];
        $this->assertSame($this->get('/ledger/direct?period=2026-11&rep='.$this->rep->id)->viewData('dueByCustomer')->firstWhere('name', 'Cedar Store')?->due ?? 0, $closing);
        $this->assertContains('credit_note', $after->viewData('statement')['rows']->pluck('type')->all());
        $reconcile = $after->viewData('reconcile');
        $this->assertSame($reconcile['balance'], array_sum($reconcile['reps']) + $reconcile['opening'] - $reconcile['unmatched'] + $reconcile['other']);
    }

    public function test_only_direct_customers_and_known_reps_open(): void
    {
        $file = Customer::create(['name' => 'File store', 'match_key' => '9', 'code' => '9', 'distributor_id' => Distributor::whereName('Irfan Enterprises')->value('id'),
            'first_seen' => '2026-11-01', 'last_seen' => '2026-11-01']);
        $this->get('/ledger/direct/reps/'.$this->rep->id.'/customers/'.$file->id)->assertNotFound();
        $store = SaveDirectCustomer::run(['name' => 'Cedar Store'], null);
        $this->get('/ledger/direct/reps/999999/customers/'.$store->id)->assertNotFound();
        $this->get('/ledger/direct/reps/0/customers/'.$store->id)->assertOk()->assertSee('Unassigned');

        $viewer = User::factory()->create();
        $this->actingAs($viewer)->get('/ledger/direct/reps/'.$this->rep->id.'/customers/'.$store->id)->assertForbidden();
    }
}
