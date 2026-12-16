<?php

namespace App\Modules\Access\Http\Controllers\Web;

use App\Modules\Access\Http\Requests\PortalSearchRequest;
use App\Modules\Access\Repositories\PortalSearchRepository;
use Illuminate\Http\JsonResponse;

class PortalSearchController
{
    public function __invoke(PortalSearchRequest $request, PortalSearchRepository $search): JsonResponse
    {
        return response()->json($search->find($request->user(), $request->validated('q')))
            ->header('Cache-Control', 'private, no-store');
    }
}
