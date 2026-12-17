<?php

namespace App\Modules\Offline\Repositories;

use App\Models\User;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Ledger\Enums\PaymentMethod;
use App\Modules\Ledger\Support\Account;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DeviceRepository
{
    public function rights(User $user): array
    {
        return [
            'invoice' => $user->can('invoices.view') && $user->can('invoices.issue'),
            'payment' => $user->can('ledger.view') && $user->can('ledger.record'),
        ];
    }

    public function key(Request $request): string
    {
        $key = $request->header('X-Offline-Key');
        abort_unless(is_string($key) && preg_match('/^[a-f0-9]{64}$/D', $key), 403);

        return hash('sha256', $key);
    }

    public function approved(Request $request, bool $lock = false): object
    {
        $device = DB::table('offline_devices')->where('key_hash', $this->key($request))
            ->where('user_id', $request->user()->id)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        abort_unless($device && $device->status === 'approved' && in_array(true, $this->rights($request->user()), true), 403,
            $device?->status === 'pending' ? 'Waiting for owner approval.' : 'Offline access is unavailable. Ask the owner to check this device.');

        return $device;
    }

    public function devices()
    {
        return DB::table('offline_devices as d')->join('users as u', 'u.id', '=', 'd.user_id')
            ->select('d.id', 'd.name', 'd.created_at', 'd.status', 'd.decided_at', 'u.name as staff')
            ->orderByRaw("CASE WHEN d.status='pending' THEN 0 ELSE 1 END")->orderByDesc('d.id')->paginate(25);
    }

    public function catalog(Request $request): array
    {
        $device = $this->approved($request);
        $user = $request->user();
        $rights = $this->rights($user);
        $now = now();

        return $rights + [
            'device' => $device->name, 'user' => $user->id, 'synced' => $now->getTimestampMs(), 'expires' => $now->copy()->addHours(24)->getTimestampMs(),
            'accounts' => Account::all($user->visibleDistributorIds())->map(fn (Account $a) => ['id' => $a->key(), 'name' => $a->name(), 'area' => $a->customer?->area ?? $a->distributor->city]),
            'products' => $rights['invoice'] ? Product::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']) : [],
            'reps' => $rights['invoice'] ? MedicalRep::where('is_active', true)->orderBy('name')->get(['id', 'name']) : [],
            'collectors' => $rights['payment'] ? User::where('is_active', true)->orderBy('name')->get(['id', 'name']) : [],
            'methods' => $rights['payment'] ? collect(PaymentMethod::cases())->map(fn ($m) => ['id' => $m->value, 'name' => $m->label()]) : [],
        ];
    }
}
