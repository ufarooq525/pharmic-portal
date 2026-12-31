<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Role;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Imports\Actions\ConfirmImport;
use App\Modules\Imports\Enums\ImportStatus;
use App\Modules\Imports\Models\Import;
use App\Modules\Sales\Actions\CloseMonth;
use App\Modules\Sales\Models\SaleLine;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreditFileSalesToCurrentRepsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-11-18 10:00:00');
        $this->owner = User::whereHas('role', fn ($q) => $q->where('is_owner', true))->firstOrFail();
        $this->actingAs($this->owner);
    }

    /** A November file with two new customers, so neither has a rep when it is confirmed. */
    private function confirm(): Import
    {
        $start = CarbonImmutable::parse('2026-11-01');
        $import = Import::create([
            'distributor_id' => Distributor::whereName('Irfan Enterprises')->value('id'), 'period' => $start, 'status' => ImportStatus::NeedsReview,
            'layout' => 'lineitem', 'original_name' => 'sample.pdf', 'file_path' => 'imports/sample.pdf',
            'distributor_in_file' => 'IRFAN ENTERPRISES', 'period_from' => $start, 'period_to' => $start->endOfMonth(),
            'file_units' => 15, 'file_value' => 6255, 'parsed_units' => 15, 'parsed_value' => 6255,
            'checks' => [['key' => 'totals', 'ok' => true, 'message' => 'ok']],
            'customers' => [['code' => 'C1', 'name' => 'Cedar Store', 'area' => 'Swat'], ['code' => 'C2', 'name' => 'Pine Store', 'area' => 'Swat']],
            'uploaded_by' => $this->owner->id,
        ]);
        foreach ([['C1', 'Cedar Store', 10], ['C2', 'Pine Store', 5]] as [$code, $name, $units]) {
            $import->rows()->create([
                'customer_code' => $code, 'customer_name' => $name, 'area' => 'Swat', 'trade_price' => 417, 'product_name' => 'GYNOFOL TAB',
                'product_id' => Product::whereCode('GYN')->value('id'), 'units' => $units, 'bonus' => 0, 'value' => $units * 417,
            ]);
        }

        return ConfirmImport::run($import, $this->owner);
    }

    public function test_file_lines_confirmed_without_a_rep_are_credited_to_the_rep_assigned_later(): void
    {
        $this->confirm();
        $rep = MedicalRep::where('is_active', true)->orderBy('id')->firstOrFail();
        $cedar = Customer::whereCode('C1')->firstOrFail();
        $this->assertSame(2, SaleLine::whereNotNull('import_id')->where('rep_source', 'unassigned')->count());
        $this->put("/customers/{$cedar->id}/reps", ['rep' => $rep->id])->assertSessionHasNoErrors();

        // Assigning alone does not change the confirmed lines; the page offers to credit them.
        $page = '/reports/performance?period=2026-11&range=month';
        $this->get($page)->assertOk()->assertSee('Credit to current reps')->assertSee('2 file lines in November 2026');
        $this->post('/imports/credit-reps', ['period' => '2026-11'])->assertSessionHasNoErrors()
            ->assertSessionHas('status', '1 line of November 2026 file sales credited to current reps. 1 line still has no rep. Assign a rep to the customer, then credit again.');

        $line = SaleLine::where('customer_id', $cedar->id)->sole();
        $this->assertSame($rep->id, $line->credited_rep_id);
        $this->assertSame('default', $line->rep_source);
        $this->assertEquals(4170, $line->value_tp);
        $this->assertSame('unassigned', SaleLine::where('customer_id', Customer::whereCode('C2')->value('id'))->sole()->rep_source);
        $this->get($page)->assertSee('1 file line in November 2026 was confirmed before its customer had a rep.');
        $this->get($page.'&rep='.$rep->id)->assertViewHas('totals', fn ($t) => $t['reported'] > 0);

        // Credited lines are never moved again: a later rep change leaves them alone.
        $other = MedicalRep::where('is_active', true)->whereKeyNot($rep->id)->orderBy('id')->firstOrFail();
        $this->put("/customers/{$cedar->id}/reps", ['rep' => $other->id])->assertSessionHasNoErrors();
        $this->post('/imports/credit-reps', ['period' => '2026-11'])->assertSessionHas('status', 'No file sales could be credited: their customers have no rep yet.');
        $this->assertSame($rep->id, $line->fresh()->credited_rep_id);
    }

    public function test_lines_confirmed_before_rep_crediting_existed_are_offered_and_credited(): void
    {
        $this->confirm();
        // Files confirmed before 17 Dec 2026 have no rep source at all (legacy), even once the customer has a rep.
        SaleLine::whereNotNull('import_id')->update(['rep_source' => null, 'credited_rep_id' => null]);
        $rep = MedicalRep::where('is_active', true)->orderBy('id')->firstOrFail();
        $cedar = Customer::whereCode('C1')->firstOrFail();
        $this->put("/customers/{$cedar->id}/reps", ['rep' => $rep->id])->assertSessionHasNoErrors();

        $page = '/reports/performance?period=2026-11&range=month';
        $this->get($page)->assertOk()->assertSee('Credit to current reps')->assertSee('2 file lines in November 2026');
        $this->post('/imports/credit-reps', ['period' => '2026-11'])->assertSessionHasNoErrors()
            ->assertSessionHas('status', '1 line of November 2026 file sales credited to current reps. 1 line still has no rep. Assign a rep to the customer, then credit again.');

        $line = SaleLine::where('customer_id', $cedar->id)->sole();
        $this->assertSame($rep->id, $line->credited_rep_id);
        $this->assertSame('default', $line->rep_source);
        $this->assertNull(SaleLine::where('customer_id', Customer::whereCode('C2')->value('id'))->sole()->rep_source);
        $this->get($page.'&rep='.$rep->id)->assertViewHas('totals', fn ($t) => $t['reported'] > 0);
    }

    public function test_a_closed_month_and_users_without_confirm_rights_cannot_credit(): void
    {
        $this->confirm();
        $cedar = Customer::whereCode('C1')->firstOrFail();
        $this->put("/customers/{$cedar->id}/reps", ['rep' => MedicalRep::where('is_active', true)->value('id')])->assertSessionHasNoErrors();

        $role = Role::create(['name' => 'Viewer']);
        foreach (['reports.view', 'imports.view'] as $permission) {
            $role->permissionRows()->create(['permission' => $permission]);
        }
        $this->actingAs(User::factory()->withRole($role)->create());
        $this->post('/imports/credit-reps', ['period' => '2026-11'])->assertForbidden();

        $this->actingAs($this->owner);
        $this->travelTo('2026-12-05 10:00:00');
        CloseMonth::run(CarbonImmutable::parse('2026-11-01'), $this->owner);
        $this->get('/reports/performance?period=2026-11&range=month')->assertOk()->assertSee('Reopen November 2026')->assertDontSee('Credit to current reps</button>', false);
        $this->post('/imports/credit-reps', ['period' => '2026-11'])->assertSessionHasErrors('credit');
        $this->assertSame(2, SaleLine::where('rep_source', 'unassigned')->count());
    }
}
