@php
    use App\Modules\Access\Enums\LoginType;

    $distributorNames = $distributors->pluck('name', 'id');
    $dataOf = function ($u) use ($distributorNames) {
        if ($u->isMedicalRep()) {
            return $u->medicalRep ? 'Own customers in '.$u->medicalRep->territory->name : 'No rep linked';
        }
        $ids = $u->visibleDistributorIds();

        return $ids === null ? 'All distributors' : collect($ids)->map(fn ($id) => $distributorNames[$id] ?? '?')->join(', ');
    };
    $total = count(\App\Modules\Access\Enums\Permission::cases());
    $groups = \App\Modules\Access\Enums\Permission::grouped();
    // "Imports: View, Upload" per area the role can work in, for the roles list and the person form.
    $canDo = fn (array $values) => collect($groups)->map(fn ($ps, $g) => [$g, collect($ps)->filter(fn ($p) => in_array($p->value, $values, true))->map->label()->values()])
        ->filter(fn ($row) => $row[1]->isNotEmpty())->values();
    $mine = $actor->permissionValues();
    $canGive = fn (string $p) => $actor->isOwner() || in_array($p, $mine, true);
@endphp
<x-layouts.app title="Users & roles" description="Who can sign in, what each role can do, and which data each person sees.">
    <x-page-header title="Users & roles" sub="Add people and choose a role for each one. Changes to a role affect everyone who has it." />

    <nav class="tabs" aria-label="Users and roles">
        <a href="{{ route('users.index') }}" class="tab" @if ($tab === 'people') aria-current="page" @endif>People <span class="text-muted">{{ $peopleCount }}</span></a>
        <a href="{{ route('users.index', ['tab' => 'roles']) }}" class="tab" @if ($tab === 'roles') aria-current="page" @endif>Roles <span class="text-muted">{{ $roles->count() }}</span></a>
    </nav>

    @if ($tab === 'roles')
        <section class="card" aria-labelledby="roles-h">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 id="roles-h" class="card-title card-title-icon"><span class="card-icon" style="--tone: var(--sky-c4)"><x-icon name="shield" /></span>Roles</h2>
                </div>
                <a href="#role-form" data-drawer="#role-form" data-drawer-title="Add a role" class="btn btn-primary btn-sm">+ Add role</a>
            </div>
            @include('access::_list-search', ['tabValue' => 'roles', 'placeholder' => 'Role name or what it’s for'])
            <p class="text-[13px] text-muted">Changing a role changes it for everyone who has it, from their next page.</p>
            <div class="table-wrap">
                <table class="data" data-cards="1 2 4">
                    <thead><tr><th scope="col">Role</th><th scope="col" class="r">People</th><th scope="col">What it can do</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                    @if ($rolesPage->isEmpty() && ! str_contains('medical rep', mb_strtolower($search)))
                        <tr><td colspan="4" class="py-6 text-center text-muted">No role matches “{{ $search }}”. <a href="{{ route('users.index', ['tab' => 'roles']) }}" class="font-bold text-accent hover:underline">Clear the search</a></td></tr>
                    @endif
                    @foreach ($rolesPage as $r)
                        @php $count = count($rolePermissions[$r->id]); @endphp
                        <tr>
                            <td>
                                <span class="font-bold">{{ $r->name }}</span>
                                @if ($r->description)<span class="block text-[13px] text-muted">{{ $r->description }}</span>@endif
                            </td>
                            <td class="num r">{{ $r->users_count }}</td>
                            <td class="max-w-[520px]">
                                @if ($r->is_owner)
                                    <x-chip tone="ok">Everything</x-chip>
                                @elseif ($count === 0)
                                    <x-chip tone="mute">Nothing yet: edit to tick what it can do</x-chip>
                                @else
                                    <span class="flex flex-wrap gap-x-3 gap-y-1 text-[13px]">
                                        @foreach ($canDo($rolePermissions[$r->id]) as [$group, $labels])
                                            <span><b>{{ $group }}:</b> <span class="text-muted">{{ $labels->join(', ') }}</span></span>
                                        @endforeach
                                    </span>
                                @endif
                            </td>
                            <td class="text-right whitespace-nowrap">
                                @if ($r->is_owner)
                                    <span class="text-[13px] text-muted">Can’t be changed</span>
                                @else
                                    <a href="{{ route('users.index', ['tab' => 'roles', 'role' => $r->id]) }}#role-form" data-drawer="#role-form" data-drawer-title="Edit {{ $r->name }}" class="btn btn-sm" aria-label="Edit role {{ $r->name }}" data-row-target>Edit</a>
                                    @if ($r->users_count === 0)
                                        <form method="post" action="{{ route('users.roles.destroy', $r) }}" data-ajax data-confirm="Delete the role “{{ $r->name }}”? Nobody has it, so nobody loses access." class="inline">
                                            @csrf
                                            @method('delete')
                                            <button class="btn btn-sm" data-busy-label="Deleting…" aria-label="Delete role {{ $r->name }}">Delete</button>
                                        </form>
                                    @endif
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    @if ($rolesPage->onLastPage() && ($search === '' || str_contains('medical rep', mb_strtolower($search))))
                        <tr>
                            <td>
                                <span class="font-bold">Medical rep</span>
                                <span class="block text-[13px] text-muted">Built in. Pick “Medical rep” as the role when adding the person, then choose which rep they are.</span>
                            </td>
                            <td class="num r">{{ $medicalRepLogins }}</td>
                            <td class="max-w-[520px] text-[13px] text-muted">Sees only their own territory: their customers, sales, incentive and payslip.</td>
                            <td class="text-right whitespace-nowrap"><span class="text-[13px] text-muted">Can’t be changed</span></td>
                        </tr>
                    @endif
                    </tbody>
                </table>
            </div>
            {{ $rolesPage->links() }}
        </section>

        <section id="role-form" class="card scroll-mt-4" aria-labelledby="rf-h" data-drawer-source>
            <h2 id="rf-h" class="card-title">{{ $editRole ? 'Edit '.$editRole->name : 'Add a role' }}</h2>
            <form method="post" action="{{ $editRole ? route('users.roles.update', $editRole) : route('users.roles.store') }}" class="flex flex-col gap-4" data-permission-form>
                @csrf
                @if ($editRole) @method('put') @endif
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="flex flex-col gap-1.5"><label for="r-n" class="label">Name</label><input id="r-n" name="name" value="{{ old('name', $editRole?->name) }}" required maxlength="50" class="field" placeholder="e.g. Stock clerk"></div>
                    <div class="flex flex-col gap-1.5"><label for="r-d" class="label">What it’s for (optional)</label><input id="r-d" name="description" value="{{ old('description', $editRole?->description) }}" maxlength="150" class="field" placeholder="One line, shown in the roles list"></div>
                </div>
                @include('access::_permissions', ['mode' => 'role', 'ticked' => old('permissions', $editRole ? $rolePermissions[$editRole->id] : []), 'fromRole' => [], 'canGive' => $canGive])
                @if ($editRole && $editRole->users_count)
                    <p class="m-0 text-[13px] text-muted">{{ $editRole->users_count === 1 ? '1 person has' : $editRole->users_count.' people have' }} this role: {{ $editRolePeople->join(', ') }}.</p>
                @endif
                <div class="flex gap-2">
                    <button class="btn btn-primary" data-busy-label="Saving…">{{ $editRole ? 'Save role' : 'Add role' }}</button>
                    <button type="button" class="btn" data-drawer-close>Cancel</button>
                </div>
            </form>
        </section>
    @else
        <section class="card" aria-labelledby="users-h">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="users-h" class="card-title card-title-icon"><span class="card-icon" style="--tone: var(--sky-c1)"><x-icon name="people" /></span>People</h2>
                <a href="#user-form" data-drawer="#user-form" data-drawer-title="Add a person" class="btn btn-primary btn-sm">+ Add person</a>
            </div>
            @include('access::_list-search', ['tabValue' => null, 'placeholder' => 'Name, email or role'])
            <div class="table-wrap">
                <table class="data" data-cards="1 3 5 6">
                    <thead><tr><th scope="col">Name</th><th scope="col">Login</th><th scope="col">Role</th><th scope="col">Sees</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                    @if ($users->isEmpty() && $search !== '')
                        <tr><td colspan="6" class="py-6 text-center text-muted">Nobody matches “{{ $search }}”. <a href="{{ route('users.index') }}" class="font-bold text-accent hover:underline">Clear the search</a></td></tr>
                    @endif
                    @foreach ($users as $u)
                        <tr>
                            <td class="font-bold">{{ $u->name }}</td>
                            <td class="num text-[13px]">{{ $u->email }}</td>
                            <td>
                                <x-chip :tone="$u->isOwner() ? 'ok' : ($u->isMedicalRep() ? 'warn' : 'info')">{{ $u->roleLabel() }}</x-chip>
                            </td>
                            <td class="text-[13px]">{{ $dataOf($u) }}</td>
                            <td><x-chip :tone="$u->is_active ? 'ok' : 'mute'">{{ $u->is_active ? 'Active' : 'Deactivated' }}</x-chip></td>
                            <td class="text-right">
                                @if ($canManage($u))
                                    <div class="inline-flex items-center gap-2">
                                        <a href="{{ route('users.index', ['edit' => $u->id]) }}#user-form" data-drawer="#user-form" data-drawer-title="Edit {{ $u->name }}" class="btn btn-sm row-icon" title="Edit {{ $u->name }}" aria-label="Edit {{ $u->name }}" data-row-target><x-icon name="pencil" :size="17" /></a>
                                        @unless ($u->is($actor))
                                            <x-status-action :url="route('users.status', $u)" :name="$u->name" :active="$u->is_active"
                                                effect="This prevents sign-in and keeps the user’s records and role. You can restore access here."
                                                restore-effect="This user can sign in again with the same role and access." />
                                        @endunless
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            {{ $users->links() }}
        </section>

        @php
            $type = old('login_type', $editUser?->login_type?->value ?? 'staff');
            $chosen = $type === LoginType::MedicalRep->value ? 'medical_rep' : (string) old('role_id', $editUser?->role_id ?? $roles->firstWhere('name', 'Salesman')?->id ?? $roles->firstWhere('is_owner', false)?->id);
            $ownerRoleIds = $roles->where('is_owner', true)->pluck('id')->map(fn ($id) => (string) $id)->all();
        @endphp
        <section id="user-form" class="card scroll-mt-4" aria-labelledby="uf-h" data-drawer-source>
            <h2 id="uf-h" class="card-title">{{ $editUser ? 'Edit '.$editUser->name : 'Add a person' }}</h2>
            <form method="post" action="{{ $editUser ? route('users.update', $editUser) : route('users.store') }}" class="flex flex-col gap-5" data-person-form data-owner-roles='@json($ownerRoleIds)'>
                @csrf
                @if ($editUser) @method('put') @endif

                <div class="grid gap-4 sm:grid-cols-2">
                    @unless ($editUser)
                        <div class="flex flex-col gap-1.5"><label for="u-n" class="label">Name</label><input id="u-n" name="name" value="{{ old('name') }}" required maxlength="100" class="field" autocomplete="off"></div>
                        <div class="flex flex-col gap-1.5"><label for="u-e" class="label">Email (their login)</label><input id="u-e" name="email" type="email" value="{{ old('email') }}" required class="field" autocomplete="off"></div>
                        <div class="flex flex-col gap-1.5 sm:col-span-2"><label for="u-p" class="label">Temporary password (at least 10 characters)</label><x-password id="u-p" name="password" minlength="10" required autocomplete="new-password" /></div>
                    @else
                        <div class="flex flex-col gap-1.5">
                            <label for="u-pw" class="label">New password (leave empty to keep)</label>
                            <x-password id="u-pw" name="password" minlength="10" autocomplete="new-password" />
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label for="u-a" class="label">Status</label>
                            <select id="u-a" name="is_active" class="field">
                                <option value="1" @selected($editUser->is_active)>Active: can sign in</option>
                                <option value="0" @selected(! $editUser->is_active)>Deactivated: cannot sign in</option>
                            </select>
                        </div>
                    @endunless
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="u-r" class="label">Role</label>
                    <select id="u-r" name="role_id" class="field" data-role-select data-native>
                        <optgroup label="Roles">
                            @foreach ($roles as $r)
                                @if (! $r->is_owner || $actor->isOwner())
                                    <option value="{{ $r->id }}" @selected($chosen === (string) $r->id)>{{ $r->name }}{{ $r->description ? ' – '.$r->description : '' }}</option>
                                @endif
                            @endforeach
                        </optgroup>
                        <optgroup label="Medical reps">
                            <option value="medical_rep" @selected($chosen === 'medical_rep')>Medical rep – sees only their own customers, sales and payslip</option>
                        </optgroup>
                    </select>
                    <a href="{{ route('users.index', ['tab' => 'roles']) }}" class="self-start text-[13px]">Make a new role, or change what a role can do</a>
                </div>

                {{-- What the chosen role can do (read-only; change it on the Roles tab). --}}
                <div class="rounded-2xl bg-sunk px-4 py-3">
                    <span class="label">They will be able to</span>
                    @foreach ($roles as $r)
                        <div class="mt-1.5 flex flex-col gap-1 text-[13px]" data-role-summary="{{ $r->id }}" @if ($chosen !== (string) $r->id) hidden @endif>
                            @if ($r->is_owner)
                                <span>Do everything, including managing people and roles, for every distributor.</span>
                            @elseif ($rolePermissions[$r->id] === [])
                                <span class="text-muted">Nothing yet. Tick what this role can do on the Roles tab.</span>
                            @else
                                @foreach ($canDo($rolePermissions[$r->id]) as [$group, $labels])
                                    <span><b>{{ $group }}:</b> {{ $labels->join(', ') }}</span>
                                @endforeach
                            @endif
                        </div>
                    @endforeach
                    <div class="mt-1.5 text-[13px]" data-role-summary="medical_rep" @if ($chosen !== 'medical_rep') hidden @endif>
                        Open “My territory” only: their own customers, sales, incentive and payslip.
                    </div>
                </div>

                <div class="flex flex-col gap-1.5" data-for-type="medical_rep" @if ($chosen !== 'medical_rep') hidden @endif>
                    <label for="u-rep" class="label">Which medical rep is this?</label>
                    <select id="u-rep" name="medical_rep_id" class="field">
                        <option value="">Choose a rep…</option>
                        @foreach ($reps as $rep)
                            <option value="{{ $rep->id }}" @selected((int) old('medical_rep_id', $editUser?->medical_rep_id) === $rep->id)>{{ $rep->name }} · {{ $rep->territory->name }}</option>
                        @endforeach
                    </select>
                </div>

                @php $picked = array_map('intval', old('distributor_ids', $editUser?->distributor_ids ?? [])); @endphp
                <details class="rounded-2xl border border-line px-4 py-3" data-hide-for-owner @if ($chosen === 'medical_rep' || in_array($chosen, $ownerRoleIds, true)) hidden @endif @if ($picked) open @endif>
                    <summary class="cursor-pointer font-semibold">Limit to some distributors <span class="font-normal text-muted">(optional · {{ $picked ? count($picked).' ticked' : 'sees all' }})</span></summary>
                    <p class="m-0 mt-2 text-[13px] text-muted">Leave all unticked to see every distributor. Ticked: they see only those distributors’ files, customers, invoices and ledger.</p>
                    <div class="mt-2 flex flex-wrap gap-x-5 gap-y-2">
                        @foreach ($distributors as $d)
                            <label class="flex min-h-9 items-center gap-2"><input type="checkbox" name="distributor_ids[]" value="{{ $d->id }}" @checked(in_array($d->id, $picked, true)) class="size-4"> {{ $d->name }}</label>
                        @endforeach
                    </div>
                </details>

                @error('access')<p class="m-0 rounded-[12px] bg-bad-soft px-3.5 py-2.5 text-bad" role="alert">{{ $message }}</p>@enderror
                <div class="flex gap-2">
                    <button class="btn btn-primary" data-busy-label="Saving…">{{ $editUser ? 'Save' : 'Add person' }}</button>
                    <button type="button" class="btn" data-drawer-close>Cancel</button>
                </div>
            </form>
        </section>
    @endif
</x-layouts.app>
