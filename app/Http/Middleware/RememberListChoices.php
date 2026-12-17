<?php

namespace App\Http\Middleware;

use App\Modules\Distribution\Models\Distributor;
use App\Support\PerPage;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

class RememberListChoices
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || ! $request->isMethod('GET') || ! $request->routeIs(
            'customers.index', 'customers.direct.index', 'customers.distributor.index', 'sales.index', 'workspace.sales', 'inventory.*', 'users.index', 'activity.index',
            'ledger.index', 'reports.show', 'products.index', 'invoices.index', 'payroll.index', 'reps.index',
            'distributors.index', 'aliases.index', 'my.index', 'imports.review'
        )) {
            return $next($request);
        }

        $page = $request->routeIs('workspace.sales') ? 'sales' : $request->path();
        if ($request->routeIs('users.index') && $request->query('tab') === 'roles') {
            $page .= '/roles';
        }
        $directCustomers = $request->routeIs('customers.index') && ($request->query('register') === 'direct'
            || $request->query('add') === 'direct' || $request->filled('edit_direct'));
        if ($request->routeIs('customers.distributor.index')) {
            $page = 'customers';
        }
        if ($directCustomers) {
            $page .= '/direct';
            $request->query->remove('distributor');
        }
        $key = 'list_'.substr(sha1($user->id.'|'.$page), 0, 16);
        $saved = json_decode((string) $request->cookie($key), true) ?: [];
        $choices = $saved;
        if ($request->routeIs('sales.index', 'workspace.sales') && $request->query('view') === 'direct') {
            $request->query->remove('distributor');
        }
        foreach ($request->query() as $name => $value) {
            if (preg_match('/^(?:[a-z]{1,20}_)?per_page$/', $name) && is_scalar($value) && count($choices) < 12
                && in_array((int) $value, PerPage::OPTIONS, true)) {
                $choices[$name] = (int) $value;
            }
        }
        if ($request->routeIs('customers.index', 'customers.distributor.index', 'sales.index', 'workspace.sales')) {
            if ($request->query->has('distributor')) {
                $choices['distributor'] = $request->integer('distributor');
            }
            $id = $choices['distributor'] ?? null;
            $filesOnly = $request->routeIs('customers.distributor.index')
                || ($request->routeIs('customers.index') && $request->query('register') === 'distributor');
            if (! $id || ! $user->canSeeDistributor($id)
                || ! Distributor::whereKey($id)->when($filesOnly, fn ($q) => $q->sendsFiles())->exists()) {
                unset($choices['distributor']);
            }
        }
        foreach ($choices as $name => $value) {
            if (! $request->query->has($name) && ! ($name === 'distributor' && ($request->filled('focus') || $request->query('view') === 'direct'))) {
                $request->query->set($name, $value);
            }
        }
        $response = $next($request);
        if ($response->isSuccessful() && $choices !== $saved) {
            Cookie::queue($key, json_encode($choices), 60 * 24 * 365);
        }

        return $response;
    }
}
