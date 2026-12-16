<?php

namespace App\Modules\Access\Support;

use App\Models\User;
use App\Modules\Access\Enums\Permission as P;

/**
 * The sidebar, filtered by what the person may open. Also decides a person's home page: the
 * dashboard if they may see it, otherwise the first page they can open.
 */
class Navigation
{
    /**
     * Each item: [route, label, active route patterns, permission, badge key].
     */
    private const GROUPS = [
        'Workspace' => [
            ['dashboard', 'Home', ['dashboard'], P::DashboardView, null],
            ['workspace.board', 'Work board', ['workspace.board'], P::DashboardView, null],
            ['sales.index', 'Sales overview', ['sales.*', 'workspace.sales'], P::DashboardView, null],
        ],
        'Daily work' => [
            ['invoices.index', 'Invoices', ['invoices.*'], P::InvoicesView, null],
            ['ledger.index', 'Ledger & payments', ['ledger.*'], P::LedgerView, null],
            ['tabs:inventory', 'Inventory', ['inventory.*', 'products.*'], null, null],
            ['customers.index', 'Customers', ['customers.*'], P::CustomersView, null],
        ],
        'Month end' => [
            ['imports.index', 'Distributor files', ['imports.*'], P::ImportsView, 'pending'],
            ['reports.show', 'Reports', ['reports.*'], P::DashboardView, null],
            ['payroll.index', 'Rep payroll', ['payroll.*'], P::PayrollView, null],
            ['workspace.close', 'Closing checklist', ['workspace.close'], P::DashboardView, null],
        ],
        'Setup' => [
            ['tabs:distributors', 'Distributors', ['distributors.*', 'aliases.*'], null, null],
            ['reps.index', 'Medical reps', ['reps.*'], P::RepsView, null],
            ['openings.index', 'Opening balances', ['openings.*'], P::MonthsOpenings, null],
            ['company.edit', 'Company settings', ['company.*'], P::UsersManage, null],
            ['users.index', 'Users & roles', ['users.*'], P::UsersManage, null],
            ['activity.index', 'Activity log', ['activity.*'], P::ActivityView, null],
        ],
    ];

    /** Pages that cover every distributor at once (see EnsureAllDistributors): hidden from users limited to some. */
    private const ALL_DISTRIBUTORS = ['payroll.index', 'activity.index'];

    /**
     * Pages with tabs, in order: [key, route, label, permission]. The sidebar item opens the first tab
     * the person can see, and shows only if they can see at least one.
     */
    public const TABS = [
        'inventory' => [
            ['stock', 'inventory.index', 'Stock on hand', P::StockView],
            ['receipts', 'inventory.receipts.index', 'Stock received', P::StockView],
            ['products', 'products.index', 'Products & prices', P::ProductsView],
        ],
        'distributors' => [
            ['profiles', 'distributors.index', 'Profiles & file formats', P::DistributorsView],
            ['aliases', 'aliases.index', 'Name matching', P::DistributorsView],
        ],
    ];

    /** @return array<string|int, list<array{0:string,1:string,2:list<string>,3:?string}>> group => [route, label, patterns, badge key] */
    public static function for(User $user): array
    {
        if ($user->isMedicalRep()) {
            return ['' => [['my.index', 'My territory', ['my.*'], null]]];
        }

        $groups = [];
        foreach (self::GROUPS as $group => $items) {
            foreach ($items as [$route, $label, $patterns, $permission, $badge]) {
                if (str_starts_with($route, 'tabs:')) {
                    $route = self::tabs(substr($route, 5), $user)[0][1] ?? null;
                } elseif (! $user->hasPermission($permission) || (in_array($route, self::ALL_DISTRIBUTORS, true) && $user->visibleDistributorIds() !== null)) {
                    $route = null;
                }
                if ($route) {
                    $groups[$group][] = [$route, $label, $patterns, $badge];
                }
            }
        }

        return $groups;
    }

    /** The tabs of a page ("inventory", "distributors") this person can open. */
    public static function tabs(string $page, User $user): array
    {
        return array_values(array_filter(self::TABS[$page] ?? [], fn ($t) => $user->hasPermission($t[3])));
    }

    /** Route name of the page to land on after signing in, or null if they can open nothing. */
    public static function home(User $user): ?string
    {
        foreach (self::for($user) as $items) {
            return $items[0][0] ?? null;
        }

        return null;
    }
}
