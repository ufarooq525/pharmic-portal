<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Models\MedicalRep;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceDiscountTest extends TestCase
{
    use RefreshDatabase;

    private array $draft;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-11-28 14:00:00');
        $this->actingAs(User::firstOrFail());
        $account = Distributor::where('name', 'Irfan Enterprises')->firstOrFail();
        $account->update(['opening_balance' => 52130]);
        $this->draft = [
            'account' => 'd:'.$account->id, 'kind' => 'invoice', 'action' => 'issue', 'issued_on' => '2026-11-10',
        ];
        foreach (['GYN' => 408, 'PRO' => 1105] as $code => $tp) {
            $product = Product::whereCode($code)->firstOrFail();
            $product->rates()->update(['trade_price' => $tp, 'sales_tax_rate' => 0, 'withholding_tax_rate' => 0.5]);
            $this->draft['lines'][] = ['product_id' => $product->id, 'units' => 10];
        }
    }

    public function test_sample_invoice_keeps_paisa_through_print_and_ledger(): void
    {
        $this->postJson('/invoices/preview', $this->draft)->assertOk()->assertSee('15,205.65');
        $this->post('/invoices', $this->draft)->assertSessionHasNoErrors();
        $invoice = Invoice::sole();
        $this->assertEquals([0, 15130, 75.65, 15205.65], [$invoice->discount_amount, $invoice->value, $invoice->withholding_tax, $invoice->total]);
        $this->get('/invoices/'.$invoice->id.'/print')->assertOk()->assertSee('15,205.65')->assertDontSee('TP discount');
        $this->get('/invoices?period=2026-11')->assertOk()->assertSee('15,205.65');
        $this->get('/ledger?period=2026-11&account='.$this->draft['account'])->assertOk()->assertSee('67,335.65')->assertSee('75.65');
    }

    public function test_discount_and_tax_are_signed_per_line_and_reversed_exactly_on_correction(): void
    {
        $draft = ['discount_percent' => '10.00'] + $this->draft;
        $this->postJson('/invoices/preview', $draft)->assertOk()->assertSee('1,513.00')->assertSee('13,685.09');
        $this->post('/invoices', $draft)->assertSessionHasNoErrors();
        $invoice = Invoice::sole();
        $this->assertEquals([1513, 13617, 68.09, 13685.09], [$invoice->discount_amount, $invoice->value, $invoice->withholding_tax, $invoice->total]);
        $this->get('/invoices/'.$invoice->id.'/print')->assertOk()->assertSee('TP discount (10%)')->assertSee('13,685.09');
        $this->get('/reports/invoices?period=2026-11')->assertOk()->assertSee('TP discount')->assertSee('1,513.00')->assertSee('13,685.09');
        $csv = $this->get('/reports/invoices/export?period=2026-11')->assertOk()->streamedContent();
        $this->assertStringContainsString('TP discount', $csv);
        $this->assertStringContainsString('13685.09', $csv);
        $this->get('/invoices?period=2026-11&correct='.$invoice->id)->assertOk()->assertSee('value="10" placeholder="0"', false);
        $this->post('/invoices', ['corrects' => $invoice->id, 'correction_reason' => 'Wrong discount', 'discount_percent' => '5.25'] + $draft)->assertSessionHasNoErrors();
        $this->assertEquals(10, $invoice->creditNote->discount_percent);
        $this->assertEquals(-1513, $invoice->creditNote->discount_amount);
        $this->assertEquals([-408, -1105], $invoice->creditNote->lines->pluck('discount_amount')->all());
        $this->assertEquals(5.25, $invoice->replacement->discount_percent);
        $this->post('/invoices', ['kind' => 'return', 'discount_percent' => '5.25'] + $draft)->assertSessionHasNoErrors();
        foreach (['discount_amount', 'sales_tax', 'withholding_tax', 'value', 'total'] as $column) {
            $this->assertEqualsWithDelta(0, Invoice::sum($column), 0.001);
        }
    }

    public function test_direct_customer_discount_excludes_bonus_and_preserves_exfp_incentive(): void
    {
        $this->post('/customers/direct', ['name' => 'Test Pharmacy', 'area' => 'Swat', 'rep' => MedicalRep::firstOrFail()->id])->assertSessionHasNoErrors();
        $this->draft['account'] = 'c:'.Customer::whereName('Test Pharmacy')->sole()->id;
        $product = Product::whereCode('GYN')->firstOrFail();
        $product->rates()->update(['sales_tax_rate' => 5, 'exfp_price' => 325, 'incentive_rate' => 5]);
        $this->draft['lines'] = [['product_id' => $product->id, 'units' => 10, 'bonus' => 2, 'bonus_price' => 50]];
        $this->postJson('/invoices/preview', ['discount_percent' => 100] + $this->draft)->assertOk()->assertSee('105.50');
        $draft = ['discount_percent' => 10] + $this->draft;
        $this->postJson('/invoices/preview', $draft)->assertOk()->assertSee('3,979.46');
        $this->post('/invoices', $draft)->assertSessionHasNoErrors();
        $invoice = Invoice::sole();
        $this->assertEquals([408, 3772, 188.60, 18.86, 3979.46], [$invoice->discount_amount, $invoice->value, $invoice->sales_tax, $invoice->withholding_tax, $invoice->total]);
        $this->assertDatabaseHas('sale_lines', ['value_tp' => 3772, 'value_exfp' => 3250, 'incentive' => 162.50]);
    }

    public function test_invalid_discount_cannot_be_previewed_or_issued(): void
    {
        foreach ([-1, 100.01, '12.345', 'abc'] as $invalid) {
            $draft = ['discount_percent' => $invalid] + $this->draft;
            $this->postJson('/invoices/preview', $draft)->assertUnprocessable()->assertJsonValidationErrors('discount_percent');
            $this->post('/invoices', $draft)->assertSessionHasErrors('discount_percent');
        }
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_each_line_can_have_its_own_discount_and_blank_lines_use_the_all_lines_percent(): void
    {
        $draft = ['discount_percent' => 5] + $this->draft;
        $draft['lines'][0]['discount_percent'] = '10';   // GYN 10 × 408: own 10%
        $draft['lines'][1]['discount_percent'] = '';     // PRO 10 × 1105: the 5% for all lines
        $this->postJson('/invoices/preview', $draft)->assertOk()->assertSee('960.50')->assertSee('14,240.35')->assertDontSee('TP discount (');
        $this->post('/invoices', $draft)->assertSessionHasNoErrors();
        $invoice = Invoice::sole();
        $this->assertEquals([960.5, 14169.5, 70.85, 14240.35], [$invoice->discount_amount, $invoice->value, $invoice->withholding_tax, $invoice->total]);
        $this->assertEquals([[10, 408], [5, 552.5]], $invoice->lines->map(fn ($l) => [$l->discount_percent, $l->discount_amount])->all());
        $this->get('/invoices/'.$invoice->id.'/print')->assertOk()->assertSee('TP discount')->assertDontSee('TP discount (')->assertSeeInOrder(['408.00', '10%', '552.50', '5%']);

        // A correction starts from the line's own % where it differs; the credit note keeps each line's %.
        $this->get('/invoices?period=2026-11&correct='.$invoice->id)->assertOk()
            ->assertSee('name="lines[0][discount_percent]" type="number" min="0" max="100" step="0.01" inputmode="decimal" value="10"', false)
            ->assertSee('name="lines[1][discount_percent]" type="number" min="0" max="100" step="0.01" inputmode="decimal" value=""', false);
        $this->post('/invoices', ['corrects' => $invoice->id, 'correction_reason' => 'Wrong discount'] + $this->draft)->assertSessionHasNoErrors();
        $this->assertEquals([10, 5], $invoice->creditNote->lines->pluck('discount_percent')->all());
        $this->assertEqualsWithDelta(0, Invoice::where('id', '!=', $invoice->replacement->id)->sum('total'), 0.001);
    }

    public function test_an_invalid_line_discount_is_named_by_its_line(): void
    {
        $draft = $this->draft;
        $draft['lines'][1]['discount_percent'] = '100.01';
        $this->postJson('/invoices/preview', $draft)->assertUnprocessable()->assertJsonValidationErrors('lines.1.discount_percent');
        $this->post('/invoices', $draft)->assertSessionHasErrors(['lines.1.discount_percent' => 'Line 2: enter a discount from 0 to 100 with up to two decimal places.']);
        $this->assertDatabaseCount('invoices', 0);
    }
}
