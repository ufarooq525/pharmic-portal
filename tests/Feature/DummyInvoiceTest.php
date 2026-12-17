<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Billing\Models\DummyInvoice;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Sales\Models\StockMovement;
use App\Modules\Sales\Support\MonthLock;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DummyInvoiceTest extends TestCase
{
    use RefreshDatabase;

    private array $draft;

    private Product $product;

    private Distributor $distributor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-11-28 14:00:00');
        $this->actingAs(User::firstOrFail());
        $this->product = Product::whereCode('GYN')->firstOrFail();
        $this->distributor = Distributor::where('name', 'Irfan Enterprises')->firstOrFail();
        $this->draft = [
            'kind' => 'dummy', 'action' => 'issue', 'account' => 'd:'.$this->distributor->id, 'issued_on' => '2026-11-10',
            'discount_percent' => 10, 'reference' => 'Estimate 42',
            'lines' => [['product_id' => $this->product->id, 'units' => 3, 'bonus' => 1, 'bonus_price' => '5.25', 'trade_price' => '105.10']],
        ];
    }

    public function test_dummy_prices_print_and_reprint_without_posting_or_using_an_invoice_number(): void
    {
        $stock = StockMovement::count();
        $this->get('/invoices/dummy?period=2026-11&new=1')->assertOk()->assertSee('Dummy invoice')->assertSee('lines[0][trade_price]')->assertDontSee('name="medical_rep"', false);
        $this->postJson('/invoices/dummy/preview', $this->draft)->assertOk()->assertSee('105.10')->assertSee('290.47')->assertSee('Save dummy invoice')->assertDontSee('Issue invoice');
        $this->post('/invoices/dummy', ['action' => 'preview'] + $this->draft)->assertSessionHas('dummy_preview');
        $this->assertDatabaseCount('dummy_invoices', 0);
        $this->post('/invoices/dummy', $this->draft)->assertSessionHasNoErrors()->assertSessionHas('saved_dummy', 'DMY-2611-0001');
        $doc = DummyInvoice::sole();
        $this->assertEquals(290.47, $doc->total);
        $this->assertEquals(417, $this->product->rates()->first()->trade_price);
        $this->get('/invoices/dummy?period=2026-11&search=Estimate')->assertOk()->assertSee($doc->number)->assertSee('290.47');
        $this->get('/invoices/dummy?period=2026-11&search=missing')->assertOk()->assertDontSee($doc->number);
        $this->get('/invoices/dummy?period=2026-10')->assertOk()->assertDontSee($doc->number);
        $this->product->rates()->update(['trade_price' => 333]);
        $this->distributor->update(['name' => 'Renamed business']);
        $this->get('/invoices/dummy/'.$doc->number.'/print')->assertOk()->assertSee('DUMMY INVOICE')->assertSee('105.10')->assertSee('290.47')->assertSee('Irfan Enterprises')->assertDontSee('Renamed business');
        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('invoice_lines', 0);
        $this->assertDatabaseCount('stock_movements', $stock);
        $this->get('/reports/invoices?period=2026-11')->assertOk()->assertDontSee('290.47')->assertDontSee($doc->number);
        $this->get('/ledger?period=2026-11&account='.$this->draft['account'])->assertOk()->assertDontSee('290.47')->assertDontSee($doc->number);
        $real = $this->draft;
        $real['kind'] = 'invoice';
        unset($real['lines'][0]['trade_price']);
        $this->post('/invoices', $real)->assertSessionHasNoErrors();
        $this->assertSame('INV-2611-0001', Invoice::sole()->number);
    }

    public function test_direct_customer_does_not_generate_rep_sales_or_stock_and_blank_price_uses_dated_rate(): void
    {
        $this->post('/customers/direct', ['name' => 'Dummy Pharmacy', 'area' => 'Swat', 'rep' => MedicalRep::firstOrFail()->id])->assertSessionHasNoErrors();
        $customer = Customer::whereName('Dummy Pharmacy')->sole();
        $this->draft['account'] = 'c:'.$customer->id;
        $stock = StockMovement::count();
        unset($this->draft['lines'][0]['trade_price']);
        $this->post('/invoices/dummy', $this->draft)->assertSessionHasNoErrors();
        $doc = DummyInvoice::sole();
        $this->assertEquals($customer->id, $doc->customer_id);
        $this->assertEquals(417, $doc->items[0]['rate']);
        $this->assertArrayNotHasKey('incentive', $doc->items[0]);
        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('sale_lines', 0);
        $this->assertDatabaseCount('stock_movements', $stock);
        $this->get('/ledger?period=2026-11&account='.$this->draft['account'])->assertOk()->assertDontSee($doc->number)->assertDontSee(fmt_price($doc->total));
    }

    public function test_register_print_preview_and_save_respect_visibility_and_issue_permission(): void
    {
        $this->post('/invoices/dummy', $this->draft)->assertSessionHasNoErrors();
        $number = DummyInvoice::sole()->number;
        $this->actingAs(User::factory()->role('viewer')->create());
        $this->post('/invoices/dummy', $this->draft)->assertForbidden();
        $this->postJson('/invoices/dummy/preview', $this->draft)->assertForbidden();
        $other = Distributor::where('is_direct', false)->where('id', '!=', $this->distributor->id)->firstOrFail();
        $this->actingAs(User::factory()->role('accounts')->create(['distributor_ids' => [$other->id]]));
        $this->get('/invoices/dummy?period=2026-11')->assertOk()->assertDontSee($number);
        $this->get('/invoices/dummy/'.$number.'/print')->assertForbidden();
        $this->postJson('/invoices/dummy/preview', $this->draft)->assertJsonValidationErrors('account');
        $this->post('/invoices/dummy', $this->draft)->assertSessionHasErrors('account');
        $this->assertDatabaseCount('dummy_invoices', 1);
    }

    public function test_dummy_and_real_submissions_cannot_cross_and_prices_have_at_most_two_decimals(): void
    {
        $this->post('/invoices', $this->draft)->assertSessionHasErrors('kind');
        $this->post('/invoices', ['kind' => 'invoice'] + $this->draft)->assertSessionHasErrors('lines.0.trade_price');
        $this->post('/invoices/dummy', ['kind' => 'invoice'] + $this->draft)->assertSessionHasErrors('kind');
        $this->draft['lines'][0]['trade_price'] = '105.101';
        $this->draft['lines'][0]['bonus_price'] = '0.501';
        $this->postJson('/invoices/dummy/preview', $this->draft)->assertJsonValidationErrors(['lines.0.trade_price', 'lines.0.bonus_price']);
        $this->post('/invoices/dummy', $this->draft)->assertSessionHasErrors(['lines.0.trade_price', 'lines.0.bonus_price']);
        unset($this->draft['lines'][0]['trade_price']);
        $this->post('/invoices', ['kind' => 'invoice'] + $this->draft)->assertSessionHasErrors('lines.0.bonus_price');
        $this->assertDatabaseCount('dummy_invoices', 0);
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_last_day_belongs_to_the_selected_month_and_confirmation_links_to_the_saved_document(): void
    {
        $response = $this->post('/invoices/dummy', ['issued_on' => '2026-10-31'] + $this->draft);
        $doc = DummyInvoice::sole();
        $this->get($response->headers->get('Location'))->assertOk()->assertSee('Print / save PDF')->assertSee('Estimate 42');
        $this->get('/invoices/dummy?period=2026-10')->assertOk()->assertSee($doc->number);
        $this->get('/invoices/dummy?period=2026-11')->assertOk()->assertDontSee($doc->number);
    }

    public function test_closed_month_prevents_saving_but_preserves_reprints(): void
    {
        $this->post('/invoices/dummy', $this->draft)->assertSessionHasNoErrors();
        $number = DummyInvoice::sole()->number;
        try {
            $this->post('/months/2026-11/close', ['note' => 'Checked'])->assertSessionHasNoErrors();
            $this->assertDatabaseCount('closed_months', 1);
            $this->post('/invoices/dummy', $this->draft)->assertSessionHasErrors('invoice');
            $this->get('/invoices/dummy/'.$number.'/print')->assertOk()->assertSee('290.47');
            $this->assertDatabaseCount('dummy_invoices', 1);
        } finally {
            MonthLock::forget();
        }
    }

    public function test_inventory_accepts_paisa_and_rejects_extra_places_on_new_and_updated_rates(): void
    {
        $rate = $this->product->rates()->first()->only(['exfp_price', 'trade_price', 'cost_price', 'sales_tax_rate', 'withholding_tax_rate', 'incentive_rate', 'bonus_buy', 'bonus_free']);
        $rate['effective_from'] = '2026-11-01';
        $bad = ['exfp_price' => '123.456', 'trade_price' => '105.101', 'cost_price' => '65.123', 'retail_price' => '142.123'];
        $url = '/inventory/products/'.$this->product->id.'/rates';
        $this->post($url, $bad + $rate)->assertSessionHasErrors(array_keys($bad));
        $this->post('/inventory/products', $bad + $rate)->assertSessionHasErrors(array_keys($bad));
        $this->post($url, ['trade_price' => '105.10'] + $rate)->assertSessionHasNoErrors();
        $this->draft['kind'] = 'invoice';
        unset($this->draft['lines'][0]['trade_price']);
        $this->post('/invoices',$this->draft)->assertSessionHasNoErrors();
        $this->assertEquals(290.47, Invoice::sole()->total);
    }
}
