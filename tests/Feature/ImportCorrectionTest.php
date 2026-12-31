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
use App\Modules\Sales\Models\SaleLine;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** An operator corrects what the machine read from a PDF before confirming it. */
class ImportCorrectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function owner(): User
    {
        return User::whereHas('role', fn ($q) => $q->where('is_owner', true))->firstOrFail();
    }

    /** Two customers; the file's grand total is 30 units, Rs 12,000, and the machine read 20 for the first line (should be 25). */
    private function import(): Import
    {
        $friends = Distributor::where('name', 'Friends Enterprises')->firstOrFail();
        $gyn = Product::where('code', 'GYN')->value('id');

        $import = Import::create([
            'distributor_id' => $friends->id, 'period' => '2026-08-01', 'status' => ImportStatus::Blocked, 'layout' => 'monthly',
            'original_name' => 'friends aug.pdf', 'file_path' => 'imports/2026-08/friends.pdf', 'distributor_in_file' => 'FRIENDS ENTERPRISES',
            'period_from' => '2026-08-01', 'period_to' => '2026-08-31', 'file_units' => 30, 'file_value' => 12000, 'parsed_units' => 25, 'parsed_value' => 10000,
            'checks' => [['key' => 'totals', 'ok' => false, 'message' => 'Parsed 25 units but the file says 30.'], ['key' => 'period', 'ok' => true, 'message' => 'ok']],
            'customers' => [['code' => '109', 'name' => 'DR . TAHIR SAB', 'area' => 'JOWAR', 'file_units' => 25, 'file_value' => 10000], ['code' => '110', 'name' => 'ELUM PHARMACY', 'area' => 'JOWAR']],
            'uploaded_by' => $this->owner()->id,
        ]);
        $import->rows()->create(['customer_code' => '109', 'customer_name' => 'DR . TAHIR SAB', 'area' => 'JOWAR', 'product_name' => 'Gynofol Tab', 'product_id' => $gyn,
            'units' => 20, 'bonus' => null, 'value' => 8000, 'source_page' => 1, 'source_text' => '676 Gynofol Tab 400 25 25 10000']);
        $import->rows()->create(['customer_code' => '110', 'customer_name' => 'ELUM PHARMACY', 'area' => 'JOWAR', 'product_name' => 'Gynofol Tab', 'product_id' => $gyn,
            'units' => 5, 'bonus' => null, 'value' => 2000]);

        return $import;
    }

    public function test_a_medical_rep_is_chosen_in_the_review_table_and_a_new_customer_gets_it_on_confirming(): void
    {
        $import = $this->import();
        $import->update(['status' => ImportStatus::NeedsReview]);
        $rep = MedicalRep::where('is_active', true)->orderBy('id')->firstOrFail();
        $this->actingAs($this->owner());

        $this->get("/imports/{$import->id}")->assertOk()->assertSee('name="rep"', false)->assertSee('Medical rep for DR . TAHIR SAB');

        // New customer: kept with the file, shown in the table and the drawer.
        $this->put("/imports/{$import->id}/customers/0/rep", ['rep' => $rep->id])->assertSessionHasNoErrors();
        $this->assertSame($rep->id, $import->fresh()->customers[0]['rep_id']);
        $this->get("/imports/{$import->id}")->assertSee('Given on confirming');
        $this->get("/imports/{$import->id}/customers/0")->assertSee('it gets this rep when the file is confirmed');
        $this->assertDatabaseHas('activity_logs', ['action' => 'Chose rep for new customer']);

        // Confirming adds the customer with that rep, and its lines are credited to the rep.
        app(ConfirmImport::class)->handle($import->fresh(), $this->owner());
        $tahir = Customer::where('name', 'DR . TAHIR SAB')->firstOrFail();
        $this->assertSame([$rep->id], $tahir->medicalReps()->pluck('medical_reps.id')->all());
        $this->assertSame([$rep->id], SaleLine::where('customer_id', $tahir->id)->pluck('credited_rep_id')->unique()->values()->all());
        $this->assertSame(0, Customer::where('name', 'ELUM PHARMACY')->firstOrFail()->medicalReps()->count());

        // A customer already in the register gets the rep straight away (next month's file).
        $next = Import::create(['period' => '2026-09-01', 'status' => ImportStatus::NeedsReview, 'original_name' => 'friends sep.pdf', 'file_path' => 'imports/2026-09/friends.pdf'] + $import->only([
            'distributor_id', 'layout', 'distributor_in_file', 'customers', 'uploaded_by', 'file_units', 'file_value', 'parsed_units', 'parsed_value', 'checks']));
        $this->put("/imports/{$next->id}/customers/1/rep", ['rep' => $rep->id])->assertSessionHasNoErrors();
        $this->assertSame(1, Customer::where('name', 'ELUM PHARMACY')->firstOrFail()->medicalReps()->count());

        // Without customers.assign there is no choice and the route refuses.
        $role = Role::create(['name' => 'File checker']);
        foreach (['imports.view', 'imports.upload'] as $permission) {
            $role->permissionRows()->create(['permission' => $permission]);
        }
        $this->actingAs(User::factory()->withRole($role)->create());
        $this->get("/imports/{$next->id}")->assertOk()->assertDontSee('name="rep"', false);
        $this->put("/imports/{$next->id}/customers/1/rep", ['rep' => $rep->id])->assertForbidden();
    }

    public function test_correcting_a_misread_line_keeps_the_reading_and_unblocks_the_file(): void
    {
        $import = $this->import();
        $row = $import->rows()->where('customer_code', '109')->first();
        $this->actingAs($this->owner());

        $this->put("/imports/{$import->id}/lines/{$row->id}", ['product_id' => $row->product_id, 'units' => 25, 'value' => 10000])->assertRedirect();

        $row->refresh();
        $this->assertSame(25.0, $row->units);
        $this->assertSame(20.0, (float) $row->as_read['units'], 'What the machine read is kept.');
        $this->assertTrue($row->wasEdited());
        $import->refresh();
        $this->assertSame(ImportStatus::NeedsReview, $import->status, 'The lines now match the grand total.');
        $this->assertSame(30.0, (float) $import->parsed_units);
        $this->assertStringContainsString('after 1 correction', collect($import->checks)->firstWhere('key', 'totals')['message']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'Corrected import line']);

        // A second correction still shows what the machine first read.
        $this->put("/imports/{$import->id}/lines/{$row->id}", ['product_id' => $row->product_id, 'units' => 26, 'value' => 10000]);
        $this->assertSame(20.0, (float) $row->fresh()->as_read['units']);
        $this->assertSame(ImportStatus::Blocked, $import->fresh()->status, 'A wrong correction blocks the file again.');

        $this->get("/imports/{$import->id}/customers/0")->assertOk()->assertSee('Edited')->assertSee('Read from the PDF as Gynofol Tab, 20 units, Rs 8,000');
        $this->get("/imports/{$import->id}")->assertSee('The lines don’t match the file’s grand total', false)->assertDontSee('This looks like the wrong file');

        // Put back exactly as read: no longer marked as a correction.
        $this->put("/imports/{$import->id}/lines/{$row->id}", ['product_id' => $row->product_id, 'units' => 20, 'value' => 8000]);
        $this->assertFalse($row->fresh()->wasEdited());
        $this->assertNull($row->fresh()->as_read);
    }

    public function test_adding_and_removing_lines(): void
    {
        $import = $this->import();
        $gyn = Product::where('code', 'GYN')->value('id');
        $this->actingAs($this->owner());

        $this->post("/imports/{$import->id}/customers/0/lines", ['product_id' => $gyn, 'units' => 5, 'value' => 2000])->assertRedirect();
        $added = $import->rows()->latest('id')->first();
        $this->assertTrue($added->wasAdded());
        $this->assertSame('DR . TAHIR SAB', $added->customer_name);
        $this->assertSame(ImportStatus::NeedsReview, $import->fresh()->status);
        $this->get("/imports/{$import->id}/customers/0")->assertSee('Added');

        // A line added without a value counts at the month's trade price, not as nothing.
        $this->post("/imports/{$import->id}/customers/1/lines", ['product_id' => $gyn, 'units' => 2]);
        $tp = (float) Product::find($gyn)->rateOn(CarbonImmutable::parse('2026-08-31'))->trade_price;
        $this->assertEqualsWithDelta(12000 + 2 * $tp, (float) $import->fresh()->parsed_value, 0.01);
        $this->delete("/imports/{$import->id}/lines/{$import->rows()->latest('id')->value('id')}");

        $this->delete("/imports/{$import->id}/lines/{$added->id}")->assertRedirect();
        $this->assertDatabaseMissing('import_rows', ['id' => $added->id]);
        $this->assertSame(25.0, (float) $import->fresh()->parsed_units);
        $this->assertDatabaseHas('activity_logs', ['action' => 'Removed import line']);
    }

    public function test_correcting_a_customer_moves_its_lines_and_the_register_uses_it(): void
    {
        $import = $this->import();
        $this->actingAs($this->owner());

        $this->put("/imports/{$import->id}/customers/0", ['name' => 'DR. TAHIR CLINIC', 'code' => '109', 'area' => 'JOWAR'])->assertRedirect();

        $import->refresh();
        $this->assertSame('DR. TAHIR CLINIC', $import->customers[0]['name']);
        $this->assertSame('DR . TAHIR SAB', $import->customers[0]['original']['name']);
        $this->assertSame(1, $import->rows()->where('customer_name', 'DR. TAHIR CLINIC')->count());
        $this->get("/imports/{$import->id}")->assertSee('DR. TAHIR CLINIC')->assertSee('Edited');

        // Put back as read: no longer a correction; then correct it again for the rest of the test.
        $this->put("/imports/{$import->id}/customers/0", ['name' => 'DR . TAHIR SAB', 'code' => '109', 'area' => 'JOWAR']);
        $this->assertArrayNotHasKey('original', $import->fresh()->customers[0]);
        $this->put("/imports/{$import->id}/customers/0", ['name' => 'DR. TAHIR CLINIC', 'code' => '109', 'area' => 'JOWAR']);

        // Two customers of one file can't become the same one.
        $this->put("/imports/{$import->id}/customers/0", ['name' => 'X', 'code' => '110', 'area' => ''])->assertSessionHasErrors('correction');

        // Fix the misread line too, then confirm: the register gets the corrected name.
        $row = $import->rows()->where('customer_code', '109')->first();
        $this->put("/imports/{$import->id}/lines/{$row->id}", ['product_id' => $row->product_id, 'units' => 25, 'value' => 10000]);
        app(ConfirmImport::class)->handle($import->fresh(), $this->owner());
        $this->assertDatabaseHas('customers', ['name' => 'DR. TAHIR CLINIC', 'code' => '109']);
        $this->assertSame(30.0, (float) SaleLine::sum('units'));
    }

    public function test_a_confirmed_file_cannot_be_corrected(): void
    {
        $import = $this->import();
        $row = $import->rows()->first();
        $import->update(['status' => ImportStatus::Confirmed]);
        $this->actingAs($this->owner());

        $this->put("/imports/{$import->id}/lines/{$row->id}", ['product_id' => $row->product_id, 'units' => 99])->assertSessionHasErrors('correction');
        $this->assertSame(20.0, $row->fresh()->units);
        $this->get("/imports/{$import->id}/customers/0")->assertDontSee('Correct the lines');
    }

    public function test_a_line_of_another_file_cannot_be_touched(): void
    {
        $import = $this->import();
        $other = $this->import();
        $row = $other->rows()->first();
        $this->actingAs($this->owner());

        $this->put("/imports/{$import->id}/lines/{$row->id}", ['product_id' => $row->product_id, 'units' => 99])->assertNotFound();
        $this->delete("/imports/{$import->id}/lines/{$row->id}")->assertNotFound();
    }
}
