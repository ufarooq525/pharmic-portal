<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Imports\Actions\ConfirmImport;
use App\Modules\Imports\Enums\ImportStatus;
use App\Modules\Imports\Models\Import;
use App\Modules\Payroll\Repositories\PayrollRepository;
use App\Modules\Sales\Models\StockMovement;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DistributorIncentivesTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_confirmed_customer_sales_count_and_each_product_gets_its_saved_rep(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-11-25 10:00:00');
        $this->actingAs($owner = User::whereHas('role', fn ($q) => $q->where('is_owner', true))->firstOrFail());
        $d = Distributor::whereName('Irfan Enterprises')->firstOrFail();
        $reps = MedicalRep::where('is_active', true)->limit(3)->pluck('id');
        $products = Product::orderBy('id')->limit(12)->get();
        $this->assertCount(12, $products);
        $store = Customer::create(['name' => 'Test store', 'distributor_id' => $d->id, 'match_key' => '101', 'code' => '101', 'first_seen' => '2026-11-01', 'last_seen' => '2026-11-01']);
        $file = Import::create([
            'distributor_id' => $d->id, 'period' => '2026-11-01', 'status' => ImportStatus::NeedsReview, 'layout' => 'lineitem',
            'original_name' => 'monthly.PDF', 'file_path' => 'imports/2026-11/month.pdf', 'distributor_in_file' => 'IRFAN ENTERPRISES',
            'period_from' => '2026-11-01', 'period_to' => '2026-11-30', 'file_units' => 120, 'file_value' => 12000, 'parsed_units' => 120, 'parsed_value' => 12000,
            'checks' => [['key' => 'totals', 'ok' => true, 'message' => 'ok']],
            'customers' => [['code' => '101', 'name' => 'Test store', 'area' => 'TIMERGARA']], 'uploaded_by' => $owner->id,
        ]);
        foreach ($products as $i => $product) {
            $changes[$product->id] = $reps[$i % 3];
            $file->rows()->create(['customer_code' => '101', 'customer_name' => 'Test store', 'area' => 'TIMERGARA', 'trade_price' => 100, 'product_id' => $product->id, 'product_name' => $product->name, 'units' => 10, 'bonus' => 2, 'value' => 1000]);
        }
        $this->put('/customers/'.$store->id.'/products', ['starts_on' => '2026-11-01', 'changes' => $changes])->assertSessionHasNoErrors();
        $url = '/payroll/distributor-sales?period=2026-11';
        $this->get($url)->assertOk()->assertSee('No confirmed distributor sales');
        $count = StockMovement::count();
        $payroll = fn () => collect(app(PayrollRepository::class)->month(CarbonImmutable::parse('2026-11-01')))->sum('incentive');
        $before = $payroll();
        app(ConfirmImport::class)->handle($file, $owner);
        $this->assertSame($count, StockMovement::count());
        $this->assertEquals($before, $payroll());
        $this->assertDatabaseCount('invoices', 0);
        $this->get($url)->assertOk()->assertSee('10,800.00')->assertSee('1,200.00')->assertSee('3,000.00');
        foreach ($reps as $id) {
            $this->get($url.'&rep='.$id)->assertViewHas('totals', fn ($t) => $t['packs'] == 40 && $t['preview'] == 1000);
        }
        $filtered = $url.'&customer='.$store->id.'&product='.$products[0]->id.'&rep='.$reps[0];
        $csv = $this->get($filtered.'&export=1')->assertOk()->streamedContent();
        $this->assertStringContainsString('1000,100,900,10', $csv);
        $this->assertStringNotContainsString($products[1]->name, $csv);
        $this->get($url.'&review=1')->assertViewHas('lines', fn ($lines) => $lines->isEmpty());
        $staff = User::factory()->create(['distributor_ids' => [$d->id]]);
        $this->actingAs($staff)->get($url.'&export=1')->assertForbidden();
    }
}
