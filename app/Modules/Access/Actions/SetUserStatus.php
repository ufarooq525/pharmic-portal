<?php

namespace App\Modules\Access\Actions;

use App\Models\User;
use App\Modules\Access\Support\AccessGuard;
use App\Support\Actions\Action;

class SetUserStatus extends Action
{
    public function __construct(private readonly AccessGuard $guard) {}

    public function handle(User $user, User $actor, bool $active): User
    {
        return $this->transaction(function () use ($user, $actor, $active) {
            $person = User::lockForUpdate()->findOrFail($user->id);
            $this->guard->assertCanManagePerson($actor, $person, $person->role);
            $this->guard->assertScopeWithin($actor, $person->distributor_ids, ! $person->isMedicalRep());
            $this->guard->assertOwnerRemains($person, $active && $person->isOwner());

            if ($person->is_active !== $active) {
                $person->update(['is_active' => $active]);
                $this->log('Changed user', $person->name.($active ? ' reactivated' : ' deactivated'));
            }

            return $person;
        });
    }
}
