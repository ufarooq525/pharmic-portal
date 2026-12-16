<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BatchThreeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::whereHas('role', fn ($q) => $q->where('is_owner', true))->firstOrFail());
    }

    public function test_mobile_controls_share_the_desktop_forms_and_route_permissions(): void
    {
        $this->get('/customers')->assertOk()->assertSee('data-cards=', false)
            ->assertSee('data-mobile-select', false)->assertSee('Quick navigation');
        $this->get('/invoices?new=1')->assertOk()->assertSee('data-phone-issue', false);
        $this->get('/users')->assertOk()->assertSee('data-cards=', false);
        $this->actingAs(User::factory()->role('salesman')->create());
        $page = $this->get('/customers')->assertOk();
        $this->assertStringContainsString('Quick navigation', $page->getContent());
        $this->assertStringNotContainsString('href="'.route('users.index').'"', $page->getContent());
    }
}
