<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\CompanySetting;
use App\Modules\Billing\Models\Invoice;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Setup, Company settings: details and logo for letterheads, the sidebar and the sign-in page. */
class CompanySettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');
    }

    private function owner(): User
    {
        return User::where('email', 'owner@example.com')->firstOrFail();
    }

    public function test_the_built_in_logo_shows_until_one_is_uploaded(): void
    {
        $this->get('/login')->assertOk()->assertSee('images/pharmic-lh-mark.png', false);
        $this->actingAs($this->owner())->get('/company')->assertOk()
            ->assertSee('Company settings')->assertSee('images/pharmic-lh-logo.svg', false)->assertSee('The Pharmic LH logo that comes with the portal.');
        $this->get('/company/logo')->assertNotFound();
    }

    public function test_details_and_a_logo_are_saved_and_used(): void
    {
        $this->actingAs($this->owner())->put('/company', [
            'name' => 'Pharmic LH', 'address' => 'Main Road, Mardan', 'phone' => '0937-000000', 'ntn' => '1234567-8', 'strn' => '',
            'logo' => UploadedFile::fake()->image('logo.png', 800, 320),
        ])->assertRedirect('/company')->assertSessionHas('status');

        $row = CompanySetting::firstOrFail();
        $this->assertSame('Main Road, Mardan', $row->address);
        $this->assertNull($row->strn, 'an empty field is saved as empty, so it prints as a marked blank');
        Storage::disk('local')->assertExists($row->logo_path);

        $this->get('/company/logo')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get('/dashboard')->assertOk()->assertSee('/company/logo?v=', false);

        $invoice = Invoice::query()->first();
        if ($invoice) {
            $this->get("/invoices/{$invoice->id}/print")->assertOk()->assertSee('Main Road, Mardan')->assertSee('1234567-8')->assertSee('/company/logo?v=', false);
        }

        // Back to the built-in logo: the uploaded file is removed.
        $old = $row->logo_path;
        $this->put('/company', ['name' => 'Pharmic LH', 'remove_logo' => 1])->assertRedirect('/company');
        $this->assertNull($row->fresh()->logo_path);
        Storage::disk('local')->assertMissing($old);
    }

    public function test_only_pictures_are_accepted_as_a_logo(): void
    {
        $this->actingAs($this->owner())->from('/company')->put('/company', [
            'name' => 'Pharmic LH', 'logo' => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
        ])->assertRedirect('/company')->assertSessionHasErrors('logo');
        $this->assertSame(0, CompanySetting::count());
    }

    public function test_only_people_who_manage_users_can_change_it(): void
    {
        $accountant = User::factory()->role('accounts')->create();
        $this->actingAs($accountant)->get('/company')->assertForbidden();
        $this->actingAs($accountant)->put('/company', ['name' => 'Someone else'])->assertForbidden();
        $this->assertSame(0, CompanySetting::count());
    }
}
