<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OfflineStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_countdown_uses_the_new_verified_window_after_refresh(): void
    {
        $this->seed();
        $this->travelTo('2026-12-18 08:00:00');
        $this->actingAs(User::firstOrFail())->withHeader('X-Offline-Key', bin2hex(random_bytes(32)));
        $id = $this->postJson('/offline-access/enrol', ['name' => 'Tablet'])->assertOk()->json('id');
        $this->post('/offline-access/devices/'.$id, ['status' => 'approved'])->assertRedirect();
        $original = $this->getJson('/offline-access/catalog')->assertOk()->json();
        $this->travel(3)->hours();
        $fresh = $this->getJson('/offline-access/catalog')->assertOk()->json();
        $this->assertEquals(3 * 3600000, $fresh['synced'] - $original['synced']);
        $this->assertEquals(24 * 3600000, $fresh['expires'] - $fresh['synced']);
        $shell = file_get_contents(public_path('offline/index.html'));
        $this->assertStringContainsString('id="remaining"', $shell);
        $this->assertStringContainsString('id="pending-help"', $shell);
    }
}
