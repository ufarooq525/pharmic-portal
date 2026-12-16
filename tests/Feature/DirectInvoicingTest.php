<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Ledger\Repositories\LedgerRepository;
use App\Modules\Ledger\Support\Account;
use App\Modules\Payroll\Repositories\PayrollRepository;
use App\Modules\Sales\Models\SaleLine;
use App\Modules\Sales\Models\StockMovement;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The company's own customers: added by hand, invoiced directly, with a ledger and rep incentive of their own. */
class DirectInvoicingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-10-25 10:00:00');
    }

    private function owner(): User
    {
        return User::whereHas('role', fn ($q) => $q->where('is_owner', true))->firstOrFail();
    }

    public function test_a_direct_customer_is_added_invoiced_paid_and_earns_the_rep_incentive(): void
    {
        $rep = MedicalRep::orderBy('id')->value('id');
        $gyn = Product::where('code', 'GYN')->value('id');
        $accounts = User::factory()->role('accounts')->create();
        $this->actingAs($accounts);

        $this->post('/customers/direct', ['name' => 'Al Shifa Pharmacy', 'area' => 'Saidu Sharif', 'phone' => '03001234567', 'rep' => $rep])->assertSessionHasNoErrors();
        $customer = Customer::where('name', 'Al Shifa Pharmacy')->firstOrFail();
        $this->assertTrue($customer->distributor->is_direct);
        $this->assertSame([$rep], $customer->medicalReps()->pluck('medical_reps.id')->all());
        $this->post('/customers/direct', ['name' => 'Al Shifa Pharmacy', 'area' => 'Saidu Sharif'])->assertSessionHasErrors('name');

        $to = 'c:'.$customer->id;
        $this->post('/invoices', ['account' => $to, 'kind' => 'invoice', 'issued_on' => '2026-10-12', 'reference' => 'ORD-7', 'action' => 'issue',
            'lines' => [['product_id' => $gyn, 'units' => 10, 'bonus' => 2]]])->assertSessionHasNoErrors();
        $invoice = Invoice::firstOrFail();
        $this->assertSame($customer->id, $invoice->customer_id);
        $this->assertSame($rep, $invoice->medical_rep_id);   // the customer's own rep, as none was picked

        // It counts as a sale in the reports, earns the rep's incentive, and stock goes out.
        $sale = SaleLine::where('invoice_id', $invoice->id)->firstOrFail();
        $this->assertSame([10.0, 2.0], [(float) $sale->units, (float) $sale->bonus_units]);
        $this->assertGreaterThan(0, (float) $sale->incentive);
        $pay = app(PayrollRepository::class)->month(CarbonImmutable::parse('2026-10-01'), $rep)[0];
        $this->assertEqualsWithDelta((float) $sale->incentive, $pay['incentive'], 0.01);
        $this->assertEqualsWithDelta(-12, (float) StockMovement::where('invoice_id', $invoice->id)->sum('units'), 0.01);
        $this->get('/reports/sales?period=2026-10')->assertOk()->assertSee('Gynofol');

        // Their own ledger: the invoice, a return, and a payment.
        $this->post('/invoices', ['account' => $to, 'kind' => 'return', 'issued_on' => '2026-10-20', 'action' => 'issue', 'lines' => [['product_id' => $gyn, 'units' => 2]]])->assertSessionHasNoErrors();
        $this->post('/ledger/payments', ['account' => $to, 'paid_on' => '2026-10-22', 'amount' => 3000, 'method' => 'cash'])->assertSessionHasNoErrors();
        $s = app(LedgerRepository::class)->statement(Account::fromKey($to, null), \App\Modules\Ledger\Support\StatementRange::year(2026));
        $this->assertEqualsWithDelta($invoice->total, $s['debit'], 0.01);
        $this->assertEqualsWithDelta(834 + 4.17 + 3000, $s['credit'], 0.01);
        $this->assertSame(8.0, (float) SaleLine::where('customer_id', $customer->id)->sum('units'));
        $this->get("/ledger?account=$to&period=2026-10")->assertOk()->assertSee('Al Shifa Pharmacy')->assertSee('INV-2610-0001');

        // A from–to statement: the balance on 21 Oct (invoice less the return), then only the payment.
        $range = app(LedgerRepository::class)->statement(Account::fromKey($to, null), \App\Modules\Ledger\Support\StatementRange::fromRequest(\Illuminate\Http\Request::create('/ledger?from=2026-10-21&to=2026-10-22')));
        $this->assertEqualsWithDelta($invoice->total - 834 - 4.17, $range['opening'], 0.01);
        $this->assertCount(1, $range['rows']);
        $this->assertEqualsWithDelta([0, 3000], [$range['debit'], $range['credit']], 0.01);
        $this->assertEqualsWithDelta($range['opening'] - 3000, $range['closing'], 0.01);
        $this->get("/ledger?account=$to&from=2026-10-22&to=2026-10-22")->assertOk()->assertSee('22 Oct 2026')->assertSee('Payment');

        // Claims settle the balance like payments but need no payment method; the statement reads like a ledger book.
        $this->post('/ledger/payments', ['account' => $to, 'paid_on' => '2026-10-22', 'amount' => 165, 'type' => 'discount_claim', 'note' => 'Discount claim for Oct-26'])->assertSessionHasNoErrors();
        $this->post('/ledger/payments', ['account' => $to, 'paid_on' => '2026-10-22', 'amount' => 10, 'type' => 'payment'])->assertSessionHasErrors('method');
        $st = app(LedgerRepository::class)->statement(Account::fromKey($to, null), \App\Modules\Ledger\Support\StatementRange::year(2026));
        $this->assertEqualsWithDelta(165, $st['claims'], 0.001);
        $this->assertEqualsWithDelta(3000, $st['paid'], 0.001);
        $this->get("/ledger?account=$to&year=2026")->assertOk()->assertSee('Discount claim')->assertSee('Type')->assertSee('Narration')->assertSee(' Dr');
        $this->assertStringContainsString('Dr/Cr', $this->get(route('ledger.export', ['account' => $to, 'year' => 2026]))->assertOk()->streamedContent());
        $this->get("/ledger/statement/export?account=$to&from=2026-10-01&to=2026-10-31")->assertOk();

        // The distributor's ledger is not touched.
        $irfan = Distributor::where('name', 'Irfan Enterprises')->firstOrFail();
        $this->assertEqualsWithDelta(0, app(LedgerRepository::class)->statement(new Account($irfan), \App\Modules\Ledger\Support\StatementRange::year(2026))['debit'], 0.01);

        // Cancelling (the owner's permission) takes the sale and the stock back out.
        $this->actingAs($this->owner())->post("/invoices/{$invoice->id}/cancel", ["reason" => "Ordered by mistake"])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(0, SaleLine::where('invoice_id', $invoice->id)->count());
        $this->assertSame(0, StockMovement::where('invoice_id', $invoice->id)->count());
    }

    public function test_direct_sales_send_no_file_and_a_limited_user_bills_only_their_distributors(): void
    {
        $direct = Distributor::direct();
        $this->actingAs($this->owner())->get('/imports?period=2026-10')->assertOk()->assertDontSee('Direct sales');
        $this->get('/dashboard?period=2026-10')->assertOk()->assertDontSee('Direct sales</a>', false);
        $this->get('/invoices?period=2026-10')->assertOk()->assertSee('Direct customers');

        $irfan = Distributor::where('name', 'Irfan Enterprises')->value('id');
        $monal = Distributor::where('name', 'Monal Enterprises')->value('id');
        $limited = User::factory()->role('accounts')->create(['distributor_ids' => [$irfan]]);
        $gyn = Product::where('code', 'GYN')->value('id');
        $line = ['kind' => 'invoice', 'issued_on' => '2026-10-12', 'action' => 'issue', 'lines' => [['product_id' => $gyn, 'units' => 1]]];

        $this->actingAs($limited)->post('/invoices', $line + ['account' => 'd:'.$monal])->assertSessionHasErrors('account');
        $this->post('/invoices', $line + ['account' => 'd:'.$direct->id])->assertSessionHasErrors('account');
        $this->post('/invoices', $line + ['account' => 'd:'.$irfan])->assertSessionHasNoErrors();
        $this->assertSame(1, Invoice::count());
    }

    public function test_an_invoice_needs_a_price_on_its_date_and_a_line_with_units(): void
    {
        $gyn = Product::where('code', 'GYN')->firstOrFail();
        $irfan = 'd:'.Distributor::where('name', 'Irfan Enterprises')->value('id');
        $this->actingAs($this->owner());

        $this->post('/invoices', ['account' => $irfan, 'kind' => 'invoice', 'issued_on' => '2026-10-12', 'action' => 'issue', 'lines' => [['product_id' => $gyn->id, 'units' => 0]]])
            ->assertSessionHasErrors('lines.0.units');
        $this->post('/invoices', ['account' => $irfan, 'kind' => 'invoice', 'issued_on' => '2020-01-01', 'action' => 'issue', 'lines' => [['product_id' => $gyn->id, 'units' => 1]]])
            ->assertSessionHasErrors('invoice');
        $this->post('/invoices', ['account' => $irfan, 'kind' => 'invoice', 'issued_on' => '2026-12-01', 'action' => 'issue', 'lines' => [['product_id' => $gyn->id, 'units' => 1]]])
            ->assertSessionHasErrors('issued_on');
        $this->assertSame(0, Invoice::count());
    }
}
