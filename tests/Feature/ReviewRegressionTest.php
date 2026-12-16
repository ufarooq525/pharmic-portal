<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Distribution\Models\Distributor;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewRegressionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::whereHas('role', fn ($q) => $q->where('is_owner', true))->firstOrFail());
        $this->travelTo('2026-12-16 10:00:00');
    }

    public function test_stock_receipt_starts_in_the_working_month(): void
    {
        $this->get('/inventory?period=2026-11')->assertOk()->assertSee('value="2026-11-30"', false);
        $this->get('/inventory?period=2026-12')->assertOk()->assertSee('value="2026-12-16"', false);
    }

    public function test_direct_view_and_csv_ignore_a_distributor_from_an_old_link(): void
    {
        $id = Distributor::sendsFiles()->firstOrFail()->id;
        $this->post('/customers/direct', ['name' => 'Direct Clinic', 'area' => 'Swat'])->assertSessionHasNoErrors();
        $this->post('/invoices', [
            'kind' => 'invoice', 'account' => 'c:'.\App\Modules\Distribution\Models\Customer::whereName('Direct Clinic')->firstOrFail()->id,
            'action' => 'issue', 'issued_on' => '2026-11-12',
            'lines' => [['product_id' => \App\Modules\Catalog\Models\Product::whereCode('GYN')->firstOrFail()->id, 'units' => 10]],
        ])->assertSessionHasNoErrors();
        $query = "?view=direct&period=2026-11&distributor=$id";
        $this->get('/sales'.$query)->assertOk()->assertSee('Direct Clinic')
            ->assertViewHas('filters', fn ($f) => $f['distributor'] === null);
        $this->assertStringContainsString('Direct Clinic', $this->get('/sales/export'.$query)->assertOk()->streamedContent());
        $invoice = \App\Modules\Billing\Models\Invoice::firstOrFail();
        $this->get('/invoices?period=2026-11')->assertOk()->assertSee('Rs '.fmt_price($invoice->lines()->firstOrFail()->rate));
    }

    public function test_shortcuts_follow_destination_permissions_even_without_imports(): void
    {
        $this->actingAs($user = User::factory()->role('salesman')->create());
        $this->assertFalse($user->can('imports.view'));
        foreach (['Assign' => 'customers.view', 'Invoices' => 'invoices.view', 'Medical reps' => 'reps.view', 'Upload' => 'imports.view'] as $cta => $ability) {
            $a = ['tone' => 'warn', 'what' => 'Check', 'detail' => 'Detail', 'url' => '/destination', 'cta' => $cta];
            $view = $this->view('sales::_attention', compact('a', 'user') + ['canUpload' => false]);
            $user->can($ability) ? $view->assertSee('/destination') : $view->assertDontSee('/destination');
        }
    }
}
