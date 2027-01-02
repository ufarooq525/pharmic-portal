<?php

namespace App\Modules\Access\Support;

use App\Models\User;
use App\Modules\Access\Enums\Permission as P;
use App\Modules\Ledger\Repositories\AccountDirectory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

class Navigation
{
    /** Page key => [label, icon, required permissions, optional route and parameters]. */
    private const GROUPS = [
        'Overview' => [
            'dashboard' => ['Home', 'home', P::DashboardView],
            'workspace.board' => ['Work board', 'checklist', P::DashboardView],
        ],
        'Sales' => [
            'sales.index' => ['Sales overview', 'trend', P::DashboardView],
            'sales.analysis' => ['Sales analysis', 'chart', P::DashboardView],
            'invoices.index' => ['Invoices', 'receipt', P::InvoicesView],
            'returns' => ['New return', 'restore', [P::InvoicesView, P::InvoicesIssue], 'invoices.index', ['kind' => 'return']],
            'imports.index' => ['Distributor files', 'upload', P::ImportsView],
        ],
        'Accounts & ledgers' => [
            'ledger.index' => ['Accounts ledger', 'book', P::LedgerView],
            'ledger.direct' => ['Medical rep ledger', 'rep', P::LedgerView, 'ledger.direct', ['choose_rep' => 1]],
            'suppliers.index' => ['Supplier ledger', 'truck', P::LedgerView],
            'ledger.cash' => ['Salesman cash', 'cash', P::LedgerView],
            'openings.index' => ['Opening balances', 'database', P::MonthsOpenings],
        ],
        'Inventory' => [
            'inventory.index' => ['Stock on hand', 'box', P::StockView],
            'inventory.combined' => ['Combined inventory', 'warehouse', [P::StockView, P::ImportsView]],
            'receive' => ['Receive stock', 'download', [P::StockView, P::StockReceive], 'inventory.index'],
            'inventory.receipts.index' => ['Stock received', 'file', P::StockView],
            'adjust' => ['Edit stock', 'pencil', [P::StockView, P::StockReceive], 'inventory.index', ['edit' => 1]],
            'batches' => ['Batches & expiry', 'clock', P::StockView, 'inventory.index', ['batches' => 1]],
            'products.index' => ['Products & prices', 'pill', P::ProductsView],
            'sales.stock' => ['Distributor stock', 'warehouse', [P::DashboardView, P::ImportsView]],
        ],
        'People' => [
            'customers.index' => ['Customers', 'people', P::CustomersView],
            'distributors.index' => ['Distributors', 'truck', P::DistributorsView],
            'reps.index' => ['Medical reps', 'rep', P::RepsView],
            'salesmen' => ['Salesmen', 'user-check', P::UsersManage, 'users.index', ['q' => 'Salesman']],
        ],
        'Finance' => [
            'payroll.index' => ['Rep payroll', 'wallet', P::PayrollView],
            'payroll.packs' => ['Per-pack incentives', 'award', [P::PayrollView, P::InvoicesView, P::ImportsView]],
            'payroll.salesmen' => ['Salesman payments', 'cash', [P::PayrollView, P::InvoicesView, P::ImportsView]],
            'workspace.close' => ['Closing checklist', 'lock', P::DashboardView],
        ],
        'Reports' => [
            'reports.show' => ['Sales reports', 'chart', P::DashboardView],
            'profit' => ['Profit', 'profit', P::DashboardView, 'reports.show', ['type' => 'profit']],
            'reports.performance' => ['Rep performance', 'award', P::DashboardView],
            'files' => ['Distributor reports', 'file-search', [P::DashboardView, P::ImportsView], 'reports.show', ['type' => 'customers']],
        ],
        'Administration' => [
            'users.index' => ['Users & roles', 'user-check', P::UsersManage],
            'company.edit' => ['Company settings', 'company', P::UsersManage],
            'activity.index' => ['Activity log', 'clock', P::ActivityView],
        ],
    ];

    // Keep the original sign-in priority independent of the sidebar's visual order.
    private const LANDING = [
        'dashboard', 'invoices.index', 'ledger.index', 'inventory.index', 'products.index',
        'customers.index', 'distributors.index', 'imports.index', 'payroll.index', 'reps.index',
        'openings.index', 'company.edit', 'activity.index',
    ];

    private const ALL_DISTRIBUTORS = ['payroll.index', 'payroll.packs', 'payroll.salesmen', 'activity.index', 'suppliers.index'];

    public const TABS = [
        'inventory' => [
            ['stock', 'inventory.index', 'Stock on hand', P::StockView],
            ['combined', 'inventory.combined', 'Combined inventory', [P::StockView, P::ImportsView]],
            ['receipts', 'inventory.receipts.index', 'Stock received', P::StockView],
            ['products', 'products.index', 'Products & prices', P::ProductsView],
        ],
        'distributors' => [
            ['profiles', 'distributors.index', 'Profiles & file formats', P::DistributorsView],
            ['aliases', 'aliases.index', 'Name matching', P::DistributorsView],
        ],
    ];

