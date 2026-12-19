<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Imports\Enums\ImportStatus;
use App\Modules\Imports\Models\Import;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesFileMonthsTest extends TestCase
{
    use RefreshDatabase;

    public function test_late_uploads_show_sales_month_and_direct_customer_links_without_switching_automatically(): void
    {
        $this->travelTo('2026-12-16');
        $this->seed();
        $this->seed(DemoSeeder::class);
        $this->actingAs(User::firstOrFail());
        $file = Import::firstOrFail();
        $this->get('/imports?period=2026-10')->assertOk()
            ->assertSee('No files are visible for October 2026')
            ->assertSee('Open November 2026')->assertSee('3 of 3 confirmed')
            ->assertSee(route('imports.index', ['period' => '2026-11']))
            ->assertSee('The report must cover October 2026')
            ->assertSee('Uploaded 16-12-2026');
        $nov = $this->get('/imports?period=2026-11')->assertOk()->assertSee('3 confirmed')
            ->assertSee('View customer sales')->assertSee('Confirmed customer sales');
        foreach (Import::all() as $import) {
            $nov->assertSee(route('imports.show', [$import, 'period' => '2026-11']));
        }
        $this->get(route('imports.show', [$file, 'period' => '2026-11']))->assertOk()
            ->assertSee('Gross sales')->assertSee('Discount (10%)');
        $this->get('/distributors?distributor='.$file->distributor_id)->assertOk()
            ->assertSee(route('sales.stock', ['distributor' => $file->distributor_id]));
    }

    public function test_pending_replacement_leaves_the_original_sales_accessible(): void
    {
        $this->travelTo('2026-12-16');
        $this->seed();
        $this->seed(DemoSeeder::class);
        $this->actingAs(User::firstOrFail());
        $file = Import::firstOrFail();
        $replacement = $file->replicate();
        $replacement->status = ImportStatus::NeedsReview;
        $replacement->save();

        $this->get('/imports?period=2026-11&distributor='.$file->distributor_id)->assertOk()
            ->assertSee('3 confirmed · 1 to review')
            ->assertSee('View confirmed sales')->assertSee('Review sales')
            ->assertSee(route('imports.show', [$file, 'period' => '2026-11']))
            ->assertSee(route('imports.show', [$replacement, 'period' => '2026-11']));
    }

    public function test_review_files_and_other_distributors_do_not_count_as_confirmed_sales(): void
    {
        $this->travelTo('2026-12-16');
        $this->seed();
        $this->seed(DemoSeeder::class);
        $file = Import::firstOrFail();
        $this->flushSession();
        $hidden = Import::where('id', '!=', $file->id)->firstOrFail();
        $file->update(['status' => ImportStatus::NeedsReview]);
        $hidden->update(['period' => '2026-09-01']);
        $this->actingAs(User::factory()->role('data_entry')->create(['distributor_ids' => [$file->distributor_id]])->refresh());
        $this->get('/imports?period=2026-10')->assertOk()
            ->assertSee('0 of 1 confirmed')->assertDontSee('Open September 2026')->assertDontSee($hidden->distributor->name);
        $this->get('/imports?period=2026-11')->assertOk()->assertSee('Review sales')
            ->assertDontSee('Confirmed customer sales')->assertDontSee('View customer sales');
    }
}
