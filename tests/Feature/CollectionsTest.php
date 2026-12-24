<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Actions\SaveDirectCustomer;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Ledger\Models\Payment;
use App\Modules\Ledger\Support\PaymentSplit;
use App\Modules\Sales\Actions\CloseMonth;
use App\Modules\Sales\Support\MonthLock;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CollectionsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Customer $customer;

    private string $account;

    private int $rep;

    private int $other;

    private int $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        MonthLock::forget();
        $this->travelTo('2026-11-25 10:00:00');
        $this->actingAs($this->owner = User::firstOrFail());
        [$this->rep,$this->other] = MedicalRep::where('is_active', true)->orderBy('id')->limit(2)->pluck('id')->all();
        $this->product = Product::whereCode('GYN')->firstOrFail()->id;
        $this->customer = SaveDirectCustomer::run(['name' => 'Phase Five Clinic'], $this->rep);
        $this->account = 'c:'.$this->customer->id;
    }

    protected function tearDown(): void
    {
        MonthLock::forget();
        parent::tearDown();
    }

    private function issue(string $date = '2026-11-05', ?string $account = null, array $lines = [], string $kind = 'invoice'): Invoice
    {
        $this->post('/invoices', ['account' => $account ?? $this->account, 'kind' => $kind, 'issued_on' => $date, 'action' => 'issue',
            'medical_rep_id' => $this->rep, 'lines' => $lines ?: [['product_id' => $this->product, 'units' => 10]]])->assertSessionHasNoErrors();

        return Invoice::latest('id')->firstOrFail();
    }

    private function pay(float $amount, array $fields = []): Payment
    {
        $this->post('/ledger/payments', $fields + ['amount' => $amount, 'method' => 'cash', 'account' => $this->account, 'paid_on' => '2026-11-15'])->assertSessionHasNoErrors();

        return Payment::latest('id')->firstOrFail();
    }

    public function test_oldest_first_overpayment_and_claims_do_not_duplicate_ledger_credits(): void
    {
        $later = $this->issue('2026-11-08');
        $first = $this->issue();
        $p = $this->pay($first->total + 125.10);
        $this->assertDatabaseHas('invoice_allocations', ['payment_id' => $p->id, 'invoice_id' => $first->id, 'paisa' => PaymentSplit::paisa($first->total)]);
        $this->assertDatabaseHas('invoice_allocations', ['payment_id' => $p->id, 'invoice_id' => $later->id, 'paisa' => 12510]);
        $this->pay(50, ['type' => 'discount_claim']);
        $s = $this->get('/ledger?period=2026-11&account='.$this->account)->assertOk()->assertSee('Partly paid')->viewData('statement');
        $this->assertEquals(round($later->total - 175.10, 2), $s['closing']);
        $over = $this->pay($later->total);
        $this->get('/ledger?period=2026-11&account='.$this->account)->assertOk()->assertViewHas('unmatched', fn ($u) => $u[$over->id]['free'] === 12510);
        $this->get('/ledger/direct?period=2026-11')->assertOk()->assertViewHas('totals', fn ($t) => round($t->closing, 2) == -175.10);
        $this->delete('/ledger/payments/'.$over->id)->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('invoice_allocations', ['payment_id' => $over->id]);
        $this->assertDatabaseCount('invoice_allocations', 2);
    }

    public function test_home_traces_each_claim_total_to_the_accounts_it_came_from(): void
    {
        $this->issue();
        $this->pay(300, ['type' => 'discount_claim']);
        $this->pay(200, ['type' => 'discount_claim']);
        $this->pay(40, ['type' => 'bonus_claim']);
        $distributor = Distributor::where('is_direct', false)->orderBy('id')->firstOrFail();
        $this->pay(1000, ['type' => 'discount_claim', 'account' => 'd:'.$distributor->id]);
        $this->pay(5000);

        $home = $this->get(route('dashboard', ['period' => '2026-11']))->assertOk();
        $claims = $home->viewData('business')['claimsByAccount'];
        $this->assertEquals([['d:'.$distributor->id, 1, 1000], [$this->account, 2, 500]],
            $claims['discount_claim']->map(fn ($c) => [$c->account, (int) $c->entries, (float) $c->amount])->all());
        $this->assertEquals(40, (float) $claims['bonus_claim']->sole()->amount);
        $this->assertArrayNotHasKey('payment', $claims->all());
        $home->assertSee('Discount claims by account')->assertSee('Phase Five Clinic')->assertSee($distributor->name);

        // Without the ledger permission the totals stay, the accounts do not.
        $this->actingAs(User::factory()->role('data_entry')->create());
        $this->get(route('dashboard', ['period' => '2026-11']))->assertOk()->assertDontSee('Discount claims by account')
            ->assertViewHas('business', fn ($b) => $b['claimsByAccount']->isEmpty());
    }

    public function test_manual_matches_are_atomic_and_limited_to_the_same_account_and_available_money(): void
    {
        $a = $this->issue();
        $b = $this->issue('2026-11-06');
        $foreign = 'd:'.Distributor::sendsFiles()->firstOrFail()->id;
        $c = $this->issue('2026-11-02', $foreign);
        $data = ['account' => $this->account, 'paid_on' => '2026-11-05', 'method' => 'bank', 'allocation' => 'manual', 'amount' => 100];
        foreach ([[$c->id => 25], [$a->id => 101], [$b->id => 20], []] as $matches) {
            $this->post('/ledger/payments', $data + ['matches' => $matches])->assertSessionHasErrors('matches');
        }
        $this->assertDatabaseCount('payments', 0);
        $this->pay(100, ['allocation' => 'manual', 'matches' => [$b->id => '30.10', $a->id => 40]]);
        $this->pay(100, ['account' => $foreign]);
        $this->assertDatabaseHas('invoice_allocations', ['invoice_id' => $c->id, 'paisa' => 10000]);
        $this->assertDatabaseHas('invoice_allocations', ['invoice_id' => $b->id, 'paisa' => 3010]);
        $this->get('/ledger/direct?period=2026-11')->assertOk()->assertDontSee($c->number)->assertSee('29.90');
    }

    public function test_shared_invoice_uses_credited_products_and_keeps_collection_separate(): void
    {
        $this->assertSame([1 => 300000, 2 => 200000], PaymentSplit::shares(500000, [1 => 600000, 2 => 400000]));
        $this->assertSame([2 => 1], PaymentSplit::shares(1, [1 => 2, 2 => 3]));
        $this->assertSame([1 => 1], PaymentSplit::shares(1, [3 => 10, 1 => 10]));
        $this->assertSame(99999999900, array_sum(PaymentSplit::shares(99999999900, [1 => 75000000000, 2 => 65000000000])));
        $second = Product::whereCode('PRO')->firstOrFail()->id;
        $this->put('/customers/'.$this->customer->id.'/products', ['starts_on' => '2026-11-01', 'changes' => [$second => $this->other]])->assertSessionHasNoErrors();
        $bill = $this->issue(lines: [['product_id' => $this->product, 'units' => 5], ['product_id' => $second, 'units' => 2]]);
        $collector = User::factory()->role('salesman')->create();
        $receipt = $this->pay(101.01, ['collected_by' => $collector->id]);
        $weights = $bill->lines->mapWithKeys(fn ($l) => [$l->credited_rep_id => PaymentSplit::paisa($l->total)])->all();
        $expected = PaymentSplit::shares(10101, $weights);
        $this->assertCount(2, $expected);
        foreach ($expected as $id => $amount) {
            $this->assertDatabaseHas('invoice_allocations', ['payment_id' => $receipt->id, 'medical_rep_id' => $id, 'paisa' => $amount]);
        }
        $this->assertSame($this->owner->id, $receipt->recorded_by);
        $this->get('/ledger/direct?from=2026-11-10&to=2026-11-20&rep='.$this->rep.'&collector='.$collector->id.'&search=Phase')
            ->assertOk()->assertSee($collector->name)->assertViewHas('share', fn ($v) => $v == $weights[$this->rep] - $expected[$this->rep])
            ->assertViewHas('totals', fn ($s) => $s->opening == $bill->total)
            ->assertViewHas('activity', fn ($page) => $page->total() === 1 && round($page->first()->balance, 2) === round($bill->total - 101.01, 2));
        $this->pay(round($bill->total - 101.01, 2));
        $this->get('/ledger/direct?period=2026-11&rep='.$this->other)->assertOk()->assertViewHas('share', fn ($v) => $v == 0);
    }

    public function test_unmatched_advance_can_be_linked_today_without_rewriting_history(): void
    {
        $advance = $this->pay(250, ['paid_on' => '2026-10-20']);
        $bill = $this->issue();
        $this->pay(100, ['allocation' => 'account']);
        $this->assertDatabaseCount('invoice_allocations', 0);
        CloseMonth::run(CarbonImmutable::parse('2026-10-01'), $this->owner);
        $url = '/ledger/payments/'.$advance->id.'/match';
        $this->post($url, ['account' => $this->account])->assertSessionHasNoErrors();
        $this->post($url, ['account' => $this->account])->assertSessionHasErrors('matches');
        $this->assertDatabaseCount('payments', 2);
        $this->assertDatabaseHas('invoice_allocations', ['invoice_id' => $bill->id, 'paisa' => 25000, 'applied_on' => '2026-11-25']);
        $this->get('/ledger?account='.$this->account.'&from=2026-11-01&to=2026-11-21')->assertOk()->assertViewHas('bills', fn ($b) => $b[$bill->id]['paid'] === 0);
        $this->get('/ledger?account='.$this->account.'&period=2026-11')->assertOk()->assertViewHas('statement', fn ($s) => $s['closing'] == round($bill->total - 350, 2));
    }

    public function test_credit_note_releases_payment_on_its_own_date_only(): void
    {
        $bill = $this->issue();
        $receipt = $this->pay(300);
        $this->post('/invoices/'.$bill->id.'/cancel', ['reason' => 'Wrong quantity'])->assertSessionHasNoErrors();
        $next = $this->issue('2026-11-25');
        $this->get('/ledger?account='.$this->account.'&from=2026-11-01&to=2026-11-24')->assertOk()
            ->assertViewHas('receipts', fn ($r) => $r[$receipt->id]['free'] === 0);
        $this->get('/ledger?account='.$this->account.'&period=2026-11')->assertOk()
            ->assertViewHas('receipts', fn ($r) => $r[$receipt->id]['free'] === 30000);
        $this->assertDatabaseMissing('invoice_allocations', ['invoice_id' => $next->id]);
        $this->post('/ledger/payments/'.$receipt->id.'/match', ['account' => $this->account])->assertSessionHasNoErrors();
        $this->get('/ledger/direct?period=2026-11&rep='.$this->rep)->assertOk()->assertViewHas('share', fn ($share) => $share === PaymentSplit::paisa($next->total) - 30000);
    }

    public function test_standalone_returns_and_unassigned_sales_are_not_charged_to_the_default_rep(): void
    {
        $this->customer->update(['opening_balance' => 600]);
        $this->post('/invoices', ['account' => $this->account, 'kind' => 'invoice', 'issued_on' => '2026-11-04',
            'medical_rep' => 'none', 'action' => 'issue', 'lines' => [['product_id' => $this->product, 'units' => 10]]])->assertSessionHasNoErrors();
        $bill = Invoice::firstOrFail();
        $this->issue(kind: 'return');
        $this->pay(123);
        $this->assertDatabaseHas('invoice_allocations', ['invoice_id' => $bill->id, 'medical_rep_id' => null, 'paisa' => 12300]);
        $this->get('/ledger/direct?period=2026-11&rep=0&customer='.$this->customer->id)->assertOk()
            ->assertViewHas('share', fn ($share) => $share === PaymentSplit::paisa($bill->total) - 12300)
            ->assertViewHas('totals', fn ($s) => $s->opening == 600 && round($s->closing, 2) == 477)
            ->assertViewHas('activity', fn ($page) => $page->total() === 2);
        $this->get('/ledger/direct?period=2026-11&rep='.$this->rep)->assertOk()->assertViewHas('share', fn ($value) => $value === 0);
    }

    public function test_permissions_and_closed_month_block_unauthorised_matching(): void
    {
        $receipt = $this->pay(250, ['allocation' => 'account']);
        $this->issue();
        $url = '/ledger/payments/'.$receipt->id.'/match';
        $foreign = Distributor::sendsFiles()->firstOrFail()->id;
        $this->post($url, ['account' => 'd:'.$foreign])->assertNotFound();
        $this->actingAs(User::factory()->role('salesman')->create(['distributor_ids' => [$foreign]]));
        $this->get('/ledger/direct')->assertNotFound();
        $this->actingAs(User::factory()->role('medical_rep')->create(['medical_rep_id' => $this->rep]));
        $this->post($url, ['account' => $this->account])->assertForbidden();
        $this->actingAs($this->owner);
        CloseMonth::run(CarbonImmutable::parse('2026-11-01'),$this->owner);
        $this->post($url,['account' => $this->account])->assertSessionHasErrors('month');
        $this->assertDatabaseCount('invoice_allocations',0);
    }
}
