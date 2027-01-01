<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LotviaWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-10-25 10:00:00');
        $this->actingAs(User::whereHas('role', fn ($q) => $q->where('is_owner', true))->firstOrFail());
    }

    private function issue(string $name, int $day): Invoice
    {
        $account = 'd:'.Distributor::whereName($name)->firstOrFail()->id;
        $this->post('/invoices', [
            'kind' => 'invoice', 'account' => $account, 'action' => 'issue',
            'issued_on' => "2026-10-$day",
            'lines' => [['product_id' => Product::whereCode('GYN')->firstOrFail()->id, 'units' => 10, 'bonus' => 2]],
        ])->assertSessionHasNoErrors();

        return Invoice::latest('id')->firstOrFail();
    }

    public function test_workspace_pages_use_the_working_month_and_real_records(): void
    {
        $inv = $this->issue('Irfan Enterprises', 12);
        $this->get('/dashboard?period=2026-10')->assertOk()->assertSee('Welcome back')
            ->assertSee('Recent invoices')->assertSee($inv->number)->assertSee('New entry');
        $this->get('/work-board?period=2026-10')->assertOk()->assertSee('Collections')
            ->assertSee('Open statement')->assertSee($inv->number);
        $this->get('/work-board?period=2026-09')->assertOk()->assertDontSee($inv->number);
        $this->get('/sales-overview?period=2026-10')->assertOk()->assertSee('Sales analysis')
            ->assertDontSee('Six-month invoice trend')->assertDontSee('Recent invoices');
        $this->get('/sales/analysis?period=2026-10')->assertOk()->assertSee('Six-month invoice trend')
            ->assertSee('Irfan Enterprises')->assertDontSee('Recent invoices');
        $this->get('/month-end?period=2026-10')->assertOk()->assertSee('Close October')->assertSee('Month-end checklist');
    }

    public function test_register_and_statement_share_account_and_support_month_wide_search(): void
    {
        $one = $this->issue('Irfan Enterprises', 12);
        $two = $this->issue('Monal Enterprises', 13);
        $this->get('/invoices?period=2026-10')->assertOk()->assertSee('billing-summary')->assertSee('data-bill-row')
            ->assertSee('document-'.$one->id)->assertSee('document-'.$two->id)->assertSee('Cancel with credit note');
        foreach ([$one->number, 'Irfan'] as $search) {
            $this->get('/invoices?period=2026-10&search='.$search)->assertOk()
                ->assertSee($one->number)->assertDontSee($two->number)->assertSee('Gynofol');
        }
        $this->get('/invoices?period=2026-10&account='.$one->account().'&search=Monal')
            ->assertOk()->assertSee('No matching documents')->assertDontSee($two->number);
        $this->get('/ledger?period=2026-10&account='.$one->account())->assertOk()
            ->assertSee(route('invoices.index', ['period' => '2026-10', 'account' => $one->account(), 'new' => 1]));
        $this->get('/invoices?period=2026-10&account='.$one->account().'&new=1')->assertOk()
            ->assertSee('value="'.$one->account().'" selected', false);
    }

    public function test_customer_shortcuts_and_branded_export(): void
    {
        $this->post('/customers/direct', ['name' => 'Sample Store', 'area' => 'Swat'])->assertSessionHasNoErrors();
        $id = Customer::whereName('Sample Store')->firstOrFail()->id;
        $this->get('/customers?period=2026-10')->assertOk()
            ->assertSee(route('invoices.index', ['period' => '2026-10', 'account' => 'c:'.$id, 'new' => 1]))
            ->assertSee(route('ledger.index', ['period' => '2026-10', 'account' => 'c:'.$id, 'year' => 2026]));
        $brand = str(config('pharmic.brand'))->slug();
        $this->get('/reports/sales/export?period=2026-10')->assertDownload("{$brand}-sales-2026-10.csv");
    }

    public function test_single_page_return_is_priced_without_saving_and_preserves_inputs(): void
    {
        $url = '/invoices?period=2026-10&kind=return';
        $this->get($url)->assertOk()->assertDontSee('data-stage')
            ->assertSee('value="return" checked', false)->assertSee('name="lines[0][units]"', false)
            ->assertSee('data-bill-result')->assertSee(route('invoices.preview'))->assertDontSee('value="issue"', false);
        $draft = [
            'kind' => 'return', 'action' => 'preview', 'issued_on' => '2026-10-15',
            'account' => 'd:'.Distributor::whereName('Irfan Enterprises')->firstOrFail()->id,
            'lines' => [['product_id' => Product::whereCode('GYN')->firstOrFail()->id, 'units' => 0, 'bonus' => 0]],
        ];
        $this->from($url)->post('/invoices', $draft)->assertSessionHasErrors('lines.0.units');
        $this->get($url)->assertOk()->assertSee('value="'.$draft['account'].'" selected', false);
        $draft['lines'][0]['units'] = 5;
        $this->from($url)->post('/invoices', $draft)->assertSessionHasNoErrors();
        $this->get($url)->assertOk()->assertSee('name="lines[0][units]"', false)
            ->assertSee('5 paid')->assertSee('Issue return invoice');
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_live_pricing_is_read_only_and_checks_quantities_and_account_access(): void
    {
        $visible = Distributor::whereName('Irfan Enterprises')->firstOrFail()->id;
        $draft = [
            'action' => 'issue', 'issued_on' => '2026-10-15', 'account' => 'd:'.$visible,
            'lines' => [['product_id' => Product::whereCode('GYN')->firstOrFail()->id, 'units' => 5, 'bonus' => 1]],
        ];
        foreach (['invoice' => 'Issue invoice', 'return' => 'Issue return invoice'] as $kind => $label) {
            $draft['kind'] = $kind;
            $response = $this->postJson('/invoices/preview', $draft)->assertOk()
                ->assertJsonStructure(['summary', 'breakdown'])->assertDontSee('cost_price');
            $this->assertStringContainsString($label, $response->json('summary'));
            $this->assertStringContainsString('5 paid + 1 free', $response->json('summary'));
            $this->assertStringContainsString('Gynofol Tab', $response->json('breakdown'));
        }
        $this->actingAs(User::factory()->role('salesman')->create(['distributor_ids' => [$visible]]));
        $this->postJson('/invoices/preview', $draft)->assertOk();
        $draft['account'] = 'd:'.Distributor::whereName('Monal Enterprises')->firstOrFail()->id;
        $draft['lines'][0]['units'] = $draft['lines'][0]['bonus'] = 0;
        $this->postJson('/invoices/preview', $draft)->assertUnprocessable()->assertJsonValidationErrors(['account', 'lines.0.units']);
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_shortcuts_do_not_expand_role_or_distributor_access(): void
    {
        $visible = $this->issue('Irfan Enterprises', 12);
        $hidden = $this->issue('Monal Enterprises', 13);
        $limited = User::factory()->role('salesman')->create(['distributor_ids' => [$visible->distributor_id]]);
        $this->actingAs($limited);
        $this->get('/invoices?period=2026-10')->assertOk()->assertSee($visible->number)
            ->assertDontSee($hidden->number)->assertDontSee('Cancel with credit note')->assertDontSee('Work board');
        $this->get('/invoices?period=2026-10&search=Monal')->assertOk()->assertDontSee($hidden->number);
        foreach (['/work-board', '/sales-overview', '/month-end'] as $url) {
            $this->get($url)->assertForbidden();
        }
    }
}
