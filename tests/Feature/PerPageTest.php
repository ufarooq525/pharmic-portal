<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\ActivityLog;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Every paged list lets the user pick how many rows a page shows (10, 25, 50, 100). */
class PerPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::whereHas('role', fn ($q) => $q->where('is_owner', true))->firstOrFail());
    }

    public function test_a_list_read_page_by_page_from_the_database_takes_the_chosen_size(): void
    {
        foreach (range(1, 30) as $i) {
            ActivityLog::record('Test entry', "Entry {$i}");
        }

        $this->get('/activity')->assertOk()->assertSee('Rows per page')->assertSee('per_page=10', false);
        $this->get('/activity?per_page=10')->assertOk()->assertSee('1–10</b> of', false);
        $this->get('/activity?per_page=50')->assertOk()->assertSee('1–30</b> of', false);
        // Not one of the options: the list's own size.
        $this->get('/activity?per_page=7')->assertOk()->assertDontSee('1–7</b> of', false);
        // The page's filter form keeps the chosen size when it is submitted.
        $this->get('/activity?per_page=10')->assertSee('<input type="hidden" name="per_page" value="10">', false);
    }

    public function test_a_report_with_a_chosen_size_still_opens(): void
    {
        // Reports page through the shared pager now (Paginate::collection, default 50).
        $this->get('/reports/sales?period=2026-08&per_page=10')->assertOk();
    }

    public function test_a_list_worked_out_in_php_takes_the_chosen_size_under_its_own_name(): void
    {
        // 12 products; the stock table shows up to 50 by default (all of them) and has its own page name (stock_page).
        $this->get('/inventory?period=2026-10')->assertOk()->assertSee('1–12</b> of <b class="num text-ink">12', false)->assertSee('stock_per_page=10', false);
        $this->get('/inventory?period=2026-10&stock_per_page=10')->assertOk()->assertSee('1–10</b> of <b class="num text-ink">12', false);
    }
}
