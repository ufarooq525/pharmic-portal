<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalIconTest extends TestCase
{
    use RefreshDatabase;

    public function test_sign_in_and_portal_link_to_valid_browser_and_mobile_icons(): void
    {
        $this->seed(DatabaseSeeder::class);
        $login = $this->get('/login')->assertOk();
        $portal = $this->actingAs(User::firstOrFail())->get('/dashboard')->assertOk();
        foreach ([$login, $portal] as $response) {
            $response->assertSee('favicon.ico?v=2')->assertSee('lotvia-32.png')
                ->assertSee('favicon.svg?v=2')->assertSee('apple-touch-icon.png');
        }
        foreach (['lotvia-32.png' => 32, 'apple-touch-icon.png' => 180] as $file => $size) {
            $this->assertSame([$size, $size], array_slice(getimagesize(public_path($file)), 0, 2));
        }
        $ico = file_get_contents(public_path('favicon.ico'));
        $this->assertSame(pack('v3', 0, 1, 3), substr($ico, 0, 6));
        foreach ([16, 32, 48] as $index => $size) {
            $frame = unpack('Vlength/Voffset', $ico, 14 + 16 * $index);
            $png = substr($ico, $frame['offset'], $frame['length']);
            $this->assertSame([$size, $size], array_slice(getimagesizefromstring($png), 0, 2));
        }
    }
}
