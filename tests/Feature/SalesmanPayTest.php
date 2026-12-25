<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Role;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Actions\SaveDirectCustomer;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Sales\Models\ClosedMonth;
use App\Modules\Sales\Support\MonthLock;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Rep payroll → Salesmen: pay each salesman's per-pack incentive, up to what is due. */
class SalesmanPayTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $asad;

    private Customer $direct;

    private Product $gyn;

    private MedicalRep $rep;

    protected function setUp(): void
    {
        parent::setUp();
        MonthLock::forget();
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-11-25 10:00:00');
        $this->actingAs($this->owner = User::firstOrFail());
        $this->rep = MedicalRep::where('is_active', true)->orderBy('id')->firstOrFail();
        $this->gyn = Product::whereCode('GYN')->firstOrFail();
        $this->direct = app(SaveDirectCustomer::class)->handle(['name' => 'Direct store'], $this->rep->id);
        $this->asad = User::factory()->withRole(Role::where('name', 'Salesman')->firstOrFail())->create(['name' => 'Asad Salesman']);

        $rate = $this->gyn->rateOn(now()->toImmutable());
        $this->post(route('products.rates', $this->gyn), ['effective_from' => '2026-11-01', 'salesman_per_pack' => 10] + collect($rate->only([
            'exfp_price', 'trade_price', 'cost_price', 'sales_tax_rate', 'withholding_tax_rate', 'incentive_rate', 'bonus_buy', 'bonus_free',
        ]))->map(fn ($v) => $v ?? 0)->all())->assertSessionHasNoErrors();
        $this->put(route('customers.salesmen.update', $this->direct), ['starts_on' => '2026-11-01', 'changes' => [$this->gyn->id => $this->asad->id]])
            ->assertSessionHasNoErrors();
        $this->post('/invoices', ['account' => 'c:'.$this->direct->id, 'issued_on' => '2026-11-10', 'kind' => 'invoice', 'medical_rep' => $this->rep->id, 'action' => 'issue',
            'lines' => [['product_id' => $this->gyn->id, 'units' => 12]]])->assertSessionHasNoErrors();
    }

    protected function tearDown(): void
    {
        MonthLock::forget();
        parent::tearDown();
    }

    private function pay(float $amount, float $expected, ?string $token = null, string $period = '2026-11'): TestResponse
    {
        return $this->post(route('payroll.salesmen.record', $this->asad), ['period' => $period, 'paid_on' => '2026-11-25', 'amount' => $amount,
            'method' => 'cash', 'reference' => 'Voucher 7', 'token' => $token ?? (string) Str::uuid(), 'expected_due' => $expected]);
    }

    public function test_a_salesman_is_paid_up_to_what_is_due_and_the_slip_lists_the_payments(): void
    {
        // 12 packs × Rs 10.
        $this->get('/payroll/salesmen?period=2026-11')->assertOk()
            ->assertSee('1 salesman<', false)->assertSeeInOrder(['Asad Salesman', '12', '120.00', '0.00', '120.00', 'Unpaid'])->assertSee('Record payment');

        $token = (string) Str::uuid();
        $this->pay(50, 120, $token)->assertRedirect('/payroll/salesmen?period=2026-11')->assertSessionHas('status', 'Payment of Rs 50.00 recorded for Asad Salesman.');
        $this->assertDatabaseHas('salesman_payments', ['user_id' => $this->asad->id, 'period' => '2026-11-01', 'amount' => 50, 'recorded_by' => $this->owner->id]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'Recorded salesman incentive payment']);

        // The same form sent twice, a stale due and more than is due are all refused.
        $this->pay(50, 120, $token)->assertSessionHasErrors('amount');
        $this->pay(10, 120)->assertSessionHasErrors('amount');
        $this->pay(80, 70)->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('salesman_payments', 1);

        $this->get('/payroll/salesmen?period=2026-11')->assertOk()->assertSeeInOrder(['Asad Salesman', '120.00', '50.00', '70.00', 'Part paid']);
        $this->get(route('payroll.salesmen.slip', [$this->asad, 'period' => '2026-11']))->assertOk()
            ->assertSee('Salesman incentive · November 2026')->assertSeeInOrder(['Rs 120.00', 'Rs 50.00', 'Rs 70.00'])->assertSee('Voucher 7');
        $this->get(route('payroll.salesmen.slip', [$this->asad, 'period' => '2026-11', 'format' => 'pdf']))->assertOk();

        $this->pay(70, 70)->assertSessionHasNoErrors();
        $this->get('/payroll/salesmen?period=2026-11')->assertOk()->assertSeeInOrder(['Asad Salesman', '120.00', '120.00', '0.00', 'Paid'])
            ->assertDontSee('#record-salesman-pay', false);
    }

    public function test_a_closed_month_takes_no_payment_and_people_without_payroll_rights_are_refused(): void
    {
        $viewer = User::factory()->role('viewer')->create();
        $this->actingAs($viewer)->get('/payroll/salesmen?period=2026-11')->assertForbidden();
        $this->actingAs($viewer)->post(route('payroll.salesmen.record', $this->asad), [])->assertForbidden();

        $this->actingAs($this->owner);
        ClosedMonth::create(['period' => '2026-11-01', 'closed_by' => $this->owner->id, 'closed_at' => now()]);
        MonthLock::forget();
        $this->get('/payroll/salesmen?period=2026-11')->assertOk()->assertSee('Closed month.')->assertDontSee('Record payment');
        $this->pay(50, 120)->assertSessionHasErrors();
        $this->assertDatabaseCount('salesman_payments', 0);
    }
}
