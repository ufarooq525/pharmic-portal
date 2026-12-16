<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Enums\LoginType;
use App\Modules\Access\Models\Role;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Imports\Actions\ConfirmImport;
use App\Modules\Imports\Enums\ImportStatus;
use App\Modules\Imports\Models\Import;
use App\Modules\Sales\Models\ClosedMonth;
use App\Modules\Sales\Support\MonthLock;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Closing a month locks everything that would change its figures, until someone allowed reopens it. */
class MonthLockTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-11-20 10:00:00');
        MonthLock::forget();
    }

    protected function tearDown(): void
    {
        MonthLock::forget();
        parent::tearDown();
    }

    private function owner(): User
    {
        return User::whereHas('role', fn ($q) => $q->where('is_owner', true))->firstOrFail();
    }

    private function import(): Import
    {
        $irfan = Distributor::where('name', 'Irfan Enterprises')->firstOrFail();
        $import = Import::create([
            'distributor_id' => $irfan->id, 'period' => '2026-10-01', 'status' => ImportStatus::NeedsReview, 'layout' => 'lineitem',
            'original_name' => 'x.PDF', 'file_path' => 'imports/2026-10/x.pdf', 'distributor_in_file' => 'IRFAN ENTERPRISES',
            'period_from' => '2026-10-01', 'period_to' => '2026-10-31', 'file_units' => 10, 'file_value' => 4170, 'parsed_units' => 10, 'parsed_value' => 4170,
            'checks' => [['key' => 'totals', 'ok' => true, 'message' => 'ok']],
            'customers' => [['code' => '101', 'name' => 'ZAMAN MEDICAL STORE', 'area' => 'TIMERGARA']],
            'uploaded_by' => $this->owner()->id,
        ]);
        $import->rows()->create(['customer_code' => '101', 'customer_name' => 'ZAMAN MEDICAL STORE', 'area' => 'TIMERGARA', 'trade_price' => 417,
            'product_name' => 'GYNOFOL TAB', 'product_id' => Product::where('code', 'GYN')->value('id'), 'units' => 10, 'bonus' => 2, 'value' => 4170]);

        return $import;
    }

    public function test_a_closed_month_refuses_every_change_until_it_is_reopened(): void
    {
        $import = $this->import();
        app(ConfirmImport::class)->handle($import, $this->owner());
        $irfan = Distributor::where('name', 'Irfan Enterprises')->value('id');
        $rep = MedicalRep::value('id');
        $this->actingAs($this->owner());

        $this->post('/months/2026-10/close', ['note' => 'Checked'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('closed_months', 1);
        $this->get('/dashboard?period=2026-10')->assertOk()->assertSee('October 2026 is closed');
        $this->get('/invoices?period=2026-10')->assertOk()->assertSee('October 2026 is closed, so its figures');

        $this->post("/imports/{$import->id}/reverse", ['reason' => 'x'])->assertSessionHasErrors();
        $this->assertTrue($import->fresh()->isConfirmed());
        $gyn = Product::where('code', 'GYN')->value('id');
        $invoice = ['account' => 'd:'.$irfan, 'kind' => 'invoice', 'issued_on' => '2026-10-15', 'lines' => [['product_id' => $gyn, 'units' => 5]], 'action' => 'issue'];
        $this->post('/invoices', $invoice)->assertSessionHasErrors('invoice');
        $this->post('/ledger/payments', ['account' => 'd:'.$irfan, 'paid_on' => '2026-10-15', 'amount' => 100, 'method' => 'cash'])->assertSessionHasErrors('month');
        $this->put("/payroll/{$rep}", ['period' => '2026-10', 'allowance' => 500])->assertSessionHasErrors('month');
        $this->put('/inventory/products/'.Product::where('code', 'GYN')->value('id'), ['opening' => 999])->assertSessionHasErrors('month');
        $this->assertDatabaseMissing('payments', ['amount' => 100]);

        // November is still open.
        $this->post('/ledger/payments', ['account' => 'd:'.$irfan, 'paid_on' => '2026-11-02', 'amount' => 100, 'method' => 'cash'])->assertSessionHasNoErrors();

        $this->post('/months/2026-10/reopen', [])->assertSessionHasErrors('reason');
        $this->post('/months/2026-10/reopen', ['reason' => 'Corrected file'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('closed_months', 0);
        $this->post('/invoices', $invoice)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('activity_logs', ['action' => 'Reopened month']);
    }

    public function test_a_closed_months_payroll_does_not_change_afterwards(): void
    {
        [$a, $b] = MedicalRep::orderBy('id')->take(2)->pluck('id')->all();
        $irfan = Distributor::where('name', 'Irfan Enterprises')->value('id');
        $this->actingAs($this->owner());
        $this->post('/invoices', ['account' => 'd:'.$irfan, 'kind' => 'invoice', 'issued_on' => '2026-10-15', 'medical_rep' => $a, 'action' => 'issue',
            'lines' => [['product_id' => Product::where('code', 'GYN')->value('id'), 'units' => 10]]])->assertSessionHasNoErrors();
        $incentive = fn (int $rep) => collect(app(\App\Modules\Payroll\Repositories\PayrollRepository::class)->month(\Carbon\CarbonImmutable::parse('2026-10-01'), $rep))->sum('incentive');
        $before = $incentive($a);
        $this->assertGreaterThan(0, $before);

        $this->post('/months/2026-10/close')->assertSessionHasNoErrors();
        \App\Modules\Billing\Models\Invoice::query()->update(['medical_rep_id' => $b]);   // e.g. a later data fix
        MonthLock::forget();

        $this->assertEqualsWithDelta($before, $incentive($a), 0.001);
        $this->assertEqualsWithDelta(0, $incentive($b), 0.001);
        $this->get("/payroll/{$a}/payslip?period=2026-10")->assertOk()->assertSee('Irfan Enterprises');
    }

    public function test_only_people_allowed_can_close_or_reopen_and_future_months_cannot_close(): void
    {
        $accounts = User::forceCreate(['name' => 'A', 'email' => 'a@example.com', 'password' => bcrypt('password-123'), 'is_active' => true,
            'login_type' => LoginType::Staff, 'role_id' => Role::where('name', 'Salesman')->value('id')]);
        $this->actingAs($accounts->fresh())->post('/months/2026-10/close')->assertForbidden();
        $this->assertSame(0, ClosedMonth::count());

        $this->actingAs($this->owner())->post('/months/2026-12/close')->assertSessionHasErrors('month');
        $this->assertSame(0, ClosedMonth::count());
    }
}
