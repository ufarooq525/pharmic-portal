<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Enums\LoginType;
use App\Modules\Access\Models\Role;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Imports\Actions\ConfirmImport;
use App\Modules\Imports\Actions\RevertImport;
use App\Modules\Imports\Enums\ImportStatus;
use App\Modules\Imports\Models\Import;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Regression tests for the December 2026 audit findings. */
class AuditFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function import(bool $withReturn = false): Import
    {
        $irfan = Distributor::where('name', 'Irfan Enterprises')->firstOrFail();
        $gyn = Product::where('code', 'GYN')->value('id');
        $import = Import::create([
            'distributor_id' => $irfan->id, 'period' => '2026-10-01', 'status' => ImportStatus::NeedsReview, 'layout' => 'lineitem',
            'original_name' => 'x.PDF', 'file_path' => 'imports/2026-10/x.pdf', 'distributor_in_file' => 'IRFAN ENTERPRISES',
            'period_from' => '2026-10-01', 'period_to' => '2026-10-31', 'file_units' => 10, 'file_value' => 4170, 'parsed_units' => 10, 'parsed_value' => 4170,
            'checks' => [['key' => 'totals', 'ok' => true, 'message' => 'ok']],
            'customers' => [['code' => '101', 'name' => 'ZAMAN MEDICAL STORE', 'area' => 'TIMERGARA']],
            'uploaded_by' => $this->owner()->id,
        ]);
        $import->rows()->create(['customer_code' => '101', 'customer_name' => 'ZAMAN MEDICAL STORE', 'area' => 'TIMERGARA', 'trade_price' => 417,
            'product_name' => 'GYNOFOL TAB', 'product_id' => $gyn, 'units' => 10, 'bonus' => 2, 'value' => 4170]);
        if ($withReturn) {
            $import->rows()->create(['customer_code' => '101', 'customer_name' => 'ZAMAN MEDICAL STORE', 'area' => 'TIMERGARA', 'trade_price' => 417,
                'product_name' => 'GYNOFOL TAB', 'product_id' => $gyn, 'units' => -2, 'bonus' => 0, 'value' => -834]);
            $import->update(['file_units' => 8, 'file_value' => 3336, 'parsed_units' => 8, 'parsed_value' => 3336]);
        }

        return $import;
    }

    private function owner(): User
    {
        return User::whereHas('role', fn ($q) => $q->where('is_owner', true))->firstOrFail();
    }

    public function test_rep_assignment_survives_revert_and_reconfirm(): void
    {
        $import = $this->import();
        app(ConfirmImport::class)->handle($import, $this->owner());
        $rep = MedicalRep::value('id');
        $customer = Customer::firstOrFail();
        $this->actingAs($this->owner())->put("/customers/{$customer->id}/reps", ['rep_1' => $rep])->assertSessionHasNoErrors();
        $this->assertSame(1, $customer->medicalReps()->count());

        app(RevertImport::class)->handle($import->fresh(), $this->owner());
        app(ConfirmImport::class)->handle($import->fresh(), $this->owner());

        $this->assertSame(1, Customer::firstOrFail()->medicalReps()->count(), 'rep assignment lost after revert + confirm');
    }

    public function test_the_same_sales_cannot_be_invoiced_twice(): void
    {
        app(ConfirmImport::class)->handle($this->import(), $this->owner());
        $d = Distributor::where('name', 'Irfan Enterprises')->value('id');
        $c = Customer::value('id');
        $this->actingAs($this->owner());

        // Distributor-wide first: a customer invoice for the same month is refused.
        $this->post('/invoices', ['to' => 'd:'.$d, 'period' => '2026-10'])->assertSessionHasNoErrors();
        $this->post('/invoices', ['to' => 'c:'.$c, 'period' => '2026-10'])->assertSessionHasErrors('invoice');
        $this->assertSame(1, Invoice::where('status', 'issued')->count());

        // Customer first: a distributor-wide invoice is refused.
        $this->post('/invoices/'.Invoice::value('id').'/cancel', ['reason' => 'Bill per customer'])->assertSessionHasNoErrors();
        $this->post('/invoices', ['to' => 'c:'.$c, 'period' => '2026-10'])->assertSessionHasNoErrors();
        $this->post('/invoices', ['to' => 'd:'.$d, 'period' => '2026-10'])->assertSessionHasErrors('invoice');
        $this->assertSame(1, Invoice::where('kind', 'invoice')->where('status', 'issued')->count());
    }

    public function test_returns_go_on_their_own_return_invoice(): void
    {
        app(ConfirmImport::class)->handle($this->import(withReturn: true), $this->owner());
        $to = 'd:'.Distributor::where('name', 'Irfan Enterprises')->value('id');
        $this->actingAs($this->owner());

        $this->post('/invoices', ['to' => $to, 'period' => '2026-10'])->assertSessionHasNoErrors();
        $this->post('/invoices', ['to' => $to, 'period' => '2026-10', 'kind' => 'return'])->assertSessionHasNoErrors();
        $this->post('/invoices', ['to' => $to, 'period' => '2026-10', 'kind' => 'return'])->assertSessionHasErrors('invoice');

        $invoice = Invoice::where('kind', 'invoice')->firstOrFail();
        $return = Invoice::where('kind', 'return')->firstOrFail();
        $this->assertSame('INV-2610-0001', $invoice->number);
        $this->assertSame('RET-2610-0001', $return->number);
        // Gynofol: 0.5% withholding tax on the trade-price value. Sold 10 (Rs 4,170), returned 2 (Rs 834).
        $this->assertEqualsWithDelta(4170 + 20.85, $invoice->total, 0.01);
        $this->assertEqualsWithDelta(-(834 + 4.17), $return->total, 0.01);
        $this->assertEqualsWithDelta(-2, $return->units, 0.001);

        $this->get('/invoices?period=2026-10&kind=return&to='.$to)->assertOk()->assertSee('RET-2610-0001')->assertSee('Return invoice');
        $this->get("/invoices/{$return->id}/print")->assertOk()->assertSee('Return invoice');

        // Cancelling it reverses it with a credit note, and a new return invoice can be issued.
        $this->post("/invoices/{$return->id}/cancel", ['reason' => 'Wrong quantity'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('invoices', ['kind' => 'credit_note', 'credit_note_for_id' => $return->id]);
        $this->post('/invoices', ['to' => $to, 'period' => '2026-10', 'kind' => 'return'])->assertSessionHasNoErrors();
    }

    public function test_a_month_with_no_returns_has_no_return_invoice(): void
    {
        app(ConfirmImport::class)->handle($this->import(), $this->owner());
        $to = 'd:'.Distributor::where('name', 'Irfan Enterprises')->value('id');
        $this->actingAs($this->owner())->post('/invoices', ['to' => $to, 'period' => '2026-10', 'kind' => 'return'])->assertSessionHasErrors('invoice');
    }

    public function test_a_user_manager_cannot_widen_scope_or_take_over_a_stronger_account(): void
    {
        $irfan = Distributor::where('name', 'Irfan Enterprises')->value('id');
        $role = Role::forceCreate(['name' => 'Office manager', 'is_owner' => false]);
        $role->permissionRows()->create(['permission' => 'users.manage']);
        $manager = User::forceCreate(['name' => 'M', 'email' => 'm@example.com', 'password' => bcrypt('password-123'), 'is_active' => true,
            'login_type' => LoginType::Staff, 'role_id' => $role->id, 'distributor_ids' => [$irfan]]);
        $accountsRole = Role::where('name', 'Accounts')->firstOrFail();
        $accounts = User::forceCreate(['name' => 'A', 'email' => 'a@example.com', 'password' => bcrypt('password-123'), 'is_active' => true,
            'login_type' => LoginType::Staff, 'role_id' => $accountsRole->id]);

        $this->actingAs($manager);
        $this->put("/users/{$manager->id}", ['login_type' => 'staff', 'role_id' => $role->id, 'is_active' => 1, 'distributor_ids' => []]);
        $this->assertSame([$irfan], $manager->fresh()->visibleDistributorIds(), 'widened own scope');
        $this->put("/users/{$accounts->id}", ['login_type' => 'staff', 'role_id' => $role->id, 'is_active' => 1, 'distributor_ids' => [$irfan]]);

        $this->put("/users/{$accounts->id}", ['login_type' => 'staff', 'role_id' => $accountsRole->id, 'is_active' => 1, 'password' => 'new-password-123']);
        $this->assertFalse(\Hash::check('new-password-123', $accounts->fresh()->password), 'reset a stronger user\'s password');
        $this->assertSame($accountsRole->id, $accounts->fresh()->role_id);

        // A new staff login must stay inside the manager's own distributors.
        $this->post('/users', ['name' => 'N', 'email' => 'n@example.com', 'password' => 'password-1234', 'login_type' => 'staff', 'role_id' => $role->id]);
        $this->assertDatabaseMissing('users', ['email' => 'n@example.com']);
        $this->post('/users', ['name' => 'N', 'email' => 'n@example.com', 'password' => 'password-1234', 'login_type' => 'staff', 'role_id' => $role->id, 'distributor_ids' => [$irfan]]);
        $this->assertDatabaseHas('users', ['email' => 'n@example.com']);
    }

    public function test_payroll_and_the_activity_log_need_access_to_every_distributor(): void
    {
        $irfan = Distributor::where('name', 'Irfan Enterprises')->value('id');
        $accountsRole = Role::where('name', 'Accounts')->firstOrFail();
        $limited = User::forceCreate(['name' => 'L', 'email' => 'l@example.com', 'password' => bcrypt('password-123'), 'is_active' => true,
            'login_type' => LoginType::Staff, 'role_id' => $accountsRole->id, 'distributor_ids' => [$irfan]]);
        $this->assertTrue($limited->can('payroll.view'));

        $this->actingAs($limited->fresh())->get('/payroll?period=2026-10')->assertForbidden();
        $this->get('/payroll/'.MedicalRep::value('id').'/payslip?period=2026-10')->assertForbidden();
        $this->get('/dashboard?period=2026-10')->assertOk()->assertDontSee('MR payroll');

        $limited->forceFill(['distributor_ids' => null])->save();
        $this->actingAs($limited->fresh())->get('/payroll?period=2026-10')->assertOk();
    }
}
