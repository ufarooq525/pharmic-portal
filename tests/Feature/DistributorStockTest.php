<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Role;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Imports\Actions\ConfirmImport;
use App\Modules\Imports\Models\Import;
use App\Modules\Sales\Models\ClosedMonth;
use App\Modules\Sales\Models\StockMovement;
use App\Modules\Sales\Repositories\DistributorStockRepository;
use App\Modules\Sales\Support\MonthLock;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DistributorStockTest extends TestCase
{
    use RefreshDatabase;

    private Distributor $d;

    private Product $p;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        MonthLock::forget();
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-12-17');
        $this->actingAs($this->owner = User::firstOrFail());
        $this->d = Distributor::whereName('Irfan Enterprises')->firstOrFail();
        $this->p = Product::whereCode('GYN')->firstOrFail();
    }

    private function file(): Import
    {
        $file = Import::create([
            'distributor_id' => $this->d->id, 'period' => '2026-11-01', 'status' => 'needs_review', 'layout' => 'lineitem',
            'original_name' => 'monthly.PDF', 'file_path' => 'imports/2026-11/month.pdf', 'distributor_in_file' => 'IRFAN ENTERPRISES',
            'period_from' => '2026-11-01', 'period_to' => '2026-11-30', 'file_units' => 10, 'file_value' => 4170, 'parsed_units' => 10, 'parsed_value' => 4170,
            'checks' => [['key' => 'totals', 'ok' => true, 'message' => 'ok']],
            'customers' => [['code' => '101', 'name' => 'Test store', 'area' => 'TIMERGARA']], 'uploaded_by' => $this->owner->id,
        ]);
        $file->rows()->create(['customer_code' => '101', 'customer_name' => 'Test store', 'area' => 'TIMERGARA',
            'trade_price' => 417, 'product_name' => $this->p->name, 'product_id' => $this->p->id, 'units' => 10, 'bonus' => 2, 'value' => 4170]);
        ConfirmImport::run($file, $this->owner);

        return $file->fresh();
    }

    private function row(string $period = '2026-11'): array
    {
        return $this->get('/sales/distributor-stock?period='.$period.'&distributor='.$this->d->id)
            ->assertOk()->viewData('rows')[$this->p->id];
    }

    private function save(?int $n)
    {
        return $this->post('/sales/distributor-stock/'.$this->d->id, ['period' => '2026-11',
            'entries' => [['product' => $this->p->id, 'packs' => $n]]]);
    }

    public function test_openings_carry_only_through_confirmed_months_and_include_bonus_and_returns(): void
    {
        foreach ([['invoice', 30, 4], ['return', 3, 1]] as [$kind, $units, $bonus]) {
            $this->post('/invoices', ['account' => 'd:'.$this->d->id, 'issued_on' => '2026-11-12', 'kind' => $kind, 'action' => 'issue',
                'lines' => [['product_id' => $this->p->id, 'units' => $units, 'bonus' => $bonus]]])->assertSessionHasNoErrors();
        }
        $stock = StockMovement::sum('units');
        $this->file();
        $this->assertNull($this->row()['closing']);
        $this->save(0)->assertSessionHasNoErrors();
        $row = $this->row();
        $this->assertEquals(30, $row['incoming']);
        $this->assertEquals(12, $row['sold']);
        $this->assertEquals(18, $row['closing']);
        $this->save(100)->assertSessionHasNoErrors();
        $this->assertEquals(118, $this->row('2026-12')['opening']);
        $this->assertNull($this->row('2026-12')['closing']);
        $this->assertNull($this->row('2027-01')['opening']);
        $this->save(null)->assertSessionHasNoErrors();
        $this->assertNull($this->row()['opening']);
        $this->assertEquals($stock, StockMovement::sum('units'));
    }

    public function test_inventory_adds_what_the_distributors_hold_to_our_stock(): void
    {
        $this->post('/invoices', ['account' => 'd:'.$this->d->id, 'issued_on' => '2026-11-12', 'kind' => 'invoice', 'action' => 'issue',
            'lines' => [['product_id' => $this->p->id, 'units' => 30, 'bonus' => 4]]])->assertSessionHasNoErrors();
        $file = $this->file();
        $this->save(0)->assertSessionHasNoErrors();
        $sending = Distributor::where('is_direct', false)->count();

        // Several distributors at once give each one the same figures as its own page.
        $all = app(DistributorStockRepository::class)
            ->months(Distributor::where('is_direct', false)->get(), CarbonImmutable::parse('2026-11-01'));
        $this->assertSame($this->row()['closing'], $all[$this->d->id]['rows'][$this->p->id]['closing']);

        $page = $this->get('/inventory?period=2026-11')->assertOk()->assertSee('Our stock + distributors’ stock');
        $ours = $page->viewData('rows')->firstWhere('id', $this->p->id)['closing'];
        $held = $page->viewData('atDistributors')['products'][$this->p->id];
        // 30 + 4 delivered, 10 + 2 sold to customers: 22 worked out. The other distributors have no figures yet.
        $this->assertEquals(['packs' => 22, 'reported' => 0, 'expected' => 1, 'unknown' => $sending - 1], $held);
        $page->assertSee(fmt_num($ours + 22));

        // A verified stock report's closing count wins over the worked-out figure.
        $file->update(['stock_report' => ['period_from' => '2026-11-01', 'period_to' => '2026-11-30', 'items' => [['name' => $this->p->name, 'opening_units' => 0, 'closing_units' => 14]]],
            'stock_report_checks' => array_map(fn ($key) => ['key' => $key, 'ok' => true], ['ssr_totals', 'ssr_period', 'ssr_distributor'])]);
        $held = $this->get('/inventory?period=2026-11')->viewData('atDistributors')['products'][$this->p->id];
        $this->assertEquals([14, 1, 0], [$held['packs'], $held['reported'], $held['expected']]);

        // Only for those who may see the files, and only their distributors.
        $this->actingAs(User::factory()->role('accounts')->create(['distributor_ids' => [$this->d->id]]));
        $this->assertSame(1, $this->get('/inventory?period=2026-11')->assertOk()->viewData('atDistributors')['distributors']);
        $role = Role::create(['name' => 'Stock only']);
        $role->permissionRows()->create(['permission' => 'stock.view']);
        $this->actingAs(User::factory()->withRole($role)->create());
        $this->get('/inventory?period=2026-11')->assertOk()->assertViewHas('atDistributors', null)->assertDontSee('Our stock + distributors’ stock');
    }

    public function test_only_verified_full_month_reports_supply_openings_and_variance(): void
    {
        $file = $this->file();
        $file->update(['stock_report' => ['period_from' => '2026-11-01', 'period_to' => '2026-11-30',
            'items' => [['name' => $this->p->name, 'opening_units' => 22, 'closing_units' => 14]]]]);
        $this->assertNull($this->row()['opening']);
        $file->update(['stock_report_checks' => array_map(fn ($key) => ['key' => $key, 'ok' => true], ['ssr_totals', 'ssr_period', 'ssr_distributor'])]);
        $this->assertEquals(4, $this->row()['gap']);
        $this->save(30)->assertSessionHasNoErrors();
        $this->assertTrue($this->row()['changed']);
        $this->assertEquals(-4, $this->row()['gap']);
    }

    public function test_openings_are_scoped_and_locked(): void
    {
        $this->save(-1)->assertSessionHasErrors('entries.0.packs');
        $this->actingAs(User::factory()->role('viewer')->create());
        $this->save(1)->assertForbidden();
        $this->actingAs(User::factory()->role('accountant')->create(['distributor_ids' => [Distributor::direct()->id]]));
        $this->save(1)->assertForbidden();
        $this->actingAs($this->owner);
        ClosedMonth::create(['period' => '2026-12-01', 'closed_by' => $this->owner->id, 'closed_at' => now()]);
        MonthLock::forget();
        $this->save(1)->assertSessionHasErrors('month');
        MonthLock::forget();
        $this->assertDatabaseCount('distributor_openings', 0);
    }
}
