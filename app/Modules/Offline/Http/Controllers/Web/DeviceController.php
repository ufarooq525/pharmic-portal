<?php

namespace App\Modules\Offline\Http\Controllers\Web;

use App\Modules\Offline\Actions\ManageDevice;
use App\Modules\Offline\Http\Requests\DeviceRequest;
use App\Modules\Offline\Repositories\DeviceRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DeviceController
{
    public function __construct(private readonly DeviceRepository $devices) {}

    public function session(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless(in_array(true, $this->devices->rights($user), true), 403);

        return response()->json(['user' => $user->id, 'name' => $user->name, 'owner' => $user->isOwner(), 'csrf' => csrf_token()]);
    }

    public function catalog(Request $request): JsonResponse
    {
        return response()->json($this->devices->catalog($request));
    }

    public function enrol(DeviceRequest $request, ManageDevice $manage): JsonResponse
    {
        return response()->json($manage->enrol($request->user(), $request->validated('name'), $this->devices->key($request)));
    }

    public function index(Request $request): View
    {
        abort_unless($request->user()->isOwner(), 403);

        return view('offline::devices', ['devices' => $this->devices->devices()]);
    }

    public function decide(DeviceRequest $request, int $device, ManageDevice $manage): RedirectResponse
    {
        $manage->decide($request->user(), $device, $request->validated('status'));

        return back()->with('status','Offline device access updated.');
    }
}
