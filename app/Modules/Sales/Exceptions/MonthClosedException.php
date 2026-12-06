<?php

namespace App\Modules\Sales\Exceptions;

use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Thrown when something would change a closed month. It is a DomainException, so the screens that
 * already show an action's message keep doing so; anywhere else it goes back with the message
 * (or a 423 Locked in JSON) instead of an error page.
 */
class MonthClosedException extends DomainException
{
    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['message' => $this->getMessage()], 423);
        }

        return back()->withErrors(['month' => $this->getMessage()])->withInput();
    }
}
