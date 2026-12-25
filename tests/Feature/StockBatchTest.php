<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Billing\Models\InvoiceLine;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Sales\Models\StockMovement;
use App\Modules\Sales\Support\MonthLock;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** Stock is kept by batch and expiry; an invoice takes the earliest expiry unless another batch is picked. */
class StockBatchTest extends TestCase
{
    use RefreshDatabase;

    private Product $gyn;

    private string $account;

    protected function setUp(): void
    {
        parent::setUp();
        MonthLock::forget();
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-11-20 10:00:00');
        $this->actingAs(User::firstOrFail());
        $this->gyn = Product::where('code', 'GYN')->firstOrFail();
        $this->account = 'd:'.Distributor::whereName('Irfan Enterprises')->firstOrFail()->id;
    }

    protected function tearDown(): void
    {
        MonthLock::forget();
        parent::tearDown();
    }

    private function receive(array $lines): void
    {
        $this->post('/inventory/receipts', ['received_on' => '2026-11-02', 'supplier' => 'Factory', 'lines' => $lines])->assertSessionHasNoErrors();
    }

    private function invoice(array $line, string $kind = 'invoice'): InvoiceLine
    {
        $this->post('/invoices', ['account' => $this->account, 'kind' => $kind, 'issued_on' => '2026-11-10', 'action' => 'issue',
            'lines' => [['product_id' => $this->gyn->id] + $line]])->assertSessionHasNoErrors();

        return InvoiceLine::latest('id')->firstOrFail();
    }

    public function test_an_invoice_takes_the_earliest_expiry_unless_another_batch_is_picked(): void
    {
        $this->receive([
            ['product_id' => $this->gyn->id, 'units' => 100, 'unit_cost' => 74, 'batch_number' => 'B-LATE', 'expiry_date' => '2027-09-30'],
            ['product_id' => $this->gyn->id, 'units' => 50, 'unit_cost' => 74, 'batch_number' => 'B-EARLY', 'expiry_date' => '2027-01-31'],
        ]);
        $this->assertSame(2, StockMovement::whereNotNull('batch_number')->count());

        // No batch typed: the earliest expiry, printed on the invoice and taken out of that batch.
        $line = $this->invoice(['units' => 20]);
        $this->assertSame(['B-EARLY', '2027-01-31'], [$line->batch_number, substr((string) $line->expiry_date, 0, 10)]);
        $this->assertDatabaseHas('stock_movements', ['invoice_id' => $line->invoice_id, 'batch_number' => 'B-EARLY', 'units' => -20]);

        // A batch picked by hand keeps it, with the expiry it came in with.
        $line = $this->invoice(['units' => 10, 'batch_number' => 'B-LATE']);
        $this->assertSame('B-LATE', $line->batch_number);
        $this->assertSame('2027-09-30', substr((string) $line->expiry_date, 0, 10));

        // A return keeps what was typed (blank here): it doesn't take stock out of a batch.
        $line = $this->invoice(['units' => 1], 'return');
        $this->assertNull($line->batch_number);

        // The stock card: 30 left in the early batch (expires within 3 months), 90 in the late one.
        $this->get(route('inventory.card', $this->gyn).'?period=2026-11')->assertOk()
            ->assertSeeInOrder(['Batches in stock now', 'B-EARLY', '31-01-2027', 'Expires soon', '30', 'B-LATE', '30-09-2027', '90'])
            ->assertSee('Batch B-EARLY');
        $this->get('/inventory?period=2026-11')->assertOk()->assertSee('Earliest expiry 31-01-2027 · batch B-EARLY');

        // The invoice form offers the batches, earliest first, and fills the first in.
        $this->get('/invoices')->assertOk()
            ->assertSee('id="batches-'.$this->gyn->id.'"', false)
            ->assertSeeInOrder(['value="B-EARLY"', 'Expiry 31-01-2027 · 30 in stock', 'value="B-LATE"'], false);
    }

    public function test_a_spent_batch_is_skipped_and_an_expiry_needs_a_batch(): void
    {
        $this->receive([
            ['product_id' => $this->gyn->id, 'units' => 5, 'batch_number' => 'B-1', 'expiry_date' => '2027-03-31'],
            ['product_id' => $this->gyn->id, 'units' => 40, 'batch_number' => 'B-2', 'expiry_date' => '2027-08-31'],
        ]);
        $this->invoice(['units' => 5]);
        $this->assertSame('B-2', $this->invoice(['units' => 3])->batch_number);

        $this->post('/inventory/receipts', ['received_on' => '2026-11-02', 'lines' => [['product_id' => $this->gyn->id, 'units' => 5, 'expiry_date' => '2027-03-31']]])
            ->assertSessionHasErrors('lines.0.batch_number');
    }

    public function test_a_stock_file_can_carry_batch_and_expiry(): void
    {
        $csv = UploadedFile::fake()->createWithContent('stock.csv', "product,units,unit_cost,batch,expiry\nGYN,60,74,F-77,2027-05-31\n");
        $this->post('/inventory/receipts', ['received_on' => '2026-11-02', 'file' => $csv])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('stock_movements', ['product_id' => $this->gyn->id, 'batch_number' => 'F-77', 'units' => 60]);

        $bad = UploadedFile::fake()->createWithContent('stock.csv', "product,units,batch,expiry\nGYN,60,F-78,31/05/2027\n");
        $this->post('/inventory/receipts', ['received_on' => '2026-11-02', 'file' => $bad])->assertSessionHasErrors();
        $this->assertDatabaseMissing('stock_movements', ['batch_number' => 'F-78']);

        $this->assertStringContainsString('product,product_name,units,unit_cost,batch,expiry', $this->get('/inventory/receipts/template')->assertOk()->streamedContent());
    }
}
