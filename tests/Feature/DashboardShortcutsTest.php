<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardShortcutsTest extends TestCase
{
    use RefreshDatabase;

    public function test_styled_shortcuts_keep_their_destinations_and_customer_pdf_upload(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::whereHas('role', fn ($role) => $role->where('is_owner', true))->firstOrFail());
        $period = ['period' => '2026-11'];
        $destinations = [
            'receipt' => route('invoices.index', $period + ['new' => 1]),
            'wallet' => route('ledger.index', $period),
            'warehouse' => route('inventory.index', $period),
            'upload' => route('imports.index', $period),
        ];

        $home = $this->get(route('dashboard', $period))->assertOk();
        foreach ($destinations as $task => $url) {
            $home->assertSee('href="'.e($url).'" data-task="'.$task.'"', false);
        }

        $this->get($destinations['upload'])->assertOk()
            ->assertSee('action="'.route('imports.store').'"', false)
            ->assertSee('accept="application/pdf,.pdf"', false)
            ->assertSee('The report must cover November 2026');
    }
}
