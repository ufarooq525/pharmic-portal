<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Role;
use App\Modules\Billing\Enums\InvoiceKind;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Ledger\Repositories\LedgerRepository;
use App\Modules\Sales\Enums\StockMovementType;
use App\Modules\Sales\Models\SaleLine;
use App\Modules\Sales\Models\StockMovement;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Transfer out: expired, very old or damaged stock leaves inventory with a comment; no account, ledger or tax. */
class TransferOutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-10-25 10:00:00');
    }

    private function owner(): User
    {
        return User::whereHas('role', fn ($q) => $q->where('is_owner', true))->firstOrFail();
    }

    private function personWith(array $permissions): User
    {
        $role = Role::create(['name' => 'Test role '.implode(' ', $permissions)]);
        DB::table('role_permission')->insert(array_map(fn ($p) => ['role_id' => $role->id, 'permission' => $p], $permissions));

        return User::factory()->withRole($role)->create();
    }

    public function test_stock_is_transferred_out_with_a_comment_and_no_account_ledger_or_tax(): void
    {
        $gyn = Product::where('code', 'GYN')->firstOrFail();
        $tp = (float) $gyn->rateOn(now()->toImmutable())->trade_price;
        $this->actingAs($this->owner());

        $this->post('/invoices/transfer-out', ['issued_on' => '2026-10-20', 'action' => 'issue', 'lines' => [['product_id' => $gyn->id, 'units' => 5]]])
            ->assertSessionHasErrors('note');
        $this->post('/invoices/transfer-out', ['issued_on' => '2026-10-20', 'note' => 'Expired', 'action' => 'issue', 'lines' => [['product_id' => $gyn->id, 'units' => 0]]])
            ->assertSessionHasErrors('lines.0.units');
        $this->assertSame(0, Invoice::count());

        $this->post('/invoices/transfer-out', ['issued_on' => '2026-10-20', 'note' => 'Expired batch 2410', 'action' => 'issue',
            'lines' => [['product_id' => $gyn->id, 'units' => 5, 'bonus' => 3]]])->assertSessionHasNoErrors();

        $to = Invoice::with('lines')->firstOrFail();
        $this->assertSame(InvoiceKind::TransferOut, $to->kind);
        $this->assertSame('TO-2610-0001', $to->number);
        $this->assertNull($to->distributor_id);
        $this->assertNull($to->customer_id);
        $this->assertSame('Expired batch 2410', $to->note);
        $this->assertSame([5.0, 0.0, 0.0, 0.0], [$to->units, $to->bonus, $to->sales_tax, $to->withholding_tax]);
        $this->assertEqualsWithDelta(5 * $tp, $to->total, 0.01);

        // Only the units left stock (bonus is ignored); nothing was sold, so no sale or incentive.
        $move = StockMovement::where('invoice_id', $to->id)->sole();
        $this->assertSame([StockMovementType::TransferOut, -5.0], [$move->type, $move->units]);
        $this->assertSame(0, SaleLine::count());

        // The screens that list invoices, stock and the ledger still open, and the stock table shows it.
        $this->get('/invoices?period=2026-10')->assertOk()->assertSee('TO-2610-0001')->assertSee('Expired batch 2410');
        $this->get("/invoices/{$to->id}/print")->assertOk()->assertSee('No account, no ledger, no tax');
        $this->get('/inventory?period=2026-10')->assertOk()->assertSee('transferred out 5');
        $this->get('/ledger')->assertOk();

        // Cancelling it brings the stock back.
        $this->post("/invoices/{$to->id}/cancel", ['reason' => 'Wrong batch'])->assertSessionHasNoErrors();
        $this->assertSame(InvoiceStatus::Cancelled, $to->fresh()->status);
        $this->assertSame(0, StockMovement::where('invoice_id', $to->id)->count());
        $this->assertNull(Invoice::where('kind', InvoiceKind::CreditNote)->sole()->distributor_id);
    }

    public function test_a_transfer_out_does_not_change_any_ledger_balance(): void
    {
        $gyn = Product::where('code', 'GYN')->value('id');
        $irfan = Distributor::where('name', 'Irfan Enterprises')->value('id');
        $this->actingAs($this->owner());

        $this->post('/invoices', ['account' => 'd:'.$irfan, 'kind' => 'invoice', 'issued_on' => '2026-10-12', 'action' => 'issue', 'lines' => [['product_id' => $gyn, 'units' => 2]]])->assertSessionHasNoErrors();
        $before = app(LedgerRepository::class)->balances()->all();
        $this->post('/invoices/transfer-out', ['issued_on' => '2026-10-20', 'note' => 'Damaged in transit', 'action' => 'issue', 'lines' => [['product_id' => $gyn, 'units' => 4]]])->assertSessionHasNoErrors();

        $this->assertSame(1, Invoice::whereNotNull('distributor_id')->count());
        $this->assertSame($before, app(LedgerRepository::class)->balances()->all());
        $this->assertArrayNotHasKey('d:0', app(LedgerRepository::class)->balances()->all());
    }

    public function test_only_roles_with_the_transfer_out_permission_can_make_one(): void
    {
        $gyn = Product::where('code', 'GYN')->value('id');
        $body = ['issued_on' => '2026-10-20', 'note' => 'Very old stock', 'action' => 'issue', 'lines' => [['product_id' => $gyn, 'units' => 1]]];

        // Can issue invoices, but not transfer out: the option isn't offered and the request is refused.
        $seller = $this->personWith(['invoices.view', 'invoices.issue']);
        $this->actingAs($seller)->get('/invoices')->assertOk()->assertDontSee('value="transfer_out"', false);
        $this->actingAs($seller)->post('/invoices/transfer-out', $body)->assertForbidden();

        // Only transfer out: the form offers just that, and it works.
        $clerk = $this->personWith(['invoices.view', 'invoices.transfer_out']);
        $this->actingAs($clerk)->get('/invoices')->assertOk()->assertSee('value="transfer_out"', false)->assertDontSee('value="return"', false);
        $this->actingAs($clerk)->post('/invoices/transfer-out', $body)->assertSessionHasNoErrors();
        $this->actingAs($clerk)->post('/invoices', ['account' => 'd:1', 'kind' => 'invoice', 'issued_on' => '2026-10-20', 'lines' => [['product_id' => $gyn, 'units' => 1]]])->assertForbidden();
        $this->assertSame(1, Invoice::where('kind', InvoiceKind::TransferOut)->count());
    }
}
