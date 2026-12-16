<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Sales\Models\StockReceipt;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RecordCreationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-17 14:35:00');
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::whereHas('role', fn ($q) => $q->where('is_owner', true))->firstOrFail());
    }

    public function test_receipts_distinguish_uploaded_and_manual_stock_and_keep_history_after_reversal(): void
    {
        Storage::fake();
        $product = Product::whereCode('GYN')->firstOrFail();
        $csv = UploadedFile::fake()->createWithContent('stock.csv', "product,units,unit_cost\nGYN,100,74\nFEM,50,35\n");
        $this->post('/inventory/receipts', ['received_on' => '2026-11-04', 'file' => $csv])->assertSessionHasNoErrors();
        $receipt = StockReceipt::firstOrFail();
        $this->get('/inventory/receipts')->assertOk()->assertSee('4 Nov 2026')->assertSee('Uploaded 17-12-2026 2:35 PM')
            ->assertSee($product->name)->assertSee('× 100')->assertSee(Product::whereCode('FEM')->firstOrFail()->name)->assertSee('× 50');
        $this->get("/inventory/{$product->id}/card?period=2026-11")->assertOk()->assertSee('Created 17-12-2026 2:35 PM');

        $this->travel(10)->minutes();
        $this->post("/inventory/receipts/{$receipt->id}/revert")->assertSessionHasNoErrors();
        $this->get('/inventory/receipts')->assertOk()->assertSee('Uploaded 17-12-2026 2:35 PM')
            ->assertSee('Product details unavailable')->assertSee('17-12-2026 2:45 PM');
        $this->post('/inventory/receipts', ['received_on' => '2026-11-05', 'lines' => [['product_id' => $product->id, 'units' => 123]]])->assertSessionHasNoErrors();
        $this->get('/inventory/receipts')->assertOk()->assertSee('Entered 17-12-2026 2:45 PM')->assertSee('× 123');
    }

    public function test_creation_times_follow_records_while_the_ledger_and_reports_follow_transaction_dates(): void
    {
        $key = 'd:'.Distributor::sendsFiles()->firstOrFail()->id;
        $this->get('/ledger')->assertOk()->assertSee('Created 17-12-2026 2:35 PM');
        $this->travel(5)->minutes();
        $this->post('/invoices', ['account' => $key, 'kind' => 'invoice', 'action' => 'issue',
            'issued_on' => '2026-11-12', 'lines' => [['product_id' => Product::whereCode('GYN')->firstOrFail()->id, 'units' => 10]],
        ])->assertSessionHasNoErrors();
        $bill = Invoice::firstOrFail();
        $this->travel(10)->minutes();
        $this->post('/ledger/payments', ['account' => $key, 'paid_on' => '2026-11-10', 'amount' => 100, 'method' => 'cash'])->assertSessionHasNoErrors();
        $this->travel(5)->minutes();
        $this->post('/ledger/payments', ['account' => $key, 'paid_on' => '2026-11-13', 'amount' => 20, 'type' => 'discount_claim'])->assertSessionHasNoErrors();

        foreach (['/invoices?period=2026-11', "/invoices/{$bill->id}/print"] as $url) {
            $this->get($url)->assertOk()->assertSee('Invoice date 12-11-2026')->assertSee('Created 17-12-2026 2:40 PM');
        }
        $this->get('/reports/invoices?period=2026-11')->assertOk()->assertSeeInOrder(['12-11-2026', 'Created', '17-12-2026 2:40 PM']);
        $this->assertStringContainsString('17-12-2026 2:40 PM', $this->get('/reports/invoices/export?period=2026-11')->assertOk()->streamedContent());

        $query = '?account='.$key.'&period=2026-11&range=month';
        $this->get('/ledger'.$query)->assertOk()->assertSee('Account created 17-12-2026 2:35 PM')->assertSeeInOrder([
            '10-11-2026', 'Created 17-12-2026 2:50 PM', '12-11-2026', 'Created 17-12-2026 2:40 PM', '13-11-2026', 'Created 17-12-2026 2:55 PM',
        ]);
        $csv = $this->get('/ledger/statement/export'.$query)->assertOk()->streamedContent();
        $this->assertStringContainsString('Dr/Cr,Created', $csv);
        $this->assertSame(3, substr_count($csv, '17-12-2026'));
        $this->assertStringContainsString('17-12-2026 2:50 PM', $csv);
        $this->assertStringContainsString('17-12-2026 2:35 PM', $this->get('/ledger/balances/export?period=2026-11')->assertOk()->streamedContent());
    }
}
