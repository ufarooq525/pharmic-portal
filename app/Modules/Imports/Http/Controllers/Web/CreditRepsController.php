<?php

namespace App\Modules\Imports\Http\Controllers\Web;

use App\Modules\Imports\Actions\CreditFileSalesToCurrentReps;
use App\Modules\Imports\Http\Requests\CreditRepsRequest;
use DomainException;
use Illuminate\Http\RedirectResponse;

class CreditRepsController
{
    /** Credits a month's no-rep file lines to the reps their customers have now. */
    public function __invoke(CreditRepsRequest $request, CreditFileSalesToCurrentReps $credit): RedirectResponse
    {
        $period = $request->period();
        try {
            $done = $credit->handle($period, $request->user()->visibleDistributorIds());
        } catch (DomainException $e) {
            return back()->withErrors(['credit' => $e->getMessage()]);
        }

        $line = fn (int $n) => fmt_num($n).' '.str('line')->plural($n);
        $message = $done['credited']
            ? $line($done['credited']).' of '.$period->format('F Y').' file sales credited to current reps.'
            : 'No file sales could be credited: their customers have no rep yet.';
        if ($done['credited'] && $done['still']) {
            $message .= ' '.$line($done['still']).($done['still'] === 1 ? ' still has' : ' still have').' no rep. Assign a rep to the customer, then credit again.';
        }

        return back()->with('status', $message);
    }
}
