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
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ImportQueryTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_registration_batches_reads_and_keeps_existing_assignments(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::firstOrFail();
        $distributor = Distributor::sendsFiles()->firstOrFail();
        $product = Product::whereCode('GYN')->firstOrFail();
        [$current, $chosen, $inactive] = MedicalRep::where('is_active', true)->take(3)->get();
        $inactive->update(['is_active' => false]);
        $existing = Customer::create(['distributor_id' => $distributor->id, 'name' => 'Store 1', 'match_key' => 'X1',
            'code' => 'X1', 'first_seen' => '2026-10-01', 'last_seen' => '2026-10-01']);
        $existing->medicalReps()->attach($current->id, ['share_percent' => 100]);
        $customers = array_map(fn ($i) => ['code' => "X$i", 'name' => "Store $i", 'area' => 'Test',
            'rep_id' => $i === 2 ? $inactive->id : $chosen->id], range(1, 30));
        $import = Import::create(['distributor_id' => $distributor->id, 'period' => '2026-11-01', 'status' => ImportStatus::NeedsReview,
            'layout' => 'lineitem', 'original_name' => 'demo.pdf', 'file_path' => 'imports/demo.pdf', 'distributor_in_file' => $distributor->name,
            'period_from' => '2026-11-01', 'period_to' => '2026-11-30', 'file_units' => 0, 'file_value' => 0, 'parsed_units' => 0,
            'parsed_value' => 0, 'checks' => [], 'customers' => [...$customers, $customers[5]], 'uploaded_by' => $owner->id]);
        foreach ($customers as $c) {
            $import->rows()->create(['customer_code' => $c['code'], 'customer_name' => $c['name'], 'area' => 'Test',
                'trade_price' => 100, 'product_name' => $product->name, 'product_id' => $product->id, 'units' => 5, 'bonus' => 1, 'value' => 500]);
        }

        DB::enableQueryLog();
        try {
            app(ConfirmImport::class)->handle($import, $owner);
            $reads = collect(DB::getQueryLog())->pluck('query')->filter(fn ($sql) => preg_match('/^select .*from ["\x60]?(customers|medical_reps|customer_medical_rep)\b/i', $sql));
        } finally {
            DB::disableQueryLog();
        }
        $this->assertLessThanOrEqual(4, $reads->count());
        $stores = Customer::with('medicalReps')->where('distributor_id', $distributor->id)->whereIn('code', array_column($customers, 'code'))->get()->keyBy('code');
        $this->assertCount(30, $stores);
        $this->assertEquals('2026-11-01', $stores['X1']->last_seen->toDateString());
        $this->assertSame($current->id, $stores['X1']->medicalReps->sole()->id);
        $this->assertEmpty($stores['X2']->medicalReps);
        foreach (range(3, 30) as $i) {
            $this->assertSame($chosen->id, $stores["X$i"]->medicalReps->sole()->id);
        }
    }
}
