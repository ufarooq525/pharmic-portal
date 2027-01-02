<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Support\Navigation;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Models\MedicalRep;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SidebarNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-11-20 10:00:00');
        $this->actingAs(User::firstOrFail());
    }

    /** Read just the navigation, so a page heading cannot stand in for a missing menu entry. */
    private function pages(string $path): string
    {
        $html = $this->get($path)->assertOk()->getContent();
        $this->assertSame(1, preg_match('/<nav aria-label="Pages".*?<\/nav>/s', $html, $matches));

        return $matches[0];
    }

    public function test_sections_keep_the_working_month_and_only_link_to_available_pages(): void
    {
        $menu = $this->pages('/dashboard?period=2026-10');
        foreach (['Overview', 'Sales', 'Accounts &amp; ledgers', 'Inventory', 'People', 'Finance', 'Reports', 'Administration'] as $section) {
            $this->assertStringContainsString('data-section="'.$section.'"', $menu);
        }
        $this->assertStringContainsString('Search menu', $menu);
        $this->assertStringContainsString('data-drawer="#receive"', $menu);
        $this->assertStringContainsString('Offline devices', $menu);
        $this->assertSame(Route::has('sales.analysis'), str_contains($menu, 'data-page="sales.analysis"'));
        $this->assertStringContainsString('href="'.route('payroll.index').'"', $menu);
        $this->assertStringContainsString('href="'.route('inventory.combined', ['period' => '2026-10']).'"', $menu);
        $this->assertStringContainsString('href="'.e(route('reports.show', ['type' => 'profit', 'period' => '2026-10'])).'"', $menu);
        $this->assertStringContainsString('href="'.e(route('invoices.index', ['kind' => 'return', 'period' => '2026-10'])).'#new-invoice"', $menu);
    }

    public function test_related_pages_mark_only_their_own_link_current(): void
    {
        foreach ([
            '/inventory/combined' => 'inventory.combined',
            '/inventory' => 'inventory.index', '/inventory?edit=1' => 'adjust', '/inventory?batches=1' => 'batches',
            '/inventory/receipts' => 'inventory.receipts.index', '/inventory/products' => 'products.index',
            '/invoices?kind=return' => 'returns', '/ledger/cash' => 'ledger.cash', '/ledger/suppliers' => 'suppliers.index',
            '/ledger/direct?choose_rep=1' => 'ledger.direct', '/reports/profit' => 'profit', '/reports/customers' => 'files',
            '/users?q=Salesman' => 'salesmen', '/customers/all' => 'customers.index',
        ] as $url => $page) {
            $menu = $this->pages($url);
            $this->assertSame(1, substr_count($menu, 'aria-current="page"'), $url);
            $this->assertMatchesRegularExpression('/data-page="'.preg_quote($page, '/').'"[^>]*aria-current="page"/', $menu, $url);
        }
    }

    public function test_restricted_and_medical_rep_users_never_get_inaccessible_shortcuts(): void
    {
        $limited = User::factory()->role('accounts')->create(['distributor_ids' => [Distributor::sendsFiles()->firstOrFail()->id]]);
        $this->actingAs($limited);
        $menu = $this->pages('/ledger');
        foreach (['ledger.direct', 'suppliers.index', 'payroll.index', 'payroll.salesmen', 'payroll.packs', 'activity.index', 'offline.devices'] as $page) {
            $this->assertStringNotContainsString('data-page="'.$page.'"', $menu);
        }
        $this->get('/ledger/direct?choose_rep=1')->assertNotFound();
        $this->actingAs(User::factory()->role('medical_rep')->create(['medical_rep_id' => MedicalRep::firstOrFail()->id]));
        $territory = $this->pages('/my-territory');
        $this->assertStringContainsString('My territory', $territory);
        $this->assertSame(1, substr_count($territory, 'data-page='));
        $this->assertStringNotContainsString('Search menu', $territory);
        $this->get('/inventory?batches=1')->assertForbidden();
    }

    public function test_a_custom_role_keeps_its_original_landing_page_and_action_gates(): void
    {
        $role = Role::create(['name' => 'Inventory and import reader']);
        foreach (['imports.view', 'stock.view', 'payroll.view'] as $permission) {
            $role->permissionRows()->create(['permission' => $permission]);
        }
        $user = User::factory()->withRole($role)->create();
        $this->assertSame('inventory.index', Navigation::home($user));
        $this->actingAs($user)->get('/dashboard')->assertRedirect(route('inventory.index'));
        $menu = $this->pages('/inventory');
        $this->assertStringContainsString('Stock received', $menu);
        $this->assertStringContainsString('Combined inventory', $menu);
        $this->get('/inventory/combined')->assertOk()->assertDontSee('/sales/distributor-stock');
        $this->assertStringContainsString('Rep payroll', $menu);
        foreach (['Receive stock', 'Edit stock', 'Salesman payments', 'Per-pack incentives', 'Distributor reports', 'Accounts &amp; ledgers'] as $label) {
            $this->assertStringNotContainsString($label, $menu);
        }
    }

    public function test_rep_picker_and_batch_list_use_the_existing_ledger_and_stock_data(): void
    {
        $this->get('/ledger/direct?period=2026-10&choose_rep=1')->assertOk()
            ->assertSee('Open rep ledger')->assertSee('31 Oct 2026')->assertSee(MedicalRep::where('is_active', true)->firstOrFail()->name);
        $this->get('/inventory?batches=1')->assertOk()->assertSee('No numbered batches');
        $id = Product::whereCode('GYN')->firstOrFail()->id;
        $this->post('/inventory/receipts', ['received_on' => '2026-11-02', 'supplier' => 'Factory', 'lines' => [
            ['product_id' => $id, 'units' => 20, 'unit_cost' => 74, 'batch_number' => 'LATER', 'expiry_date' => '2027-01-31'],
            ['product_id' => $id, 'units' => 10, 'unit_cost' => 74, 'batch_number' => 'EARLY', 'expiry_date' => '2026-11-05'],
        ]])->assertSessionHasNoErrors();
        $this->get('/inventory?period=2026-10&batches=1')->assertOk()
            ->assertSeeInOrder(['EARLY', 'Expired', 'LATER', 'Expires soon'])
            ->assertSee(route('inventory.card', [$id, 'period' => '2026-10']));
    }
}
