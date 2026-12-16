<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Imports\Enums\ImportStatus;
use App\Modules\Imports\Models\Import;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DistributorUploadTimeTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_month_list_details_and_profile_show_the_original_upload_time(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::whereHas('role', fn ($q) => $q->where('is_owner', true))->firstOrFail();
        $this->actingAs($owner);
        $distributor = Distributor::sendsFiles()->firstOrFail();

        $this->travelTo('2026-12-17 09:45:00');
        $import = Import::create([
            'distributor_id' => $distributor->id, 'period' => '2026-11-01', 'status' => ImportStatus::NeedsReview, 'layout' => 'lineitem',
            'original_name' => 'November.pdf', 'file_path' => 'imports/2026-11/demo.pdf', 'distributor_in_file' => $distributor->name,
            'period_from' => '2026-11-01', 'period_to' => '2026-11-30', 'file_units' => 0, 'file_value' => 0, 'parsed_units' => 0, 'parsed_value' => 0,
            'checks' => [['key' => 'totals', 'ok' => true, 'message' => 'OK']], 'customers' => [], 'uploaded_by' => $owner->id,
        ]);
        $this->travel(2)->hours();
        $import->update(['original_name' => 'November sales.pdf']);

        $label = 'Uploaded 17-12-2026 9:45 AM';
        $page = $this->get('/imports?period=2026-11&distributor='.$distributor->id)->assertOk()
            ->assertSee('November sales.pdf')->assertDontSee('Uploaded 17-12-2026 11:45 AM');
        $this->assertSame(3, substr_count($page->getContent(), $label));
        $this->get('/distributors?distributor='.$distributor->id)->assertOk()->assertSee($label);
        $this->get('/imports/'.$import->id)->assertOk()->assertSee($label);
        $this->get('/imports?period=2026-10')->assertOk()->assertSee('Not received')
            ->assertSeeInOrder(['Recent files', $label]);
    }
}
