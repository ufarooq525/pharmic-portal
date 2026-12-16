<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BatchOneTest extends TestCase
{
    use RefreshDatabase;

    public function test_list_controls_have_dedicated_space_before_and_after_filtering(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::whereHas('role', fn ($q) => $q->where('is_owner', true))->firstOrFail());
        foreach (['/users', '/customers'] as $url) {
            foreach (['', '?q=example'] as $query) {
                $this->get($url.$query)->assertOk()->assertSee('data-reset-search', false);
            }
        }
        $this->get('/customers')->assertSee('customer-table');
        $this->get('/reports/summary')->assertOk()->assertSee('report-filters');
        $this->get('/sales?distributor=1')->assertOk()->assertSee('Remove filter Distributor');
    }
}
