<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Ledger\Models\CashChallan;
use App\Modules\Ledger\Models\Payment;
use App\Modules\Sales\Support\MonthLock;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Cash a salesman collected stays in their hands until the office marks the challan received. */
class SalesmanCashTest extends TestCase
{
    use RefreshDatabase;

    private string $account;

    protected function setUp(): void
    {
        parent::setUp();
        MonthLock::forget();
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-11-25 10:00:00');
        $this->account = 'd:'.Distributor::whereName('Irfan Enterprises')->firstOrFail()->id;
    }

    protected function tearDown(): void
    {
        MonthLock::forget();
        parent::tearDown();
    }

    private function collect(User $by, float $amount, string $on, string $method = 'cash'): void
    {
        $this->post('/ledger/payments', ['account' => $this->account, 'paid_on' => $on, 'amount' => $amount, 'method' => $method,
            'collected_by' => $by->id, 'reference' => 'R'.$amount])->assertSessionHasNoErrors();
    }

    public function test_a_salesman_hands_in_cash_on_a_challan_and_the_office_clears_it(): void
    {
        $salesman = User::factory()->role('salesman')->create(['name' => 'Asad Salesman']);
        $other = User::factory()->role('salesman')->create(['name' => 'Bilal Salesman']);
        $accountant = User::factory()->role('accountant')->create(['name' => 'Office Accountant']);

        $this->actingAs($salesman);
        $this->collect($salesman, 1500, '2026-11-20');
        $this->collect($salesman, 2500, '2026-11-24');
        $this->collect($salesman, 9000, '2026-11-24', 'bank');   // never in the salesman's hands
        $this->get('/ledger/cash?period=2026-11')->assertOk()
            ->assertSee('Asad Salesman · Cash ledger')->assertDontSee('Cash in hand by salesman')
            ->assertSee('Rs 4,000.00 collected and not on a challan yet');

        // A salesman can't make a challan for someone else, or mark their own received.
        $this->post('/ledger/cash/challans', ['salesman' => $other->id, 'challan_date' => '2026-11-25'])->assertForbidden();
        $this->post('/ledger/cash/challans', ['salesman' => $salesman->id, 'challan_date' => '2026-11-25'])->assertSessionHasNoErrors();
        $challan = CashChallan::sole();
        $this->assertSame(['CC-2611-0001', 4000.0, 2], [$challan->number, $challan->amount, $challan->payments()->count()]);
        $this->post('/ledger/cash/challans/'.$challan->id.'/receive')->assertForbidden();
        $this->get('/ledger/cash/challans/'.$challan->id.'/print')->assertOk()->assertSee('CC-2611-0001')->assertSee('4,000.00')->assertSee('Received by (office)');
        $this->post('/ledger/cash/challans', ['salesman' => $salesman->id, 'challan_date' => '2026-11-25'])->assertSessionHasErrors('challan_date');

        // Cash on a challan can't be removed from the ledger.
        $this->actingAs($accountant);
        $this->delete('/ledger/payments/'.Payment::where('amount', 1500)->value('id'))->assertSessionHasErrors('payment');
        $this->get('/ledger/cash?period=2026-11&salesman='.$salesman->id)->assertOk()
            ->assertSeeInOrder(['Cash in hand by salesman', 'Asad Salesman', '4,000.00', '0.00', '4,000.00', '4,000.00'])
            ->assertSee('Waiting for the office');
        $this->post('/ledger/cash/challans/'.$challan->id.'/receive')->assertSessionHasNoErrors();
        $this->assertNotNull($challan->fresh()->received_at);
        $this->assertDatabaseHas('activity_logs', ['action' => 'Received cash challan']);
        $this->post('/ledger/cash/challans/'.$challan->id.'/receive')->assertSessionHasErrors('challan');
        $this->delete('/ledger/cash/challans/'.$challan->id)->assertSessionHasErrors('challan');

        // The salesman's ledger: 1,500 + 2,500 + 700 collected, 4,000 handed in, 700 left. A day's cash comes before its challan.
        $this->collect($salesman, 700, '2026-11-25');
        $this->get('/ledger/cash?period=2026-11&salesman='.$salesman->id)->assertOk()
            ->assertSeeInOrder(['Opening', 'Collected from Irfan Enterprises', '1,500.00', '1,500.00', '2,500.00', '4,000.00',
                '700.00', '4,700.00', 'Challan CC-2611-0001 received', '4,000.00', '700.00'])
            ->assertSee('Received');

        // A new open challan can be cancelled: its cash goes back in hand.
        $this->post('/ledger/cash/challans', ['salesman' => $salesman->id, 'challan_date' => '2026-11-25'])->assertSessionHasNoErrors();
        $open = CashChallan::latest('id')->firstOrFail();
        $this->assertSame('CC-2611-0002', $open->number);
        $this->delete('/ledger/cash/challans/'.$open->id)->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('cash_challans', ['id' => $open->id]);
        $this->assertNull(Payment::where('amount', 700)->value('cash_challan_id'));
    }

