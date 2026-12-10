<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Access\Models\Role;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'login_type' => 'staff',
            'role_id' => fn () => Role::where('name', 'Viewer')->value('id'),
            'is_active' => true,
        ];
    }

    /** A role the install starts with (owner/super_admin, accounts/accountant, salesman), a legacy one (data_entry, viewer), or medical_rep (a login type). */
    public function role(string $role): static
    {
        if ($role === 'medical_rep') {
            return $this->state(fn () => ['login_type' => 'medical_rep', 'role_id' => null]);
        }

        $name = ['owner' => 'Super admin', 'super_admin' => 'Super admin', 'accounts' => 'Accountant', 'accountant' => 'Accountant', 'salesman' => 'Salesman'][$role] ?? null;

        return $this->state(fn () => ['login_type' => 'staff', 'role_id' => $name ? Role::where('name', $name)->value('id') : self::legacyRole($role)->id]);
    }

    /** The narrower roles older installs had, kept for tests that need "a role without X". */
    public static function legacyRole(string $role): Role
    {
        [$name, $permissions] = [
            'data_entry' => ['Data entry', ['dashboard.view', 'imports.view', 'imports.upload', 'customers.view', 'customers.assign', 'distributors.view', 'reps.view', 'products.view', 'stock.view']],
            'viewer' => ['Viewer', ['dashboard.view', 'imports.view', 'customers.view', 'distributors.view', 'reps.view', 'products.view', 'stock.view', 'ledger.view']],
        ][$role] ?? throw new \InvalidArgumentException("Unknown role {$role}");

        $model = Role::firstOrCreate(['name' => $name]);
        if ($model->wasRecentlyCreated) {
            $model->permissionRows()->createMany(array_map(fn ($p) => ['permission' => $p], $permissions));
        }

        return $model;
    }

    /** Staff with a given role model and, optionally, extra permissions (added after create). */
    public function withRole(Role $role): static
    {
        return $this->state(fn () => ['login_type' => 'staff', 'role_id' => $role->id]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
