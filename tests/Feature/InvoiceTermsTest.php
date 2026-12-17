<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Models\Distributor;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InvoiceTermsTest extends TestCase
{
    use RefreshDatabase;

    private array $draft;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-11-28 14:00:00');
        $this->actingAs(User::firstOrFail());
        $this->draft = [
            'account' => 'd:'.Distributor::where('name', 'Irfan Enterprises')->firstOrFail()->id,
            'kind' => 'invoice', 'action' => 'issue', 'issued_on' => '2026-11-10',
            'lines' => [['product_id' => Product::whereCode('GYN')->firstOrFail()->id, 'units' => 10, 'bonus' => 2, 'bonus_price' => 50]],
        ];
    }

    public function test_dated_defaults_overrides_and_zero_do_not_change_percentage_payroll(): void
    {
        $this->post('/inventory/products/pack-default', ['effective_from' => '2026-11-11', 'amount' => 30])->assertSessionHasNoErrors();
        $product = Product::whereCode('GYN')->firstOrFail();
        $rate = $product->rates()->first()->only(['exfp_price', 'cost_price', 'trade_price', 'sales_tax_rate', 'withholding_tax_rate', 'incentive_rate', 'bonus_buy', 'bonus_free']);
        foreach (['12' => 9, '13' => 0, '14' => null] as $day => $value) {
            $this->post('/inventory/products/'.$product->id.'/rates', [
                'effective_from' => '2026-11-'.$day, 'retail_price' => 500, 'pack_incentive' => $value,
            ] + $rate)->assertSessionHasNoErrors();
        }
        foreach ([10 => 25, 11 => 30, 12 => 9, 13 => 0, 14 => 30] as $day => $expected) {
            $this->post('/invoices', ['issued_on' => '2026-11-'.$day] + $this->draft)->assertSessionHasNoErrors();
            $line = Invoice::latest('id')->first()->lines->sole();
            $this->assertEquals($expected, $line->pack_incentive);
            $this->assertEquals(162.5, $line->incentive);
        }
        $this->post('/inventory/products/pack-default', ['effective_from' => '2026-11-11', 'amount' => -1])->assertSessionHasErrors('amount');
        $this->actingAs(User::factory()->role('viewer')->create())->post('/inventory/products/pack-default', ['amount' => 1])->assertForbidden();
    }

    public function test_warranty_logo_and_company_details_are_frozen_and_warranty_is_opt_in(): void
    {
        Storage::fake('local');
        $this->post('/invoices', ['warranty' => 1] + $this->draft)->assertSessionHasErrors('warranty');
        $this->put('/company', ['name' => 'First issuer', 'warranty_text' => 'Approved sample wording', 'signatory' => 'First signer',
            'logo' => UploadedFile::fake()->image('logo.png', 300, 120)])->assertSessionHasNoErrors();
        $this->post('/invoices', ['warranty' => 1] + $this->draft)->assertSessionHasNoErrors();
        $first = Invoice::sole();
        $this->post('/invoices', $this->draft)->assertSessionHasNoErrors();
        $second = Invoice::latest('id')->first();
        $this->put('/company', ['name' => 'New issuer', 'warranty_text' => 'Updated wording', 'remove_logo' => 1])->assertSessionHasNoErrors();
        $this->get('/invoices/'.$first->id.'/print')->assertOk()->assertSee('data:image/png;base64,', false)
            ->assertSee('First issuer')->assertSee('First signer')->assertSee('Approved sample wording')->assertDontSee('Updated wording');
        $this->get('/invoices/'.$second->id.'/print')->assertOk()->assertDontSee('Approved sample wording')->assertDontSee('Updated wording');
    }

    public function test_correction_reverses_once_preserves_receipts_and_cannot_change_account_or_date(): void
    {
        $this->post('/invoices', $this->draft)->assertSessionHasNoErrors();
        $original = Invoice::sole();
        $this->post('/ledger/payments', ['account' => $this->draft['account'], 'amount' => 150, 'method' => 'cash', 'paid_on' => '2026-11-11'])->assertSessionHasNoErrors();
        $draft = ['corrects' => $original->id] + $this->draft;
        $draft['lines'][0]['units'] = 7;
        $this->get('/invoices?period=2026-11&correct='.$original->id)->assertOk()->assertSee('Reason for correction');
        $this->post('/invoices', $draft)->assertSessionHasErrors('correction_reason');
        $draft['correction_reason'] = 'Wrong quantity';
        $this->post('/invoices', ['issued_on' => '2026-11-11'] + $draft)->assertSessionHasErrors('invoice');
        $other = Distributor::where('is_direct', false)->where('id', '!=', $original->distributor_id)->firstOrFail();
        $this->post('/invoices', ['account' => 'd:'.$other->id] + $draft)->assertSessionHasErrors('invoice');
        $this->assertDatabaseCount('invoices', 1);
        $this->postJson('/invoices/preview', $draft)->assertOk()->assertJsonPath('history', [])->assertSee('Balance change');
        $this->post('/invoices', $draft)->assertSessionHasNoErrors();
        $original->refresh();
        $this->assertEquals(-$original->total, $original->creditNote->total);
        $this->assertEquals($original->issued_on, $original->creditNote->issued_on);
        $this->assertEquals(7, $original->replacement->units);
        $this->assertEqualsWithDelta($original->replacement->total, Invoice::sum('total'), 0.001);
        $this->assertDatabaseHas('payments', ['amount' => 150]);
        $this->assertDatabaseMissing('stock_movements', ['invoice_id' => $original->id]);
        $this->assertDatabaseHas('stock_movements', ['invoice_id' => $original->replacement->id, 'units' => -9]);
        $this->post('/invoices', $draft)->assertSessionHasErrors('invoice');
        $this->assertDatabaseCount('invoices', 3);
        $this->actingAs(User::factory()->role('viewer')->create())->post('/invoices', $draft)->assertForbidden();
    }

    public function test_failure_after_credit_note_rolls_back_the_original_and_stock(): void
    {
        $this->post('/invoices', $this->draft)->assertSessionHasNoErrors();
        $original = Invoice::sole();
        $unpriced = Product::create(['name' => 'Not priced yet', 'code' => 'FUTURE', 'is_active' => true]);
        $this->post('/invoices', ['corrects' => $original->id, 'correction_reason' => 'Wrong product',
            'lines' => [['product_id' => $unpriced->id, 'units' => 2]]] + $this->draft)->assertSessionHasErrors('invoice');
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseHas('invoices', ['id' => $original->id, 'status' => 'issued']);
        $this->assertDatabaseHas('stock_movements', ['invoice_id' => $original->id, 'units' => -12]);
    }

    public function test_history_shows_only_the_most_recent_valid_sale_for_that_account_and_product(): void
    {
        $this->post('/invoices', $this->draft)->assertSessionHasNoErrors();
        $product = $this->draft['lines'][0]['product_id'];
        $this->post('/invoices', ['issued_on' => '2026-11-12'] + $this->draft)->assertSessionHasNoErrors();
        $this->post('/invoices/'.Invoice::max('id').'/cancel', ['reason' => 'Duplicate'])->assertSessionHasNoErrors();
        $this->post('/invoices', ['issued_on' => '2026-11-13', 'kind' => 'return'] + $this->draft)->assertSessionHasNoErrors();
        $this->post('/invoices', ['issued_on' => '2026-11-18'] + $this->draft)->assertSessionHasNoErrors();
        $draft = ['issued_on' => '2026-11-15', 'lines' => [['product_id' => $product, 'units' => 3]]] + $this->draft;
        $preview = $this->postJson('/invoices/preview', $draft)->assertOk();
        $this->assertStringContainsString('10 Nov 2026', $preview->json('history.'.$product));
        $this->assertStringContainsString('2 bonus at Rs 50', $preview->json('history.'.$product));
        $other = Distributor::where('is_direct', false)->where('name', '!=', 'Irfan Enterprises')->firstOrFail();
        $this->postJson('/invoices/preview', ['account' => 'd:'.$other->id] + $draft)->assertOk()->assertJsonPath('history', []);
        $this->post('/invoices', $draft)->assertSessionHasNoErrors();
        $this->assertEquals(0, Invoice::latest('id')->first()->bonus);
    }

    public function test_letter_print_and_inventory_show_only_the_appropriate_prices(): void
    {
        $this->get('/inventory/products?period=2026-11')->assertOk()->assertSee('Trade price (DP)')->assertSee('Ex-FP')->assertSee('Incentive / pack')->assertSee('Rs 25.00');
        $this->post('/invoices', $this->draft)->assertSessionHasNoErrors();
        $invoice = Invoice::sole();
        $this->get("/invoices/{$invoice->id}/print")->assertOk()
            ->assertSee('Barcode '.$invoice->number)->assertSee('Total packs 12')
            ->assertDontSee('Incentive')->assertDontSee('Cost price')->assertDontSee('Ex-FP');
    }
}