    /** Only include destinations the user may open, including composite route middleware. */
    public static function for(User $user): array
    {
        if ($user->isMedicalRep()) {
            return ['' => ['my.index' => ['My territory', 'pin']]];
        }

        $groups = [];
        foreach (self::GROUPS as $group => $items) {
            foreach ($items as $key => $item) {
                if (in_array($key, self::ALL_DISTRIBUTORS, true) && $user->visibleDistributorIds() !== null) {
                    continue;
                }
                if (! self::allowed($user, $item[2])) {
                    continue;
                }
                if ($key === 'sales.analysis' && ! Route::has($key)) {
                    continue;
                }
                $groups[$group][$key] = $item;
            }
        }

        return $groups;
    }

    public static function sidebar(User $user, Request $request, string $month, ?int $pending): array
    {
        $groups = self::for($user);
        if (isset($groups['Accounts & ledgers']['ledger.direct'])
            && app(AccountDirectory::class)->visibleDirectId($user->visibleDistributorIds()) === null) {
            unset($groups['Accounts & ledgers']['ledger.direct']);
        }
        if (($user->can('invoices.view') && $user->can('invoices.issue')) || ($user->can('ledger.view') && $user->can('ledger.record'))) {
            $groups['Overview']['offline.work'] = ['Offline work', 'offline'];
        }
        if ($user->isOwner()) {
            $groups['Administration']['offline.devices'] = ['Offline devices', 'shield'];
        }

        $active = self::current($request);
        $menu = [];
        foreach ($groups as $group => $items) {
            foreach ($items as $key => $item) {
                $params = $item[4] ?? [];
                if ($key !== 'payroll.index') {
                    $params['period'] = $month;
                }
                $url = $key === 'offline.work' ? asset('offline/index.html') : route($item[3] ?? $key, $params);
                $menu[$group][] = [
                    'route' => $key,
                    'icon' => $item[1],
                    'label' => $item[0],
                    'url' => $url.match ($key) {
                        'returns' => '#new-invoice',
                        'receive' => '#receive',
                        default => '',
                    },
                    'active' => $active === $key,
                    'badge' => $key === 'imports.index' ? $pending : null,
                ];
            }
        }

        return $menu;
    }

    /** Keep the page heading and the selected sidebar section in sync. */
    public static function heading(Request $request): array
    {
        $key = self::current($request);
        foreach (self::GROUPS as $group => $items) {
            if (isset($items[$key])) {
                return [$group, $items[$key][1]];
            }
        }

        return match ($key) {
            'my.index' => ['My territory', 'pin'],
            'account.show' => ['Your account', 'key'],
            'offline.devices' => ['Administration', 'shield'],
            default => ['Overview', 'home'],
        };
    }

    private static function current(Request $request): ?string
    {
        return match (true) {
            $request->routeIs('workspace.sales') => 'sales.index',
            $request->routeIs('invoices.*') => $request->query('kind') === 'return' ? 'returns' : 'invoices.index',
            $request->routeIs('ledger.rep-customer') => 'ledger.direct',
            $request->routeIs('suppliers.*') => 'suppliers.index',
            $request->routeIs('inventory.receipts.*') => 'inventory.receipts.index',
            $request->routeIs('inventory.combined') => 'inventory.combined',
            $request->routeIs('inventory.index') && $request->boolean('batches') => 'batches',
            $request->routeIs('inventory.index') && $request->boolean('edit') && $request->user()->can('stock.receive') => 'adjust',
            $request->routeIs('inventory.*') => 'inventory.index',
            $request->routeIs('customers.*') => 'customers.index',
            $request->routeIs('distributors.*', 'aliases.*') => 'distributors.index',
            $request->routeIs('imports.*') => 'imports.index',
            $request->routeIs('payroll.salesmen*') => 'payroll.salesmen',
            $request->routeIs('payroll.distributor') => 'payroll.packs',
            $request->routeIs('users.index') && $request->query('q') === 'Salesman' => 'salesmen',
            $request->routeIs('reports.show') => match ($request->route('type')) {
                'profit' => 'profit',
                'customers' => 'files',
                default => 'reports.show',
            },
            default => $request->route()?->getName(),
        };
    }

    /** The tabs of a page ("inventory", "distributors") this person can open. */
    public static function tabs(string $page, User $user): array
    {
        return array_values(array_filter(self::TABS[$page] ?? [], fn ($t) => self::allowed($user, $t[3])));
    }

    private static function allowed(User $user, P|array $required): bool
    {
        foreach (is_array($required) ? $required : [$required] as $permission) {
            if (! $user->hasPermission($permission)) {
                return false;
            }
        }

        return true;
    }

    public static function home(User $user): ?string
    {
        if ($user->isMedicalRep()) {
            return 'my.index';
        }

        $pages = array_merge(...array_values(self::for($user)));
        foreach (self::LANDING as $route) {
            if (isset($pages[$route])) {
                return $route;
            }
        }

        return null;
    }
}
