<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Ledger\Models\SupplierAccount;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResponsiveReleaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_invoice_preview_keeps_print_download_and_file_sharing_for_the_same_invoice(): void
    {
        $this->travelTo('2026-12-18');
        $this->seed();
        $this->seed(DemoSeeder::class);
        $this->actingAs(User::firstOrFail());
        $url = route('invoices.print', Invoice::firstOrFail());
        $this->get($url)->assertOk()
            ->assertSee('aria-label="Invoice actions"', false)
            ->assertSeeInOrder(['Print', 'Download PDF', 'Share PDF via WhatsApp or email'])
            ->assertSee('href="'.$url.'?format=pdf"', false)
            ->assertSee('data-share-pdf="'.$url.'?format=pdf"', false);
    }

    public function test_supplier_date_controls_keep_the_selected_period_and_export_range(): void
    {
        $this->seed();
        $this->actingAs(User::firstOrFail());
        $supplier = SupplierAccount::create(['name' => 'Sample manufacturer']);
        $range = ['from' => '2026-11-04', 'to' => '2026-11-19'];
        $this->get(route('suppliers.index', [$supplier, 'period' => '2026-11'] + $range))
            ->assertOk()->assertSee('Sample manufacturer')
            ->assertSeeInOrder(['value="2026-11-04"', 'value="2026-11-19"', 'Apply dates', 'Working month'], false)
            ->assertSee(route('suppliers.index', [$supplier, 'period' => '2026-11']))
            ->assertSee(route('suppliers.index', [$supplier] + $range + ['export' => 1]));
    }
}
