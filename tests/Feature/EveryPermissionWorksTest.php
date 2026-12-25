<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Enums\Permission;
use App\Modules\Access\Models\Role;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Distribution\Models\ProductAlias;
use App\Modules\Imports\Actions\ConfirmImport;
use App\Modules\Imports\Enums\ImportStatus;
use App\Modules\Imports\Models\Import;
use App\Modules\Ledger\Models\Payment;
use App\Modules\Sales\Models\StockReceipt;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * "Whatever a role is given, works": for every page and action guarded by a permission, someone whose
 * role has just that permission gets in, and someone whose role has everything except it is refused.
 */
class EveryPermissionWorksTest extends TestCase
{
    /** Routes that need the Super admin role on top of their permission (see OpeningsTest). */
    private const SUPER_ADMIN_ONLY = ['openings.clear'];

    use RefreshDatabase;

    public function test_each_permission_opens_exactly_its_pages_and_actions(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-11-20 10:00:00');
        $params = $this->fixtures();

        $checked = [];
        $skipped = [];
        foreach (app('router')->getRoutes() as $route) {
            /** @var Route $route */
            // Each "permission:a|b" is a group: any one of them lets you in.
            $groups = collect($route->gatherMiddleware())->filter(fn ($m) => is_string($m) && str_starts_with($m, 'permission:'))
                ->map(fn ($m) => array_map(fn ($p) => Permission::from($p), explode('|', substr($m, 11))))->values();
            $needs = $groups->flatten(1);
            if ($needs->isEmpty()) {
                continue;
            }
            $missing = array_diff($route->parameterNames(), array_keys($params));
            if ($missing) {
                $skipped[] = $route->uri();

                continue;
            }
            $method = collect($route->methods())->first(fn ($m) => $m !== 'HEAD');
            $url = url(preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => $params[$m[1]], $route->uri()));

            foreach ($groups as $i => $group) {
                // Everything except this group's permissions (and the actions that need them): refused.
                $without = array_values(array_filter(Permission::cases(), fn ($p) => ! in_array($p, $group, true) && ! in_array($p->requires(), $group, true)));
                $denied = $this->hit($method, $url, $this->personWith($without));
                $this->assertSame(403, $denied, "{$method} {$route->uri()} should be refused without ".implode(' or ', array_map(fn ($p) => $p->value, $group)));
            }
            if (in_array($route->getName(), self::SUPER_ADMIN_ONLY, true)) {
                continue; // also needs the Super admin role: tested in its own test
            }
            $others = fn (int $skip) => $groups->except($skip)->map(fn ($g) => $g[0])->all();
            foreach ($groups as $i => $group) foreach ($group as $permission) {
                // Just this permission (plus the view it needs) and one of each other group: allowed.
                $allowed = $this->hit($method, $url, $this->personWith([$permission, ...$others($i), ...array_filter([$permission->requires()])]));
                $this->assertNotContains($allowed, [403, 500], "{$method} {$route->uri()} should work with {$permission->value} (got {$allowed})");
                $checked[$permission->value] = true;
            }
        }

