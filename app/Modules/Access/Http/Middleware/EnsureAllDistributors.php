<?php

namespace App\Modules\Access\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * For pages that cover every distributor at once and cannot be cut down to some (payroll, where a rep's
 * incentive comes from all distributors; the activity log). A user limited to some distributors is refused.
 * Usage: ->middleware('all-distributors').
 */
class EnsureAllDistributors
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->user()?->visibleDistributorIds() !== null, 403, 'This page covers every distributor, and your access is limited to some of them. Ask the owner if you need it.');

        return $next($request);
    }
}
