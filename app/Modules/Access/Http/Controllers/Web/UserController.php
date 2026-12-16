<?php

namespace App\Modules\Access\Http\Controllers\Web;

use App\Models\User;
use App\Modules\Access\Actions\SaveUser;
use App\Modules\Access\Actions\SetUserStatus;
use App\Modules\Access\Enums\LoginType;
use App\Modules\Access\Enums\Permission;
use App\Modules\Access\Http\Requests\SaveUserRequest;
use App\Modules\Access\Http\Requests\UserStatusRequest;
use App\Modules\Access\Repositories\RoleRepository;
use App\Modules\Access\Repositories\UserRepository;
use App\Modules\Distribution\Repositories\DistributorRepository;
use App\Modules\Distribution\Repositories\MedicalRepRepository;
use App\Modules\Access\Support\AccessGuard;
use App\Support\Paginate;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** "Users & roles": the People tab (logins) and the Roles tab (see RoleController for saving roles). */
class UserController
{
    public function index(Request $request, UserRepository $users, RoleRepository $roles, DistributorRepository $distributors, MedicalRepRepository $reps, AccessGuard $guard): View
    {
        $roleList = $roles->forAdmin();
        $editingRole = $request->integer('role') ?: null;
        $tab = $request->query('tab') === 'roles' ? 'roles' : 'people';
        $search = mb_substr(trim((string) $request->query('q')), 0, 100);
        $people = $users->forAdmin(25, $tab === 'people' ? $search : '');
        $matchingRoles = $tab === 'roles' && $search !== ''
            ? $roleList->filter(fn ($r) => str_contains(mb_strtolower($r->name.' '.$r->description), mb_strtolower($search)))
            : $roleList;

        return view('access::users', [
            'tab' => $tab,
            'search' => $search,
            'users' => $people,
            'peopleCount' => $tab === 'people' && $search === '' ? $people->total() : $users->query()->count(),
            'editUser' => $users->forEdit($request->integer('edit') ?: null),
            'roles' => $roleList,
            'rolesPage' => Paginate::collection($matchingRoles, 25, 'roles_page'),
            'medicalRepLogins' => $tab === 'roles' ? $users->query()->where('login_type', LoginType::MedicalRep)->count() : 0,
            'editRole' => $roleList->firstWhere('id', $editingRole),
            'editRolePeople' => $editingRole ? $users->namesWithRole($editingRole) : collect(),
            'rolePermissions' => $roleList->mapWithKeys(fn ($r) => [$r->id => $r->permissionValues()]),
            'permissionGroups' => Permission::grouped(),
            'distributors' => $distributors->visible(null, ['id', 'name'], withDirect: true),
            'reps' => $reps->withTerritory(activeOnly: true),
            'actor' => $request->user(),
            'canManage' => fn (User $person) => $guard->canManagePerson($request->user(), $person),
        ]);
    }

    public function store(SaveUserRequest $request, SaveUser $save): RedirectResponse
    {
        $user = $this->save(fn () => $save->handle($request->safe()->only(['name', 'email', 'password']) + $request->access(), $request->user()));

        return redirect()->route('users.index')->with('status', "{$user->name} can now sign in.");
    }

    public function update(SaveUserRequest $request, User $user, SaveUser $save): RedirectResponse
    {
        $attributes = $request->access() + ['is_active' => $request->boolean('is_active')] + array_filter(['password' => $request->validated('password')]);
        $this->save(fn () => $save->handle($attributes, $request->user(), $user));

        return redirect()->route('users.index')->with('status', "{$user->name} updated.");
    }

    public function status(UserStatusRequest $request, User $user, SetUserStatus $change): RedirectResponse
    {
        $active = $request->boolean('active');
        $this->save(fn () => $change->handle($user, $request->user(), $active));

        return back()->with('status', $user->name.($active ? ' can sign in again.' : ' deactivated. All records kept.'));
    }

    /** A broken rule (last owner, giving more than you have) is shown at the top of the form. */
    private function save(callable $work): User
    {
        try {
            return $work();
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['access' => $e->getMessage()]);
        }
    }
}
