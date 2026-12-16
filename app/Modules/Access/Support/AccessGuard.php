<?php

namespace App\Modules\Access\Support;

use App\Models\User;
use App\Modules\Access\Enums\Permission;
use App\Modules\Access\Models\Role;
use DomainException;

/**
 * The rules that keep access safe when roles and people are changed:
 *  - nobody can give a permission they do not have themselves (the owner has them all);
 *  - the Owner role cannot be changed, and only an owner can make or change an owner;
 *  - a person who is not an owner manages only people with no more access than themselves (no more
 *    permissions, no wider distributor scope), cannot change their own access, and cannot widen anyone's
 *    scope past their own; otherwise resetting a stronger person's password would hand over that access;
 *  - there is always at least one active owner.
 * Each rule throws a DomainException with a message for the person making the change.
 */
class AccessGuard
{
    /** @param list<string> $permissions values being added */
    public function assertCanGrant(User $actor, array $permissions): void
    {
        if ($actor->isOwner()) {
            return;
        }

        $missing = array_diff($permissions, $actor->permissionValues());
        if ($missing !== []) {
            $labels = array_map(fn ($v) => '“'.Permission::from($v)->label().'”', array_values($missing));
            throw new DomainException('You can only give permissions you have yourself. You don’t have '.implode(', ', $labels).'.');
        }
    }

    public function assertRoleEditable(Role $role): void
    {
        if ($role->is_owner) {
            throw new DomainException('The Super admin role always has every permission and cannot be changed or deleted.');
        }
    }

    public function canManagePerson(User $actor, User $person): bool
    {
        try {
            $this->assertCanManagePerson($actor, $person, $person->role);
            $this->assertScopeWithin($actor, $person->distributor_ids, ! $person->isMedicalRep());

            return true;
        } catch (DomainException) {
            return false;
        }
    }

    public function assertCanManagePerson(User $actor, ?User $person, ?Role $newRole): void
    {
        if ($actor->isOwner()) {
            return;
        }
        if ($person?->isOwner()) {
            throw new DomainException('Only a Super admin can change a Super admin’s account.');
        }
        if ($newRole?->is_owner) {
            throw new DomainException('Only a Super admin can make someone a Super admin.');
        }
        if ($person && $person->is($actor)) {
            throw new DomainException('You can’t change your own access. Ask a Super admin. Your password is changed under My account.');
        }
        if ($person && ! $person->isMedicalRep()) {
            $stronger = array_diff($person->permissionValues(), $actor->permissionValues());
            if ($stronger !== [] || ! self::scopeWithin($person->visibleDistributorIds(), $actor->visibleDistributorIds())) {
                throw new DomainException("{$person->name} has access you don’t have, so only a Super admin can change their account.");
            }
        }
    }

    /**
     * The distributors a person may be given: within the actor's own. A person limited to some
     * distributors cannot give anyone "all distributors". @param list<int>|null $ids null = all
     */
    public function assertScopeWithin(User $actor, ?array $ids, bool $isStaff): void
    {
        if ($actor->isOwner() || ! $isStaff) {
            return;
        }

        if (! self::scopeWithin($ids, $actor->visibleDistributorIds())) {
            throw new DomainException('You can only give access to the distributors you can see yourself. Tick some of them.');
        }
    }

    /** Is scope $inner (null = all) inside scope $outer (null = all)? */
    private static function scopeWithin(?array $inner, ?array $outer): bool
    {
        if ($outer === null) {
            return true;
        }

        return $inner !== null && array_diff($inner, $outer) === [];
    }

    /** Refuses a change that would leave no active owner. */
    public function assertOwnerRemains(User $person, bool $staysActiveOwner): void
    {
        if ($staysActiveOwner || ! $person->isOwner() || ! $person->is_active) {
            return;
        }

        $others = User::query()
            ->whereKeyNot($person->getKey())
            ->where('is_active', true)
            ->where('login_type', 'staff')
            ->whereHas('role', fn ($q) => $q->where('is_owner', true))
            ->exists();

        if (! $others) {
            throw new DomainException('There must always be at least one active Super admin. Make someone else a Super admin first.');
        }
    }
}
