<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Role;
use App\Modules\Billing\Actions\CancelInvoice;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Actions\SaveDirectCustomer;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Imports\Actions\ConfirmImport;
use App\Modules\Imports\Enums\ImportStatus;
use App\Modules\Imports\Models\Import;
use App\Modules\Ledger\Repositories\AccountDirectory;
use App\Modules\Sales\Models\SaleLine;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerRegistersTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private int $distributor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-11-18 10:00:00');
        $this->owner = User::whereHas('role', fn ($q) => $q->where('is_owner', true))->firstOrFail();
        $this->actingAs($this->owner);
        $this->distributor = Distributor::whereName('Irfan Enterprises')->value('id');
    }

    private function confirm(string $month = '2026-11', ?string $code = null): Import
    {
        $start = CarbonImmutable::parse($month.'-01');
        $import = Import::create([
            'distributor_id' => $this->distributor, 'period' => $start, 'status' => ImportStatus::NeedsReview,
            'layout' => 'lineitem', 'original_name' => 'sample.pdf', 'file_path' => 'imports/sample.pdf',
            'distributor_in_file' => 'IRFAN ENTERPRISES', 'period_from' => $start, 'period_to' => $start->endOfMonth(),
            'file_units' => 10, 'file_value' => 4170, 'parsed_units' => 10, 'parsed_value' => 4170,
            'checks' => [['key' => 'totals', 'ok' => true, 'message' => 'ok']],
            'customers' => [['code' => $code, 'name' => 'Cedar Store', 'area' => 'Swat']],
            'uploaded_by' => $this->owner->id,
        ]);
        $import->rows()->create([
            'customer_code' => $code, 'customer_name' => 'Cedar Store', 'area' => 'Swat',
            'trade_price' => 417, 'product_name' => 'GYNOFOL TAB', 'product_id' => Product::whereCode('GYN')->value('id'),
            'units' => 10, 'bonus' => 2, 'value' => 4170,
        ]);

        return ConfirmImport::run($import, $this->owner);
    }

    public function test_equal_names_are_distinct_in_search_lists_print_export_and_ledger(): void
    {
        $this->confirm(code: 'PDF-123');
        $direct = SaveDirectCustomer::run(['name' => 'Cedar Store', 'code' => 'DIRECT-321'], null, opening: -1200);
        $this->get('/customers/direct?print=1')->assertOk()->assertSee('DIRECT-321')->assertDontSee('PDF-123')
            ->assertSee('Paid in advance')->assertViewHas('totals', fn ($totals) => $totals->units == 0)
            ->assertViewHas('counts', fn ($counts) => $counts['all'] === 1);
        $this->get('/customers/distributor?print=1')->assertOk()->assertSee('PDF-123')->assertDontSee('DIRECT-321')
            ->assertViewHas('totals', fn ($totals) => $totals->units == 10)->assertViewHas('counts', fn ($counts) => $counts['all'] === 1);
        $csv = $this->get('/customers/export?register=direct')->assertOk()->streamedContent();
        $this->assertStringContainsString('DIRECT-321', $csv);
        $this->assertStringNotContainsString('PDF-123', $csv);
        $csv = $this->get('/customers/export?register=distributor')->assertOk()->streamedContent();
        $this->assertStringContainsString('PDF-123', $csv);
        $this->assertStringNotContainsString('DIRECT-321', $csv);
        $this->getJson('/find?q=Cedar')->assertJsonFragment(['type' => 'Direct customer'])
            ->assertJsonFragment(['type' => 'Distributor customer'])->assertSee('Irfan Enterprises');
        $this->get('/ledger?type=customer')->assertViewHas('summary', fn ($s) => $s->accounts === 1 && $s->advance === 1);
        $this->get('/ledger?type=distributor')->assertDontSee('DIRECT-321');
        $this->assertStringNotContainsString('Cedar Store', $this->get('/ledger/balances/export?type=distributor')->streamedContent());
        $this->assertStringNotContainsString('Irfan Enterprises', $this->get('/ledger/balances/export?type=customer')->streamedContent());
        $this->get('/customers?register=distributor&distributor='.$direct->distributor_id)->assertDontSee('DIRECT-321');
    }

    public function test_name_correction_survives_file_replacement_and_next_month_without_changing_money(): void
    {
        $first = $this->confirm();
        $customer = Customer::sole();
        $before = app(AccountDirectory::class)->summary(null);
        $this->patch("/customers/{$customer->id}/display-name", ['display_name' => 'Pine Pharmacy', 'code' => 'changed'])->assertSessionHasNoErrors();
        $this->assertSame('Cedar Store', $first->fresh()->customers[0]['name']);
        $this->confirm();
        $this->confirm('2026-12');
        $this->assertSame($customer->id, Customer::sole()->id);
        $this->assertSame('Pine Pharmacy', $customer->fresh()->name);
        $this->assertSame($customer->match_key, $customer->fresh()->match_key);
        $this->assertNull($customer->fresh()->code);
        $this->assertEquals(20, $customer->saleLines()->sum('units'));
        $this->assertEquals($before, app(AccountDirectory::class)->summary(null));
        $this->assertDatabaseHas('customer_name_history', ['customer_id' => $customer->id, 'previous_name' => 'Cedar Store', 'changed_by' => $this->owner->id]);
        $this->get('/customers?register=distributor&q=Cedar')->assertSee('Pine Pharmacy');
        $this->getJson('/find?q=Cedar')->assertJsonFragment(['name' => 'Pine Pharmacy']);
    }

    public function test_correction_requires_both_permissions_and_the_specific_distributor(): void
    {
        $this->confirm(code: '123');
        $c = Customer::sole();
        $direct = SaveDirectCustomer::run(['name' => 'Direct clinic'], null);
        $url = "/customers/{$c->id}/display-name";
        $data = ['display_name' => 'Corrected store'];
        $this->patch("/customers/{$direct->id}/display-name", $data)->assertForbidden();
        $both = ['imports.upload', 'imports.view', 'customers.view'];
        foreach ([[['customers.view'], $this->distributor], [['imports.upload', 'imports.view'], $this->distributor],
            [$both, $direct->distributor_id], [$both, $this->distributor]] as $index => [$permissions, $scope]) {
            $role = Role::create(['name' => "Correction test $index"]);
            foreach ($permissions as $permission) {
                $role->permissionRows()->create(['permission' => $permission]);
            }
            $this->actingAs(User::factory()->withRole($role)->create(['distributor_ids' => [$scope]]));
            if ($index < 3) {
                $this->patch($url, $data)->assertForbidden();
                $this->assertSame('Cedar Store', $c->fresh()->name);
            } else {
                $this->get('/customers?register=direct')->assertForbidden();
                $this->patch($url, $data)->assertSessionHasNoErrors();
            }
        }
        $this->assertSame('Corrected store', $c->fresh()->name);
        $this->assertSame('123', $c->fresh()->code);
        $this->actingAs($this->owner);
        $this->confirm('2026-12', '123');
        $this->assertSame('Corrected store', Customer::where('distributor_id', $this->distributor)->sole()->name);
    }

    public function test_all_customers_lists_one_reps_direct_and_distributor_sales_together(): void
    {
        $rep = MedicalRep::where('is_active', true)->orderBy('id')->firstOrFail();
        // A file credits the rep assigned when it is confirmed: assign after October, credit November.
        $this->confirm('2026-10', 'PDF-123');
        $this->put('/customers/'.Customer::whereCode('PDF-123')->value('id').'/reps', ['rep' => $rep->id])->assertSessionHasNoErrors();
        $this->confirm('2026-11', 'PDF-123');
        $direct = SaveDirectCustomer::run(['name' => 'Oak Pharmacy', 'area' => 'Swat'], $rep->id);
        $this->post('/invoices', ['account' => 'c:'.$direct->id, 'kind' => 'invoice', 'issued_on' => '2026-11-10',
            'action' => 'issue', 'medical_rep' => (string) $rep->id, 'lines' => [['product_id' => Product::whereCode('GYN')->value('id'), 'units' => 5]]])
            ->assertSessionHasNoErrors();
        $directValue = (float) SaleLine::where('customer_id', $direct->id)->sum('value_tp');

        $this->get('/customers/all?rep='.$rep->id)->assertOk()
            ->assertSee('Oak Pharmacy')->assertSee('PDF-123')->assertSee('Our invoices')->assertSee('Irfan Enterprises')
            ->assertDontSee('id="f-distributor"', false)
            ->assertViewHas('counts', fn ($counts) => $counts['all'] === 2)
            ->assertViewHas('totals', fn ($t) => $directValue > 0 && $t->units == 15 && abs($t->direct_value - $directValue) < 0.01 && abs($t->discount - 417) < 0.01);
        $csv = $this->get('/customers/export?register=all&rep='.$rep->id)->assertOk()->streamedContent();
        $this->assertStringContainsString('Oak Pharmacy', $csv);
        $this->assertStringContainsString('PDF-123', $csv);
        $this->get('/customers/distributor?rep='.$rep->id)->assertDontSee('Oak Pharmacy');
    }

    public function test_the_direct_customers_download_shows_the_current_balance_like_the_page(): void
    {
        $c = SaveDirectCustomer::run(['name' => 'Balance store', 'area' => 'Mardan'], null);
        $this->post('/invoices', ['account' => 'c:'.$c->id, 'kind' => 'invoice', 'issued_on' => '2026-11-10',
            'action' => 'issue', 'medical_rep' => 'none', 'lines' => [['product_id' => Product::whereCode('GYN')->value('id'), 'units' => 3]]])
            ->assertSessionHasNoErrors();
        $balance = (float) app(AccountDirectory::class)->customerBalances(Distributor::direct()->id, [$c->id])[$c->id];
        $this->assertGreaterThan(0, $balance);

        $csv = $this->get('/customers/export?register=direct')->assertOk()->streamedContent();
        $this->assertStringContainsString('Current balance', $csv);
        $line = collect(explode("\n", $csv))->first(fn ($l) => str_contains($l, 'Balance store'));
        $this->assertStringContainsString('Outstanding', $line);
        $this->assertStringContainsString((string) round($balance, 2), $line);
        $this->get('/customers/export?register=direct&format=pdf')->assertOk()->assertHeader('content-type', 'application/pdf');

        // Without ledger access the balance stays out, as on the page.
        $role = Role::create(['name' => 'Customer viewer']);
        $role->permissionRows()->create(['permission' => 'customers.view']);
        $this->actingAs(User::factory()->withRole($role)->create());
        $this->assertStringNotContainsString('Current balance', $this->get('/customers/export?register=direct')->assertOk()->streamedContent());
    }

    public function test_direct_reprints_and_credit_notes_keep_the_original_billing_label(): void
    {
        $c = SaveDirectCustomer::run(['name' => 'Original store', 'area' => 'Swat'], null);
        foreach ([1, 2] as $units) {
            $this->post('/invoices', ['account' => 'c:'.$c->id, 'kind' => 'invoice', 'issued_on' => '2026-11-10',
                'action' => 'issue', 'medical_rep' => 'none', 'lines' => [['product_id' => Product::whereCode('GYN')->value('id'), 'units' => $units]]])
                ->assertSessionHasNoErrors();
        }
        $this->get('/customers/direct')->assertOk()->assertSee('Last invoice 10 Nov 2026')->assertDontSee('id="f-distributor"', false);
        $issued = Invoice::oldest('id')->firstOrFail();
        $this->assertSame('Original store, Swat', $issued->bill_to_snapshot);
        Invoice::whereKeyNot($issued->id)->update(['bill_to_snapshot' => null]);
        $this->put("/customers/{$c->id}/direct", ['name' => 'Next store', 'area' => 'Mardan'])->assertSessionHasNoErrors();
        $this->put("/customers/{$c->id}/direct", ['name' => 'New store'])->assertSessionHasNoErrors();
        $this->assertSame(2, Invoice::where('bill_to_snapshot', 'Original store, Swat')->count());
        $this->get("/invoices/{$issued->id}/print")->assertOk()->assertSee('Original store, Swat');
        $this->get('/customers?register=direct&q=Original')->assertSee('New store');
        $this->assertSame('Original store, Swat', CancelInvoice::run($issued->fresh(), 'Correction', $this->owner)->billTo());
    }
}
