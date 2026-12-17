<?php

namespace App\Modules\Offline\Actions;

use App\Models\User;
use App\Support\Actions\Action;
use Illuminate\Support\Facades\DB;

class ManageDevice extends Action
{
    public function enrol(User $user, string $name, string $hash): object
    {
        return $this->transaction(function () use ($user, $name, $hash) {
            $id = DB::table('offline_devices')->where('key_hash', $hash)->where('user_id', $user->id)->value('id');
            if (! $id) {
                $id = DB::table('offline_devices')->insertGetId(['key_hash' => $hash, 'user_id' => $user->id, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
                $this->log('Requested offline access', "Device #{$id} · {$name}");
            }

            return DB::table('offline_devices')->where('id', $id)->first(['id', 'status']);
        });
    }

    public function decide(User $owner, int $id, string $status): void
    {
        abort_unless($owner->isOwner(), 403);
        $this->transaction(function () use ($owner, $id, $status) {
            $device = DB::table('offline_devices')->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            if ($device->status === $status) {
                return;
            }
            DB::table('offline_devices')->where('id', $id)->update(['status' => $status, 'decided_at' => now(), 'decided_by' => $owner->id, 'updated_at' => now()]);
            $this->log('Offline device '.$status, "Device #{$id} · {$device->name} · user #{$device->user_id}");
        });
    }
}
