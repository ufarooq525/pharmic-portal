<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The business works with three staff roles plus the medical rep login:
 *  - Super admin (the old Owner role): everything, including users and roles.
 *  - Accountant (the old Accounts role, plus cancelling, removing payments and closing months).
 *  - Salesman (new): adds customers, issues invoices and records the payments they collect.
 * "Data entry" and "Viewer" are removed when nobody has them; if someone still does, they stay
 * so nobody loses access silently. Ticks can still be changed per role in Users & roles.
 * The permission lists are frozen here on purpose.
 */
return new class extends Migration
{
    private const ACCOUNTANT = [
        'dashboard.view', 'months.close',
        'imports.view', 'imports.upload', 'imports.confirm',
        'customers.view', 'customers.assign', 'customers.add',
        'distributors.view', 'reps.view', 'reps.edit',
        'products.view', 'stock.view', 'stock.receive', 'stock.revert',
        'ledger.view', 'ledger.record', 'ledger.remove',
        'invoices.view', 'invoices.issue', 'invoices.cancel',
        'payroll.view', 'payroll.adjust', 'activity.view',
    ];

    private const SALESMAN = [
        'customers.view', 'customers.add',
        'products.view', 'stock.view',
        'invoices.view', 'invoices.issue',
        'ledger.view', 'ledger.record',
    ];

    public function up(): void
    {
        $now = now();

        DB::table('roles')->where('is_owner', true)->update([
            'name' => 'Super admin',
            'description' => 'Can do everything, including users and roles. Cannot be changed or deleted.',
            'updated_at' => $now,
        ]);

        $accountant = $this->rename('Accounts', 'Accountant', 'Invoices, credit notes, payments, ledger, distributor files, stock, payroll and closing months.');
        $this->grant($accountant, self::ACCOUNTANT);

        $salesman = DB::table('roles')->where('name', 'Salesman')->value('id')
            ?? DB::table('roles')->insertGetId([
                'name' => 'Salesman',
                'description' => 'Adds customers, issues invoices and records payments they collect. Sees products and stock.',
                'is_owner' => false, 'created_at' => $now, 'updated_at' => $now,
            ]);
        $this->grant($salesman, self::SALESMAN);

        foreach (['Data entry', 'Viewer'] as $old) {
            $id = DB::table('roles')->where('name', $old)->value('id');
            if ($id && ! DB::table('users')->where('role_id', $id)->exists()) {
                DB::table('role_permission')->where('role_id', $id)->delete();
                DB::table('roles')->where('id', $id)->delete();
            }
        }
    }

    public function down(): void
    {
        DB::table('roles')->where('is_owner', true)->update(['name' => 'Owner', 'description' => 'Can do everything. Cannot be changed or deleted.']);
        $this->rename('Accountant', 'Accounts', 'Confirms imports, records payments, issues invoices and runs payroll.');
        // Salesman and any removed roles are left as they are: people may have been given them since.
    }

    /** Renames a role unless the new name is already taken; returns the role's id (or the taken one). */
    private function rename(string $from, string $to, string $description): ?int
    {
        if ($existing = DB::table('roles')->where('name', $to)->value('id')) {
            return $existing;
        }
        $id = DB::table('roles')->where('name', $from)->value('id');
        if ($id) {
            DB::table('roles')->where('id', $id)->update(['name' => $to, 'description' => $description, 'updated_at' => now()]);
        }

        return $id;
    }

    /** Adds ticks to a role; never removes ones already given. */
    private function grant(?int $roleId, array $permissions): void
    {
        if ($roleId) {
            DB::table('role_permission')->insertOrIgnore(array_map(fn ($p) => ['role_id' => $roleId, 'permission' => $p], $permissions));
        }
    }
};
