<?php

namespace App\Modules\Access\Http\Controllers\Web;

use App\Modules\Access\Repositories\ActivityLogRepository;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ActivityController
{
    public function __invoke(Request $request, ActivityLogRepository $activity): View
    {
        $action = $request->string('action')->toString();
        $date = fn (string $key) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query($key)) ? (string) $request->query($key) : null;
        [$from, $to] = [$date('from'), $date('to')];
        $person = $request->integer('user') ?: null;

        return view('access::activity', [
            'logs' => $activity->latest($action ?: null, $person, $from, $to),
            'actions' => $activity->actions(),
            'people' => $activity->people(),
            'action' => $action,
            'person' => $person,
            'from' => $from,
            'to' => $to,
        ]);
    }
}
