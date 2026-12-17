<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Payroll\Repositories\PayrollRepository;
use App\Modules\Sales\Actions\CloseMonth;
use App\Modules\Sales\Support\MonthLock;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class MonthlyPayrollTest extends TestCase
{
    use RefreshDatabase;

    private MedicalRep $rep;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        MonthLock::forget();
        $this->travelTo('2026-12-17 11:30:00');
        $this->rep = MedicalRep::where('is_active', true)->firstOrFail();
        $this->rep->update(['base_salary' => 40000]);
        $this->owner = User::whereHas('role', fn ($q) => $q->where('is_owner', true))->firstOrFail();
        $this->actingAs($this->owner);
    }

    protected function tearDown(): void
    {
        MonthLock::forget();
        parent::tearDown();
    }

    private function row(string $period = '2026-11'): array
    {
        return app(PayrollRepository::class)->month(CarbonImmutable::parse($period.'-01'), $this->rep->id)[0];
    }

    private function payment(array $fields = []): array
    {
        return $fields + ['period' => '2026-11', 'kind' => 'salary', 'paid_on' => '2026-11-30', 'amount' => '10000.25', 'method' => 'bank', 'reference' => 'PAY-01', 'token' => (string) Str::uuid(), 'expected_due' => 40000];
    }

    private function profile(): array
    {
        return ['name' => 'Test Rep', 'territory' => 'Test City', 'is_active' => 1, 'employee_code' => 'REP-44', 'joined_on' => '2025-02-15', 'designation' => 'Manager', 'base_salary' => '45000.10', 'salary_from' => '2026-12'];
    }

    public function test_dated_profile_and_independent_month(): void
    {
        $this->put('/medical-reps/'.$this->rep->id, $this->profile())->assertSessionHasNoErrors();
        $this->assertEquals(40000, $this->row()['base']);
        $this->assertEquals(45000.10, $this->row('2026-12')['base']);
        $this->get('/medical-reps?edit='.$this->rep->id)->assertOk()->assertSee('45,000.10');
        $this->withCookie('working_period', '2026-09')->get('/payroll')->assertOk()->assertSee('December 2026 payroll')->assertCookieMissing('working_period');
        $this->get('/payroll?period=2026-11')->assertOk()->assertSee('November 2026 payroll')->assertCookieMissing('working_period');
        $this->get('/payroll/'.$this->rep->id.'/payslip?period=2026-12')->assertOk()->assertSee('REP-44')->assertSee('Manager');
    }

    public function test_package_and_manual_pf_with_recorded_balances_only(): void
    {
        $path = '/payroll/'.$this->rep->id;
        $this->put($path, ['period' => '2026-10', 'employee_pf' => 500, 'company_pf' => 750])->assertSessionHasNoErrors();
        $this->assertEquals(39500, $this->row('2026-10')['net']);
        $this->assertNull($this->row()['employee_pf']);
        $this->put($path, ['period' => '2026-11', 'expenses' => '100.10', 'mobile' => 350, 'miscellaneous' => 50, 'allowance' => 200, 'deductions' => 300, 'employee_pf' => 0, 'company_pf' => 400])->assertSessionHasNoErrors();
        $this->put($path, ['period' => '2026-11', 'employee_pf' => 0])->assertSessionHasNoErrors();
        $this->assertEquals(400, $this->row()['company_pf']);
        $this->assertEquals(40700.10, $this->row()['package']);
        $this->assertEquals(40400.10, $this->row()['net']);
        $this->put($path, ['period' => '2026-11', 'employee_pf' => '10.123'])->assertSessionHasErrors('employee_pf');
        $this->get($path.'/payslip?period=2026-11')->assertOk()->assertViewHas('fund', fn ($f) => $f->employee_open == 500 && $f->company_open == 750 && $f->employee == 500 && $f->company == 1150);
    }

    public function test_salary_freezes_once_and_settlement_is_separate_from_cash_cutoff(): void
    {
        $path = '/payroll/'.$this->rep->id;
        $first = $this->payment();
        $this->post($path.'/payments', $first)->assertSessionHasNoErrors();
        $this->post($path.'/payments', $first)->assertSessionHasErrors('amount');
        $this->assertEquals(29999.75, $this->row()['due']);
        $this->assertSame('Partly paid', $this->row()['status']);
        $this->put($path, ['period' => '2026-11', 'allowance' => 750])->assertSessionHasErrors('period');
        $this->put('/medical-reps/'.$this->rep->id, ['salary_from' => '2026-11'] + $this->profile())->assertSessionHasNoErrors();
        $this->assertEquals(40000, $this->row()['net']);
        $this->assertNotSame('Test Rep', $this->row()['profile']['name']);
        $this->post($path.'/payments', $this->payment(['expected_due' => '29999.75', 'amount' => '29999.76']))->assertSessionHasErrors('amount');
        $this->post($path.'/payments', $this->payment(['expected_due' => '29999.75', 'amount' => '29999.75', 'paid_on' => '2026-12-01']))->assertSessionHasNoErrors();
        $this->assertSame('Paid', $this->row()['status']);
        $this->get($path.'/payslip?period=2026-11')->assertOk()->assertSee('01-12-2026')->assertViewHas('cash', fn ($c) => $c->total == 10000.25);
        $this->get($path.'/payslip?period=2026-12')->assertOk()->assertViewHas('cash', fn ($c) => $c->total == 40000 && $c->ytd == 40000);
        $this->get($path.'/payslip?period=2027-01')->assertOk()->assertViewHas('cash', fn ($c) => $c->total == 40000 && ! $c->ytd);
        $this->assertDatabaseCount('payroll_payments', 2);
    }

    public function test_advance_cannot_be_recovered_twice_or_before_payment(): void
    {
        $path = '/payroll/'.$this->rep->id;
        $this->post($path.'/payments', $this->payment(['kind' => 'advance', 'amount' => 3000]))->assertSessionHasNoErrors();
        $this->put($path, ['period' => '2026-10', 'recovery' => 1])->assertSessionHasErrors('recovery');
        $this->put($path, ['period' => '2026-12', 'recovery' => 2000])->assertSessionHasNoErrors();
        $this->put($path, ['period' => '2026-11', 'recovery' => 1001])->assertSessionHasErrors('recovery');
        $this->put($path, ['period' => '2026-11', 'recovery' => 1000])->assertSessionHasNoErrors();
        $this->assertEquals(39000, $this->row()['net']);
        $this->assertEquals(0, $this->row()['paid']);
        $this->get($path.'/payslip?period=2026-12')->assertOk()->assertViewHas('cash', fn ($c) => $c->total == 3000)->assertViewHas('fund', fn ($f) => $f->recovered == 3000);
    }

    public function test_invalid_payments_leave_salary_editable_and_paid_slip_survives_closure(): void
    {
        $path = '/payroll/'.$this->rep->id;
        foreach ([
            ['amount', '1.231'], ['amount', 0], ['paid_on', '2026-12-18'], ['method', 'other'], ['token', null],
        ] as [$key,$bad]) {
            $this->post($path.'/payments', $this->payment([$key => $bad]))->assertSessionHasErrors($key);
        }
        $this->post($path.'/payments', $this->payment(['kind' => 'advance', 'paid_on' => '2026-10-31']))->assertSessionHasErrors('paid_on');
        $this->post($path.'/payments', $this->payment(['expected_due' => 39000]))->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('payroll_payments', 0);
        $this->assertFalse($this->row()['locked']);
        $this->get('/payroll?period=2026-11&edit='.$this->rep->id)->assertOk()->assertSee('Advance recovery');
        $this->get('/payroll?period=2026-11&pay='.$this->rep->id)->assertOk()->assertSee('Amount paid');
        $this->post($path.'/payments', $this->payment(['amount' => 40000]))->assertSessionHasNoErrors();
        $this->rep->update(['is_active' => false]);
        CloseMonth::run(CarbonImmutable::parse('2026-11-01'), $this->owner);
        $this->assertSame('Paid', $this->row()['status']);
        $this->assertEquals(40000, $this->row()['paid']);
        $this->get($path.'/payslip?period=2026-11')->assertOk()->assertSee('PAY-01');
    }

    public function test_month_locks_and_own_slip_access(): void
    {
        $path = '/payroll/'.$this->rep->id;
        CloseMonth::run(CarbonImmutable::parse('2026-11-01'), $this->owner);
        $this->post($path.'/payments', $this->payment())->assertSessionHasErrors('month');
        $this->post($path.'/payments', $this->payment(['period' => '2026-10']))->assertSessionHasErrors('month');
        $this->put('/medical-reps/'.$this->rep->id, ['salary_from' => '2026-11'] + $this->profile())->assertSessionHasErrors('month');
        $this->assertSame(40000.0, (float) $this->row()['net']);
        $this->actingAs(User::factory()->role('medical_rep')->create(['medical_rep_id' => $this->rep->id]));
        $this->get($path.'/payslip?period=2026-11')->assertOk();
        $this->get('/payroll/'.MedicalRep::whereKeyNot($this->rep->id)->value('id').'/payslip')->assertForbidden();
        $this->post($path.'/payments', $this->payment())->assertForbidden();
        $this->assertDatabaseCount('payroll_payments',0);
    }
}
