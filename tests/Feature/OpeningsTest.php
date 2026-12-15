<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Sales\Enums\StockMovementType;
use App\Modules\Sales\Models\StockMovement;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** The go-live page: opening balances per account and starting stock per product, from CSV files. */
class OpeningsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function owner(): User
    {
        return User::where('email', 'owner@example.com')->firstOrFail();
    }

    private function csv(string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('file.csv', "\xEF\xBB\xBF".$content);
    }

    private function directCustomer(): Customer
    {
        return Customer::create(['distributor_id' => Distributor::direct()->id, 'name' => 'City Pharmacy', 'match_key' => 'city pharmacy', 'first_seen' => '2026-10-01', 'last_seen' => '2026-10-01']);
    }

    public function test_balances_template_lists_every_account_and_an_upload_sets_them(): void
    {
        $irfan = Distributor::where('name', 'Irfan Enterprises')->firstOrFail();
        $city = $this->directCustomer();
        $this->actingAs($this->owner());

        $template = $this->get('/openings/balances/template')->assertOk()->streamedContent();
        $this->assertStringContainsString("d:{$irfan->id},\"Irfan Enterprises\",Distributor", $template);
        $this->assertStringContainsString("c:{$city->id},\"City Pharmacy\",\"Direct customer\"", $template);

        // One bad row: nothing is saved.
        $this->post('/openings/balances', ['file' => $this->csv("account,name,type,opening_balance\nd:{$irfan->id},Irfan,,\"150,000\"\nd:99999,Nobody,,5\n")])
            ->assertSessionHasErrors('balances');
        $this->assertSame(0.0, $irfan->fresh()->opening_balance);

        // Matched by key, or by name when the key is blank; brackets mean minus.
        $this->post('/openings/balances', ['file' => $this->csv("account,name,type,opening_balance\nd:{$irfan->id},Irfan,,\"150,000\"\n,city pharmacy,,(2500)\n")])
            ->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertSame(150000.0, $irfan->fresh()->opening_balance);
        $this->assertSame(-2500.0, $city->fresh()->opening_balance);

        $this->get('/ledger?account=c:'.$city->id)->assertOk()->assertSee('2,500 Cr');   // an advance: Cr
        $this->get('/openings')->assertOk()->assertSee('2 of');
    }

    public function test_starting_stock_replaces_each_listed_product_from_the_go_live_date(): void
    {
        $gyn = Product::where('code', 'GYN')->firstOrFail();
        $this->actingAs($this->owner());
        $before = StockMovement::where('product_id', $gyn->id)->where('type', StockMovementType::Opening)->get(['units', 'moved_on'])->toArray();

        $this->post('/openings/stock', ['starts_on' => '2026-10-01', 'file' => $this->csv("product,product_name,units\nGYN,Gynofol,500\nNOPE,,3\n")])
            ->assertSessionHasErrors('stock');
        $this->assertSame($before, StockMovement::where('product_id', $gyn->id)->where('type', StockMovementType::Opening)->get(['units', 'moved_on'])->toArray());

        $this->post('/openings/stock', ['starts_on' => '2026-10-01', 'file' => $this->csv("product,product_name,units\nGYN,Gynofol,500\n,,\n")])
            ->assertSessionHasNoErrors();
        $this->post('/openings/stock', ['starts_on' => '2026-10-01', 'file' => $this->csv("product,product_name,units\nGYN,Gynofol,\"1,200\"\n")])
            ->assertSessionHasNoErrors();

        $openings = StockMovement::where('product_id', $gyn->id)->where('type', StockMovementType::Opening)->get();
        $this->assertCount(1, $openings);
        $this->assertSame(1200.0, $openings->first()->units);
        $this->assertSame('2026-10-01', $openings->first()->moved_on->toDateString());
        $this->assertStringContainsString('GYN,', $this->get('/openings/stock/template')->streamedContent());
    }

    public function test_a_closed_month_blocks_opening_balances(): void
    {
        $this->actingAs($this->owner())->post('/months/2026-10/close')->assertSessionHasNoErrors();
        $irfan = Distributor::where('name', 'Irfan Enterprises')->firstOrFail();

        $this->post('/openings/balances', ['file' => $this->csv("account,name,type,opening_balance\nd:{$irfan->id},Irfan,,100\n")])
            ->assertSessionHasErrors();
        $this->assertSame(0.0, $irfan->fresh()->opening_balance);
    }

    public function test_only_people_allowed_can_open_it(): void
    {
        $this->actingAs(User::factory()->role('salesman')->create())->get('/openings')->assertForbidden();
        $this->actingAs(User::factory()->role('accountant')->create())->get('/openings')->assertOk();
    }

    public function test_a_super_admin_can_clear_test_data_and_setup_stays(): void
    {
        $irfan = Distributor::where('name', 'Irfan Enterprises')->firstOrFail();
        $irfan->update(['opening_balance' => 5000]);
        $city = $this->directCustomer();
        $city->medicalReps()->attach(\App\Modules\Distribution\Models\MedicalRep::firstOrFail()->id);
        $this->actingAs($this->owner());
        $this->post('/openings/stock', ['starts_on' => '2026-10-01', 'file' => $this->csv("product,product_name,units\nGYN,Gynofol,500\n")]);
        $this->post('/months/2026-10/close');
        $products = Product::count();

        $this->post('/openings/clear', ['confirm' => 'clear'])->assertSessionHasErrors('confirm');
        $this->assertGreaterThan(0, StockMovement::count());

        $this->post('/openings/clear', ['confirm' => 'CLEAR'])->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertSame(0, StockMovement::count());
        $this->assertSame(0, \App\Modules\Sales\Models\ClosedMonth::count());
        $this->assertSame(0.0, $irfan->fresh()->opening_balance);
        $this->assertSame($products, Product::count());
        $this->assertSame(0, Customer::count(), 'every customer goes, direct and from the files');
        $this->assertDatabaseCount('customer_medical_rep', 0);
        $this->assertNotNull(Distributor::direct(), 'the Direct sales account itself stays');
        $this->assertDatabaseHas('activity_logs', ['action' => 'Cleared test data']);
        $this->get('/openings')->assertOk()->assertSee('Clear test data');
    }

    public function test_only_a_super_admin_can_clear_test_data(): void
    {
        $accountant = User::factory()->role('accountant')->create();
        $this->actingAs($accountant)->get('/openings')->assertOk()->assertDontSee('Clear test data');
        $this->post('/openings/clear', ['confirm' => 'CLEAR'])->assertForbidden();
    }
}
