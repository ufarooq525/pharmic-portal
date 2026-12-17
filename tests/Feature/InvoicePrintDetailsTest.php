<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Role;
use App\Modules\Billing\Models\DummyInvoice;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Ledger\Support\Account;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InvoicePrintDetailsTest extends TestCase
{
    use RefreshDatabase;

    private array $draft;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-11-25');
        $this->actingAs(User::firstOrFail());
        $d = Distributor::whereName('Irfan Enterprises')->firstOrFail();
        $d->update(['opening_balance' => 1000.05]);
        Account::forget();
        $this->draft = ['account' => 'd:'.$d->id, 'kind' => 'invoice', 'action' => 'issue', 'issued_on' => '2026-11-10',
            'lines' => [['product_id' => Product::whereCode('GYN')->firstOrFail()->id, 'units' => 2,
                'batch_number' => 'Lot-017', 'expiry_date' => '2028-03-31']]];
    }

    public function test_print_keeps_issue_time_balances_and_checks_current_permissions(): void
    {
        $payment = ['account' => $this->draft['account'], 'paid_on' => '2026-11-10', 'amount' => 1100.15, 'method' => 'cash'];
        $this->post('/ledger/payments', $payment)->assertSessionHasNoErrors();
        $html = $this->postJson('/invoices/preview', $this->draft)->assertOk()->json('breakdown');
        $this->assertStringContainsString('Batch Lot-017', $html);
        $this->post('/invoices', $this->draft)->assertSessionHasNoErrors();
        $invoice = Invoice::sole();
        $closing = round($invoice->total - 100.10, 2);
        $this->assertEquals($closing, $invoice->print_snapshot['balance_at_issue']['closing']);
        $this->assertArrayNotHasKey('print_snapshot', $invoice->toArray());
        $this->post('/ledger/payments', ['amount' => 25, 'paid_on' => '2026-11-12'] + $payment)->assertSessionHasNoErrors();
        $url = '/invoices/'.$invoice->id.'/print';
        $this->get($url)->assertOk()->assertSee('Batch Lot-017')->assertSee('Expiry 31-03-2028')
            ->assertSee('Previous balance')->assertSee('100.10 in advance')->assertSee('Net balance')
            ->assertSee(fmt_rs($closing, 2))->assertDontSee('Cash received');
        $role = Role::create(['name' => 'Invoice print only']);
        DB::table('role_permission')->insert(['role_id' => $role->id, 'permission' => 'invoices.view']);
        $this->actingAs(User::factory()->withRole($role)->create())->get($url)->assertOk()
            ->assertSee('Lot-017')->assertDontSee('Previous balance')->assertDontSee('Net balance')->assertDontSee('100.10 in advance');
    }

    public function test_correction_retains_original_batch_on_credit_only_and_recalculates_replacement_balance(): void
    {
        $this->post('/invoices', $this->draft)->assertSessionHasNoErrors();
        $original = Invoice::sole();
        $this->get('/invoices?period=2026-11&correct='.$original->id)->assertOk()->assertSee('value="Lot-017"', false);
        $this->get('/invoices?period=2026-11&duplicate='.$original->id)->assertOk()->assertDontSee('value="Lot-017"', false);
        $this->draft['lines'][0]['batch_number'] = 'Lot-019';
        $this->post('/invoices', ['corrects' => $original->id, 'correction_reason' => 'Wrong lot'] + $this->draft)->assertSessionHasNoErrors();
        $note = $original->fresh()->creditNote;
        $this->get('/invoices/'.$note->id.'/print')->assertOk()->assertSee('Lot-017')->assertDontSee('Account at issue');
        $new = Invoice::where('replaces_id', $original->id)->sole();
        $this->assertEquals(1000.05, $new->print_snapshot['balance_at_issue']['previous']);
        $this->get('/invoices/'.$new->id.'/print')->assertOk()->assertSee('Lot-019')->assertSee('Account at issue');
    }

    public function test_line_errors_dummy_and_legacy_print(): void
    {
        $bad = $this->draft;
        $bad['lines'][] = ['batch_number' => str_repeat('x', 51), 'expiry_date' => '2028-02-31'] + $bad['lines'][0];
        $this->post('/invoices', $bad)->assertSessionHasErrors(['lines.1.batch_number', 'lines.1.expiry_date']);
        $this->post('/invoices/dummy', ['kind' => 'dummy'] + $this->draft)->assertSessionHasNoErrors();
        $this->get('/invoices/dummy/'.DummyInvoice::sole()->number.'/print')->assertOk()->assertSee('Lot-017')
            ->assertSee('Expiry 31-03-2028')->assertDontSee('Net balance');
        $this->assertDatabaseCount('invoices', 0);
        $this->post('/invoices', $this->draft)->assertSessionHasNoErrors();
        $old = Invoice::sole();
        $old->update(['print_snapshot' => null]);
        $old->lines()->update(['batch_number' => null, 'expiry_date' => null]);
        $this->get('/invoices/'.$old->id.'/print')->assertOk()->assertDontSee('Batch Lot')->assertDontSee('Expiry')->assertDontSee('Net balance');
    }
}
