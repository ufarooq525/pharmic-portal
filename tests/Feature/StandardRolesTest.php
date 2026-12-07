<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The install starts with Super admin, Accountant and Salesman, plus the built-in Medical rep login. */
class StandardRolesTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_the_standard_roles_exist_and_old_unused_ones_are_gone(): void
    {
        $this->assertSame(['Accountant', 'Salesman', 'Super admin'], Role::orderBy('name')->pluck('name')->all());
        $this->assertTrue(Role::where('name', 'Super admin')->value('is_owner'));
    }

    public function test_a_salesman_can_sell_but_not_run_the_back_office(): void
    {
        $salesman = User::factory()->role('salesman')->create();
        $this->actingAs($salesman);

        foreach (['/invoices', '/customers', '/ledger', '/inventory'] as $page) {
            $this->get($page)->assertOk();
        }
        $this->get('/dashboard')->assertRedirect(); // sent to the first page they may open
        foreach (['/imports', '/payroll', '/users', '/activity'] as $page) {
            $this->get($page)->assertForbidden();
        }
        $this->assertFalse($salesman->hasPermission('invoices.cancel'));
    }

    public function test_an_accountant_runs_the_back_office_but_not_users(): void
    {
        $this->actingAs(User::factory()->role('accountant')->create());

        foreach (['/dashboard', '/invoices', '/ledger', '/imports', '/payroll'] as $page) {
            $this->get($page)->assertOk();
        }
        $this->get('/users')->assertForbidden();
    }
}
