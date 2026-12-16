<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Role;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Distribution\Repositories\MedicalRepRepository;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReversibleActionsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::whereHas('role', fn ($q) => $q->where('is_owner', true))->firstOrFail();
        $this->actingAs($this->owner);
    }

    public function test_rep_can_be_deactivated_and_restored_without_overwriting_profile_or_links(): void
    {
        $rep = MedicalRep::where('is_active', true)->firstOrFail();
        $this->post('/customers/direct', ['name' => 'Centre Pharmacy', 'rep' => $rep->id])->assertSessionHasNoErrors();
        $customer = Customer::whereName('Centre Pharmacy')->firstOrFail();
        $url = "/medical-reps/{$rep->id}/status";
        $this->get('/medical-reps')->assertOk()->assertSee('Edit '.$rep->name)->assertSee('Delete '.$rep->name);
        $this->patch($url, [])->assertSessionHasErrors('active');
        $this->patch($url, ['active' => 0, 'base_salary' => 999999, 'name' => 'Ignored'])->assertSessionHasNoErrors();
        $this->assertFalse($rep->fresh()->is_active);
        $this->assertSame($rep->only('name', 'base_salary', 'territory_id'), $rep->fresh()->only('name', 'base_salary', 'territory_id'));
        $this->assertDatabaseHas('customer_medical_rep', ['customer_id' => $customer->id, 'medical_rep_id' => $rep->id]);
        $this->assertFalse(app(MedicalRepRepository::class)->active()->contains($rep));
        $this->get('/medical-reps')->assertOk()->assertSee('Restore '.$rep->name);
        $this->patch($url, ['active' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($rep->fresh()->is_active);
        $this->assertTrue(app(MedicalRepRepository::class)->active()->contains($rep));
    }

    public function test_user_status_only_changes_sign_in_and_keeps_existing_access_protections(): void
    {
        $user = User::factory()->role('salesman')->create(['distributor_ids' => [Distributor::sendsFiles()->firstOrFail()->id]]);
        $url = "/users/{$user->id}/status";
        $this->get('/users')->assertOk()->assertSee('Delete '.$user->name)->assertDontSee('Delete '.$this->owner->name.' (mark inactive)');
        $this->patch($url, ['active' => 0, 'role_id' => $this->owner->role_id])->assertSessionHasNoErrors();
        $this->assertFalse($user->fresh()->is_active);
        $this->get('/users')->assertOk()->assertSee('Restore '.$user->name);
        $this->patch($url, ['active' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($user->fresh()->is_active);
        $this->assertSame($user->only('role_id', 'distributor_ids'), $user->fresh()->only('role_id', 'distributor_ids'));
        $this->patch("/users/{$this->owner->id}/status", ['active' => 0])->assertSessionHasErrors('access');
        $this->assertTrue($this->owner->fresh()->is_active);

        $role = Role::create(['name' => 'Limited manager']);
        foreach (['users.manage', 'reps.view'] as $permission) {
            $role->permissionRows()->create(['permission' => $permission]);
        }
        $this->actingAs(User::factory()->withRole($role)->create());
        $this->get('/users')->assertOk()->assertDontSee('Delete '.$user->name);
        $this->patch($url, ['active' => 0])->assertSessionHasErrors('access');
        $this->assertTrue($user->fresh()->is_active);
        $rep = MedicalRep::firstOrFail();
        $this->get('/medical-reps')->assertOk()->assertDontSee('Delete '.$rep->name);
        $this->patch("/medical-reps/{$rep->id}/status", ['active' => 0])->assertForbidden();
        $this->actingAs($user)->patch($url, ['active' => 0])->assertForbidden();
    }
}
