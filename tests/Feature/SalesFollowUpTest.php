<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Distribution\Actions\SaveDirectCustomer;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Sales\Models\SaleLine;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesFollowUpTest extends TestCase
{
    use RefreshDatabase;

    public function test_assigned_customer_without_a_purchase_appears_in_follow_up_for_their_rep_only(): void
    {
        $this->seed();
        $this->actingAs(User::firstOrFail());
        [$one, $two] = MedicalRep::where('is_active', true)->limit(2)->pluck('id')->all();
        app(SaveDirectCustomer::class)->handle(['name' => 'Blue store'], $one);
        app(SaveDirectCustomer::class)->handle(['name' => 'Amber store'], $two);

        $this->get('/reports/performance?period=2026-11')->assertOk()
            ->assertSee('1 without credited purchases')->assertSee('Review held distributor sales');
        $this->get("/reports/performance?period=2026-11&rep=$one&follow_up=1")->assertOk()
            ->assertSee('No credited purchases (1)')->assertSee('Blue store')->assertDontSee('Amber store');
    }

    public function test_review_links_do_not_reassign_confirmed_rows(): void
    {
        $this->travelTo('2026-12-18');
        $this->seed();
        $this->seed(DemoSeeder::class);
        $this->actingAs(User::firstOrFail());
        $line = SaleLine::whereNull('credited_rep_id')->firstOrFail();
        $this->get('/payroll/distributor-sales?period=2026-11&review=1&customer='.$line->customer_id)
            ->assertOk()->assertSee('Check sales file')->assertSee('Find customer')
            ->assertSee(route('customers.products.edit', ['customer' => $line->customer_id, 'period' => '2026-11']));
        $this->assertNull($line->refresh()->credited_rep_id);
        $this->flushSession();
        $this->actingAs(User::factory()->role('viewer')->create());
        $this->get('/reports/performance?period=2026-11')->assertOk()->assertDontSee('Review held distributor sales');
        $this->get('/payroll/distributor-sales?period=2026-11&review=1')->assertForbidden();
    }
}