        // Every permission in the list guards something that was actually checked.
        $this->assertEqualsCanonicalizing(Permission::values(), array_keys($checked), 'unchecked: '.implode(', ', array_diff(Permission::values(), array_keys($checked))).'; skipped routes: '.implode(', ', $skipped));
    }

    /** A person whose role has exactly these permissions. @param list<Permission> $permissions */
    private function personWith(array $permissions): User
    {
        static $n = 0;
        $role = Role::create(['name' => 'Test role '.(++$n)]);
        DB::table('role_permission')->insert(array_map(fn ($p) => ['role_id' => $role->id, 'permission' => $p->value], array_unique($permissions, SORT_REGULAR)));

        return User::factory()->withRole($role)->create();
    }

    /** Runs one request inside a savepoint, so an allowed delete or revert doesn't change the next check. */
    private function hit(string $method, string $url, User $as): int
    {
        DB::beginTransaction();
        try {
            $this->flushSession();
            $guard = str_contains($url, '/api/') ? 'sanctum' : 'web';
            app('auth')->forgetGuards();
            $response = $this->actingAs($as, $guard)->call($method, $url, $method === 'GET' ? [] : ['_token' => csrf_token()]);
            $status = $response->getStatusCode();
            if ($status === 500 && $response->exception) {
                fwrite(STDERR, "\n{$method} {$url}: ".$response->exception->getMessage().' @ '.$response->exception->getFile().':'.$response->exception->getLine()."\n");
            }
        } finally {
            DB::rollBack();
        }

        return $status;
    }

    /** One of each record the routes take, so every guarded route can be opened. */
    private function fixtures(): array
    {
        $owner = User::whereHas('role', fn ($q) => $q->where('is_owner', true))->firstOrFail();
        \Illuminate\Support\Facades\Storage::fake();
        \Illuminate\Support\Facades\Storage::put('imports/2026-10/x.pdf', '%PDF-1.4 test');
        $irfan = Distributor::where('name', 'Irfan Enterprises')->firstOrFail();
        $gyn = Product::where('code', 'GYN')->firstOrFail();
        $import = Import::create([
            'distributor_id' => $irfan->id, 'period' => '2026-10-01', 'status' => ImportStatus::NeedsReview, 'layout' => 'lineitem',
            'original_name' => 'x.PDF', 'file_path' => 'imports/2026-10/x.pdf', 'distributor_in_file' => 'IRFAN ENTERPRISES',
            'period_from' => '2026-10-01', 'period_to' => '2026-10-31', 'file_units' => 10, 'file_value' => 4170, 'parsed_units' => 10, 'parsed_value' => 4170,
            'checks' => [['key' => 'totals', 'ok' => true, 'message' => 'ok']],
            'customers' => [['code' => '101', 'name' => 'ZAMAN MEDICAL STORE', 'area' => 'TIMERGARA']],
            'uploaded_by' => $owner->id,
        ]);
        $row = $import->rows()->create(['customer_code' => '101', 'customer_name' => 'ZAMAN MEDICAL STORE', 'area' => 'TIMERGARA', 'trade_price' => 417,
            'product_name' => 'GYNOFOL TAB', 'product_id' => $gyn->id, 'units' => 10, 'bonus' => 2, 'value' => 4170]);
        $confirmed = Import::create(array_merge($import->only(['period', 'status', 'layout', 'original_name', 'file_path', 'distributor_in_file', 'period_from', 'period_to', 'file_units', 'file_value', 'parsed_units', 'parsed_value', 'checks', 'customers', 'uploaded_by']),
            ['distributor_id' => Distributor::where('name', 'Monal Enterprises')->value('id'), 'distributor_in_file' => 'MONAL ENTERPRISES']));
        $confirmed->rows()->create($row->only(['customer_code', 'customer_name', 'area', 'trade_price', 'product_name', 'product_id', 'units', 'bonus', 'value']));
        app(ConfirmImport::class)->handle($confirmed, $owner);

        $this->actingAs($owner);
        $this->post('/invoices', ['account' => 'd:'.$irfan->id, 'kind' => 'invoice', 'issued_on' => '2026-11-02', 'action' => 'issue', 'lines' => [['product_id' => $gyn->id, 'units' => 2]]]);
        $this->post('/ledger/payments', ['account' => 'd:'.$irfan->id, 'paid_on' => '2026-11-03', 'amount' => 100, 'method' => 'cash']);
        $this->post('/inventory/receipts', ['received_on' => '2026-11-01', 'supplier' => 'Factory', 'lines' => [['product_id' => $gyn->id, 'units' => 5]]]);
        $alias = ProductAlias::firstOrCreate(['distributor_id' => $irfan->id, 'name_in_file' => 'GYNOFOL TAB'], ['product_id' => $gyn->id]);

        return [
            'alias' => $alias->id, 'band' => 0, 'customer' => Customer::value('id'), 'distributor' => $irfan->id, 'import' => $import->id,
            'index' => 0, 'invoice' => Invoice::value('id'), 'month' => '2026-10', 'payment' => Payment::value('id'), 'product' => $gyn->id,
            'receipt' => StockReceipt::value('id'), 'rep' => MedicalRep::value('id'), 'role' => Role::where('name', 'Salesman')->value('id'),
            'row' => $row->id, 'salesman' => User::factory()->role('salesman')->create()->id, 'type' => 'sales', 'user' => User::factory()->role('viewer')->create()->id,
        ];
    }
}
