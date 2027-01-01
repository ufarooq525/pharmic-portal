<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Actions\SaveDirectCustomer;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Ledger\Models\Payment;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StatementControlsTest extends TestCase
{
    use RefreshDatabase;

    private string $account;

    private int $rep;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-11-25 10:00:00');
        $this->actingAs(User::firstOrFail());
        $this->rep = MedicalRep::where('is_active', true)->firstOrFail()->id;
        $this->account = 'c:'.SaveDirectCustomer::run(['name' => 'Test Clinic'], $this->rep)->id;
    }

    public function test_historical_statement_links_preserve_account_and_directory_filters(): void
    {
        $query = ['period' => '2026-11', 'search' => 'Clinic', 'type' => 'customer', 'account' => $this->account];
        $dates = ['from' => '2026-10-01', 'to' => '2026-10-12'];
        $this->get(route('ledger.index', $query + $dates + ['entry' => 'payment']))->assertOk()
            ->assertSee('Settled on 12 Oct 2026')->assertSee('Today · Rs 0.00 settled')
            ->assertSee('View all history')->assertSee(route('ledger.index', $query + ['range' => 'all']))
            ->assertSee('Show all transactions')->assertSee(route('ledger.index', $query + $dates))
            ->assertSee(route('ledger.export', ['period' => '2026-11', 'account' => $this->account] + $dates + ['entry' => 'payment']))
            ->assertSee('popovertarget="account-actions"', false)->assertSee('Sales by rep');
    }

    public function test_receipt_reference_and_available_amount_follow_the_selected_receipt(): void
    {
        $this->post('/ledger/payments', [
            'account' => $this->account, 'amount' => '123.45', 'method' => 'bank',
            'paid_on' => '2026-10-20', 'allocation' => 'account', 'reference' => 'TEST <123>',
        ])->assertSessionHasNoErrors();
        $id = Payment::latest('id')->firstOrFail()->id;
        $query = ['period' => '2026-11', 'account' => $this->account, 'range' => 'last', 'entry' => 'payment'];
        $this->get(route('ledger.index', $query))->assertOk()
            ->assertSee('No open invoices today')->assertDontSee('Match invoices');
        $this->post('/invoices', [
            'account' => $this->account, 'kind' => 'invoice', 'issued_on' => '2026-11-05', 'action' => 'issue',
            'medical_rep_id' => $this->rep, 'lines' => [['product_id' => Product::whereCode('GYN')->firstOrFail()->id, 'units' => 10]],
        ])->assertSessionHasNoErrors();

        $url = route('ledger.index', $query + ['match' => $id]);
        $this->get(route('ledger.index', $query))->assertOk()->assertSee($url.'#match-form');
        $this->get($url)->assertOk()->assertSee('Payment matches through 31-10-2026')
            ->assertSeeInOrder(['Match receipt #'.$id, 'Rs 123.45 available', 'Received 20-10-2026', 'TEST <123>', 'takes effect today, 25-11-2026', 'Left on account'])
            ->assertSee('data-billed="2026-11-05"', false)->assertSee('Only payments matched to a rep')
            ->assertDontSee('TEST <123>', false);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('invoice_allocations', 0);
    }
}