    public function test_challan_tabs_filter_all_dates_and_respect_the_collector(): void
    {
        $staff = User::factory()->role('accountant')->create();
        $salesman = User::factory()->role('salesman')->create();
        $other = User::factory()->role('salesman')->create();
        $this->actingAs($staff);
        $this->collect($salesman, 400, '2026-11-21');
        $this->post('/ledger/cash/challans', ['salesman' => $salesman->id, 'challan_date' => '2026-11-22'])
            ->assertRedirect(route('ledger.cash', ['view' => 'challans', 'salesman' => $salesman->id, 'period' => '2026-11']));
        $challan = CashChallan::sole();
        $url = '/ledger/cash?view=challans&period=2026-10&salesman='.$salesman->id;
        $this->get($url.'&status=waiting')->assertOk()->assertSee($challan->number)->assertSee('Mark received')
            ->assertDontSee('id="cash-ledger-h"', false);
        $this->get($url.'&status=received')->assertDontSee($challan->number);
        $this->actingAs($other)->get($url)->assertDontSee($challan->number)->assertDontSee('Cash in hand by salesman');
        $this->actingAs($salesman)->get($url)->assertSee($challan->number)->assertDontSee('Mark received');
        $this->actingAs($staff)->post('/ledger/cash/challans/'.$challan->id.'/receive')->assertSessionHasNoErrors();
        $this->get($url.'&status=received')->assertSee($challan->number)->assertDontSee('Mark received');
        $this->get($url.'&status=waiting')->assertDontSee($challan->number);
    }

    public function test_waiting_challans_are_found_even_beyond_the_latest_fifty(): void
    {
        $salesman = User::factory()->role('salesman')->create();
        $this->actingAs($salesman);
        foreach (range(1, 51) as $i) {
            CashChallan::create(['number' => 'CC-test-'.$i, 'collected_by' => $salesman->id,
                'challan_date' => '2026-11-21', 'amount' => 100, 'created_by' => $salesman->id,
                'received_at' => $i === 1 ? null : now()]);
        }
        $url = '/ledger/cash?view=challans';
        $this->get($url)->assertOk()->assertSee('Challans (1 waiting)')->assertSee('page=2');
        $this->get($url.'&status=waiting')->assertOk()->assertSee('CC-test-1<', false)->assertDontSee('CC-test-51');
        $this->get($url.'&page=2')->assertOk()->assertSee('CC-test-1<', false);
    }

    public function test_a_closed_month_cannot_get_a_challan(): void
    {
        $salesman = User::factory()->role('salesman')->create();
        $this->actingAs(User::firstOrFail());
        $this->collect($salesman, 1000, '2026-10-20');
        $this->post('/months/2026-10/close')->assertSessionHasNoErrors();
        MonthLock::forget();
        $this->post('/ledger/cash/challans', ['salesman' => $salesman->id, 'challan_date' => '2026-10-31'])->assertSessionHasErrors();
        $this->assertDatabaseCount('cash_challans', 0);
    }
}
