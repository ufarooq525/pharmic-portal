<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Actions\SaveDirectCustomer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Ledger\Models\Payment;
use App\Modules\Sales\Models\ClosedMonth;
use App\Modules\Sales\Support\MonthLock;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class OfflinePilotTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private string $key;

    private Product $product;

    private array $sale;

    private array $receipt;

    protected function setUp(): void
    {
        parent::setUp();
        MonthLock::forget();
        $this->travelTo('2026-11-26 12:00:00');
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::firstOrFail();
        $this->actingAs($this->owner);
        $this->key = bin2hex(random_bytes(32));
        $this->withHeader('X-Offline-Key', $this->key);
        $this->product = Product::whereCode('GYN')->firstOrFail();
        $account = 'd:'.Distributor::whereName('Irfan Enterprises')->firstOrFail()->id;
        $this->sale = ['kind' => 'invoice', 'account' => $account, 'issued_on' => '2026-11-12', 'medical_rep' => 'none', 'discount_percent' => 10,
            'lines' => [['product_id' => $this->product->id, 'units' => 2, 'bonus' => 1, 'bonus_price' => 15.11]]];
        $this->receipt = ['type' => 'payment', 'account' => $account, 'paid_on' => '2026-11-17', 'method' => 'cash', 'collected_by' => $this->owner->id, 'amount' => '105.10', 'allocation' => 'oldest'];
    }

    protected function tearDown(): void
    {
        MonthLock::forget();
        parent::tearDown();
    }

    private function enrol(): int
    {
        return $this->postJson('/offline-access/enrol', ['name' => 'Office tablet'])->assertOk()->json('id');
    }

    private function approve(): int
    {
        $id = $this->enrol();
        $this->post('/offline-access/devices/'.$id, ['status' => 'approved'])->assertRedirect();

        return $id;
    }

    private function url(string $kind = 'invoice'): string
    {
        return '/offline-access/drafts/'.Str::uuid().'/'.$kind;
    }

    public function test_device_is_personal_scoped_revocable_and_only_owner_can_approve(): void
    {
        $id = (int) substr($this->sale['account'], 2);
        $staff = User::factory()->role('salesman')->create(['distributor_ids' => [$id]]);
        $this->actingAs($staff);
        $device = $this->enrol();
        $this->assertSame($device, $this->enrol());
        $this->getJson('/offline-access/catalog')->assertForbidden();
        $this->get('/offline-access/devices')->assertForbidden();
        $this->postJson('/offline-access/devices/'.$device, ['status' => 'approved'])->assertForbidden();
        $this->actingAs($this->owner);
        $this->get('/offline-access/devices')->assertOk()->assertSee('Office tablet')->assertDontSee($this->key);
        $this->post('/offline-access/devices/'.$device, ['status' => 'approved'])->assertRedirect();
        $this->getJson('/offline-access/catalog')->assertForbidden();
        $this->actingAs($staff);
        $catalog = $this->getJson('/offline-access/catalog')->assertOk()->assertJsonCount(1, 'accounts')->assertJsonPath('accounts.0.id', $this->sale['account'])
            ->assertDontSee('cost_price')->assertDontSee('opening_balance')->assertDontSee('password')->assertDontSee('email');
        $this->assertStringContainsString('no-store', $catalog->headers->get('Cache-Control'));
        $this->assertEquals(86400000, $catalog->json('expires') - $catalog->json('synced'));
        $url = $this->url();
        $token = $this->postJson($url.'/review', $this->sale)->assertOk()->json('token');
        $this->postJson($url.'/review', ['account' => 'd:'.Distributor::whereName('Hamdan Enterprises')->value('id')] + $this->sale)->assertUnprocessable();
        $this->actingAs($this->owner)->post('/offline-access/devices/'.$device, ['status' => 'revoked'])->assertRedirect();
        $this->actingAs($staff)->postJson($url.'/post', $this->sale, ['X-Offline-Review' => $token])->assertForbidden();
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_repeated_submission_recovers_one_official_invoice_and_one_stock_movement(): void
    {
        $this->approve();
        $url = $this->url();
        $before = DB::table('stock_movements')->count();
        $this->postJson($url.'/post', $this->sale)->assertConflict();
        $review = $this->postJson($url.'/review', $this->sale)->assertOk()->assertJsonPath('posted', false);
        $this->assertDatabaseCount('invoices', 0);
        $headers = ['X-Offline-Review' => $review->json('token')];
        $issued = $this->postJson($url.'/post', $this->sale, $headers)->assertOk()->assertJsonPath('posted', true)->json();
        $this->postJson($url.'/post', $this->sale, $headers)->assertExactJson($issued);
        $this->getJson(dirname($url).'/status')->assertExactJson($issued);
        $this->postJson($url.'/post', ['discount_percent' => 20] + $this->sale, $headers)->assertConflict();
        $this->assertEquals($review->json('amount'), Invoice::sole()->total);
        $this->assertSame(Invoice::sole()->number, $issued['reference']);
        $this->assertDatabaseCount('offline_submissions', 1);
        $this->assertDatabaseCount('stock_movements', $before + 1);
    }

    public function test_matching_is_rechecked_and_payment_retry_never_duplicates_money(): void
    {
        $this->approve();
        $url = $this->url('payment');
        $token = $this->postJson($url.'/review', $this->receipt)->assertOk()->json('token');
        $this->post('/invoices', $this->sale + ['action' => 'issue'])->assertSessionHasNoErrors();
        $this->postJson($url.'/post', $this->receipt, ['X-Offline-Review' => $token])->assertConflict();
        $this->assertDatabaseCount('payments', 0);
        $review = $this->postJson($url.'/review', $this->receipt)->assertOk()->assertSee(Invoice::sole()->number);
        $headers = ['X-Offline-Review' => $review->json('token')];
        $ack = $this->postJson($url.'/post', $this->receipt, $headers)->assertOk()->json();
        $this->postJson($url.'/post', $this->receipt, $headers)->assertExactJson($ack);
        $this->getJson(dirname($url).'/status')->assertExactJson($ack);
        $this->assertEquals(105.10, Payment::sole()->amount);
        $this->assertDatabaseCount('invoice_allocations', 1);
        $this->assertDatabaseHas('invoice_allocations', ['paisa' => 10510]);
        $this->postJson($this->url('payment').'/review', $this->receipt)->assertOk()->assertJsonCount(1, 'warnings');
    }

    public function test_closed_month_blocks_both_drafts_even_after_review(): void
    {
        $this->approve();
        $requests = [$this->url() => $this->sale, $this->url('payment') => $this->receipt];
        foreach ($requests as $url => $data) {
            $tokens[$url] = $this->postJson($url.'/review', $data)->assertOk()->json('token');
        }
        ClosedMonth::create(['period' => '2026-11-01', 'closed_by' => $this->owner->id, 'closed_at' => now()]);
        MonthLock::forget();
        foreach ($requests as $url => $data) {
            $this->postJson($url.'/post', $data, ['X-Offline-Review' => $tokens[$url]])->assertStatus(423);
        }
        $this->assertDatabaseCount('offline_submissions', 0);
        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_changed_price_assignment_stock_or_expired_review_requires_new_confirmation(): void
    {
        $this->approve();
        $rep = MedicalRep::where('is_active', true)->firstOrFail();
        $customer = SaveDirectCustomer::run(['name' => 'Test clinic'], null);
        $input = ['account' => 'c:'.$customer->id, 'medical_rep' => 'auto'] + $this->sale;
        $url = $this->url();
        foreach ([
            fn () => $this->product->rates()->update(['trade_price' => 105.10]),
            fn () => $customer->medicalReps()->sync([$rep->id]),
            fn () => DB::table('stock_movements')->insert(['product_id' => $this->product->id, 'type' => 'purchase', 'moved_on' => '2026-11-01', 'units' => 4, 'created_at' => now(), 'updated_at' => now()]),
            fn () => $this->travel(21)->minutes(),
        ] as $change) {
            $token = $this->postJson($url.'/review', $input)->assertOk()->json('token');
            $change();
            $this->postJson($url.'/post', $input, ['X-Offline-Review' => $token])->assertConflict();
        }
        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('offline_submissions', 0);
    }

    public function test_only_sales_and_receipts_and_current_permissions_are_accepted(): void
    {
        $this->approve();
        $this->postJson($this->url().'/review', ['kind' => 'return'] + $this->sale)->assertUnprocessable();
        $this->postJson($this->url('payment').'/review', ['type' => 'discount_claim'] + $this->receipt)->assertUnprocessable();
        $this->postJson($this->url('payment').'/review', ['amount' => '22.251'] + $this->receipt)->assertUnprocessable();
        $this->postJson($this->url().'/review', $this->sale, ['X-Offline-Key' => bin2hex(random_bytes(32))])->assertForbidden();
        $this->actingAs(User::factory()->role('medical_rep')->create());
        $this->getJson('/offline-access/session')->assertForbidden();
        $this->postJson('/offline-access/enrol',['name' => 'Other device'])->assertForbidden();
        $this->postJson($this->url().'/review',$this->sale)->assertForbidden();
    }
}
