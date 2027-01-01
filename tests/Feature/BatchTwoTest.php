<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Distribution\Models\Distributor;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BatchTwoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::whereHas('role', fn ($q) => $q->where('is_owner', true))->firstOrFail());
    }

    public function test_invoice_defaults_and_configurable_first_month(): void
    {
        $this->travelTo('2026-12-16 12:00:00');
        foreach (['2026-12' => '16', '2026-11' => '30', '2027-01' => '31'] as $month => $day) {
            $this->get('/invoices?new=1&period='.$month)->assertOk()
                ->assertSee('value="'.$month.'-'.$day.'" data-working-month', false)
                ->assertSee('id="bill-to-label"', false);
        }
        config(['pharmic.go_live' => '2026-11-01']);
        $months = $this->get('/dashboard?period=2026-12')->assertOk()->viewData('invoiceMonths');
        $this->assertSame(['2026-11', '2026-12'], array_column($months, 'month'));
    }

    public function test_invoice_entry_explains_document_types_and_keeps_register_controls(): void
    {
        $this->get('/invoices?period=2026-11&kind=return')->assertOk()
            ->assertSee('Back to history')->assertSee('Resume form')
            ->assertSee('A return brings stock back and credits the account.')
            ->assertSee('data-invoice-rep data-search', false)
            ->assertSee('Gynofol Tab · GYN')->assertSee('Invoice number or account');
        $this->get('/invoices?period=2026-11&kind=transfer_out')->assertOk()
            ->assertSee('Transfer reason (required)')->assertSee('Enter the reason, product and quantity');
    }

    public function test_presentation_and_admin_controls(): void
    {
        $this->assertSame('City Medical Store', imported_name('CITY MEDICAL STORE'));
        $this->assertSame('Dr McDonald', imported_name('Dr McDonald'));
        $this->get('/openings')->assertOk()->assertSeeInOrder(['Danger zone', 'Clear test data']);
        $this->get('/payroll')->assertOk()->assertSee('popovertarget="pay-actions-', false);
        $this->get('/ledger?account=d:'.Distributor::where('is_direct', false)->firstOrFail()->id)
            ->assertOk()->assertSee('Debit (Rs)')->assertDontSee('Total · Balance due');
    }
}
