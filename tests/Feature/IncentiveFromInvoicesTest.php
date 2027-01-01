<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Role;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Imports\Actions\ConfirmImport;
use App\Modules\Imports\Enums\ImportStatus;
use App\Modules\Imports\Models\Import;
use App\Modules\Payroll\Repositories\PayrollRepository;
use App\Modules\Sales\Enums\ReportType;
use App\Modules\Sales\Repositories\ReportRepository;
use App\Modules\Sales\Repositories\SalesOverviewRepository;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Medical rep incentive comes from the company's own invoices (stock leaving its system), counted for
 * the rep chosen on each invoice. Distributors' monthly files are statistics only.
 */
class IncentiveFromInvoicesTest extends TestCase
{
    use RefreshDatabase;

    private int $irfan;

    private int $gyn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-10-25 10:00:00');
        $this->irfan = Distributor::where('name', 'Irfan Enterprises')->value('id');
        $this->gyn = Product::where('code', 'GYN')->value('id');
        $this->actingAs($this->owner());
    }

    private function owner(): User
    {
        return User::whereHas('role', fn ($q) => $q->where('is_owner', true))->firstOrFail();
    }

    private function incentive(int $rep): float
    {
        return (float) (app(PayrollRepository::class)->month(CarbonImmutable::parse('2026-10-01'), $rep)[0]['incentive'] ?? 0);
    }

    private function issue(string $kind, float $units, string|int|null $rep, string $date = '2026-10-12'): Invoice
    {
        $this->post('/invoices', array_filter(['account' => 'd:'.$this->irfan, 'kind' => $kind, 'issued_on' => $date, 'medical_rep' => $rep, 'action' => 'issue',
            'lines' => [['product_id' => $this->gyn, 'units' => $units]]], fn ($v) => $v !== null))->assertSessionHasNoErrors();

        return Invoice::latest('id')->firstOrFail();
    }

    private function confirmFileSellingTo(int $rep): void
    {
        $import = Import::create([
            'distributor_id' => $this->irfan, 'period' => '2026-10-01', 'status' => ImportStatus::NeedsReview, 'layout' => 'lineitem',
            'original_name' => 'x.PDF', 'file_path' => 'imports/2026-10/x.pdf', 'distributor_in_file' => 'IRFAN ENTERPRISES',
            'period_from' => '2026-10-01', 'period_to' => '2026-10-31', 'file_units' => 10, 'file_value' => 4170, 'parsed_units' => 10, 'parsed_value' => 4170,
            'checks' => [['key' => 'totals', 'ok' => true, 'message' => 'ok']],
            'customers' => [['code' => '101', 'name' => 'ZAMAN MEDICAL STORE', 'area' => 'TIMERGARA']],
            'uploaded_by' => $this->owner()->id,
        ]);
        $import->rows()->create(['customer_code' => '101', 'customer_name' => 'ZAMAN MEDICAL STORE', 'area' => 'TIMERGARA', 'trade_price' => 417,
            'product_name' => 'GYNOFOL TAB', 'product_id' => $this->gyn, 'units' => 10, 'bonus' => 2, 'value' => 4170]);
        app(ConfirmImport::class)->handle($import, $this->owner());
        $this->put('/customers/'.Customer::where('name', 'ZAMAN MEDICAL STORE')->value('id').'/reps', ['rep' => $rep])->assertSessionHasNoErrors();
    }

    public function test_a_distributors_file_earns_no_incentive_only_invoices_do(): void
    {
        $rep = MedicalRep::orderBy('id')->firstOrFail();
        $this->confirmFileSellingTo($rep->id);
        $this->assertEqualsWithDelta(0, $this->incentive($rep->id), 0.001);

        $invoice = $this->issue('invoice', 10, $rep->id);
        $line = $invoice->lines()->firstOrFail();
        $this->assertSame($rep->id, $invoice->medical_rep_id);
        $this->assertGreaterThan(0, $line->incentive);
        $this->assertEqualsWithDelta(round(10 * $line->exfp_price * $line->incentive_rate / 100, 2), $line->incentive, 0.001);
        $this->assertEqualsWithDelta($line->incentive, $this->incentive($rep->id), 0.001);

        $this->get('/reports/incentive?period=2026-10')->assertOk()->assertSee($rep->name);
        $this->get("/payroll/{$rep->id}/payslip?period=2026-10")->assertOk()->assertSee('Irfan Enterprises');
        $this->get('/payroll?period=2026-10')->assertOk()->assertDontSee('earns no incentive');
    }

    public function test_returns_and_cancellations_take_the_incentive_back_from_the_same_rep(): void
    {
        [$a, $b] = MedicalRep::orderBy('id')->take(2)->pluck('id')->all();
        $sold = $this->issue('invoice', 10, $a);
        $returned = $this->issue('return', 2, $a, '2026-10-20');
        $other = $this->issue('invoice', 4, $b, '2026-10-21');

        $perUnit = $sold->lines()->value('incentive') / 10;
        $this->assertEqualsWithDelta(-2 * $perUnit, (float) $returned->lines()->value('incentive'), 0.02);
        $this->assertEqualsWithDelta(8 * $perUnit, $this->incentive($a), 0.02);

        $this->post("/invoices/{$other->id}/cancel", ['reason' => 'Wrong rep'])->assertSessionHasNoErrors();
        $note = Invoice::where('credit_note_for_id', $other->id)->firstOrFail();
        $this->assertSame($b, $note->medical_rep_id);
        $this->assertEqualsWithDelta(0, $this->incentive($b), 0.001);
        $this->assertEqualsWithDelta(8 * $perUnit, $this->incentive($a), 0.02);
    }

    public function test_an_invoice_with_no_rep_earns_no_one_incentive_and_is_flagged(): void
    {
        $rep = MedicalRep::orderBy('id')->value('id');
        $this->issue('invoice', 5, 'none');

        $this->assertNull(Invoice::firstOrFail()->medical_rep_id);
        $this->assertEqualsWithDelta(0, $this->incentive($rep), 0.001);
        $this->assertSame(1, app(PayrollRepository::class)->coverage(CarbonImmutable::parse('2026-10-01'))['noRepInvoices']);
        $this->get('/payroll?period=2026-10')->assertOk()->assertSee('earns no incentive');
        $this->get('/reports/incentive?period=2026-10')->assertOk()->assertSee('No medical rep chosen');
    }

    public function test_the_rep_must_be_an_active_medical_rep_or_none(): void
    {
        $line = ['account' => 'd:'.$this->irfan, 'kind' => 'invoice', 'issued_on' => '2026-10-12', 'action' => 'issue', 'lines' => [['product_id' => $this->gyn, 'units' => 1]]];
        $inactive = MedicalRep::orderBy('id')->firstOrFail();
        $inactive->update(['is_active' => false]);

        $this->post('/invoices', $line + ['medical_rep' => $inactive->id])->assertSessionHasErrors('medical_rep');
        $this->post('/invoices', $line + ['medical_rep' => 999999])->assertSessionHasErrors('medical_rep');
        $this->post('/invoices', $line + ['medical_rep' => 'somebody'])->assertSessionHasErrors('medical_rep');
        $this->assertDatabaseCount('invoices', 0);
        $this->get('/invoices?period=2026-10')->assertOk()->assertSee('Medical rep')->assertSee('No medical rep (no incentive)');
    }

    public function test_reports_come_from_invoices_and_customer_wise_from_the_files(): void
    {
        $this->confirmFileSellingTo(MedicalRep::orderBy('id')->value('id'));   // the file says 10 + 2 GYN to Zaman
        $this->post('/invoices', ['account' => 'd:'.$this->irfan, 'kind' => 'invoice', 'issued_on' => '2026-10-12', 'medical_rep' => 'none', 'action' => 'issue',
            'lines' => [['product_id' => $this->gyn, 'units' => 4, 'bonus' => 1]]])->assertSessionHasNoErrors();
        $this->issue('return', 1, 'none', '2026-10-20');
        $invoice = Invoice::where('kind', 'invoice')->firstOrFail();

        $build = fn (ReportType $t) => app(ReportRepository::class)->build($t, CarbonImmutable::parse('2026-10-01'), []);
        $sales = $build(ReportType::Sales);
        $this->assertEqualsWithDelta(3, $sales['totals']['units'], 0.001);        // 4 invoiced − 1 returned, not the file's 10
        $this->assertEqualsWithDelta(1, $sales['totals']['bonus'], 0.001);
        $this->assertEqualsWithDelta((float) Invoice::sum('value'), $build(ReportType::Taxes)['totals']['value_tp'], 0.01);
        $this->assertSame($invoice->number, $build(ReportType::Bonus)['rows'][0]['invoice']);
        $this->assertEqualsWithDelta(10, $build(ReportType::Customers)['totals']['units'], 0.001);   // the file, to verify

        $this->get('/reports/sales?period=2026-10')->assertOk()->assertSee('from issued invoices');
        // Customer-wise is also a report tab again, beside By medical rep; the older address still goes to Distributor customers.
        $this->get('/reports/customers?period=2026-10')->assertOk()->assertSee('ZAMAN MEDICAL STORE')->assertSee('for checking only');
        $this->get('/customer-wise?period=2026-10')->assertRedirect('/customers?period=2026-10');
        $this->get('/customers?period=2026-10')->assertOk()->assertSee('ZAMAN MEDICAL STORE')->assertSee('Sales at trade price')->assertSee('for checking only');
        $this->get('/customers?period=2026-10&product='.$this->gyn)->assertOk()->assertSee('ZAMAN MEDICAL STORE')->assertSee('Remove filter Product', false);
        $this->get('/customers/export?period=2026-10')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->get('/dashboard?period=2026-10')->assertOk()->assertSee('Direct invoices + distributor files, at net trade price');
    }

    public function test_customer_wise_is_a_report_tab_and_by_medical_rep_points_to_distributor_sales(): void
    {
        $rep = MedicalRep::orderBy('id')->firstOrFail();
        $this->confirmFileSellingTo($rep->id);

        $this->get('/reports/customers?period=2026-10&rep='.$rep->id)->assertOk()
            ->assertSee('ZAMAN MEDICAL STORE')->assertSee($rep->name)->assertSee('never change stock, the ledger or incentive');
        $this->get('/reports/incentive?period=2026-10')->assertOk()
            ->assertSee('Distributor customer sales are not in this report')
            ->assertSee(e(route('reports.performance', ['period' => '2026-10', 'range' => 'month'])), false)
            ->assertSee(route('reports.show', ['type' => 'customers', 'period' => '2026-10']), false);

        // The files' data needs the imports permission: no tab, no link, no report.
        $role = Role::create(['name' => 'Reports only']);
        $role->permissionRows()->create(['permission' => 'dashboard.view']);
        $this->actingAs(User::factory()->withRole($role)->create());
        $this->get('/reports/incentive?period=2026-10')->assertOk()->assertSee('Rep performance')
            ->assertDontSee(route('reports.show', ['type' => 'customers', 'period' => '2026-10']), false);
        $this->get('/reports/customers?period=2026-10')->assertForbidden();
    }

    public function test_the_sales_overview_puts_our_invoices_next_to_what_distributors_sold_on(): void
    {
        $this->confirmFileSellingTo(MedicalRep::orderBy('id')->value('id'));   // Irfan's file: 10 + 2 GYN to Zaman, Rs 4,170
        $this->issue('invoice', 30, 'none');                                    // we invoiced Irfan 30 units
        $customer = Customer::where('name', 'ZAMAN MEDICAL STORE')->firstOrFail();

        $overview = app(SalesOverviewRepository::class);
        $period = CarbonImmutable::parse('2026-10-01');
        $irfan = collect($overview->build('distributors', $period, [])['rows'])->firstWhere('distributor', 'Irfan Enterprises');
        $this->assertEqualsWithDelta(30, $irfan['invoiced_units'], 0.001);
        $this->assertEqualsWithDelta(10, $irfan['sold_units'], 0.001);
        $this->assertEqualsWithDelta(20, $irfan['difference'], 0.001);
        $this->assertSame(1, $irfan['customers']);

        $headline = $overview->totals($period, []);
        $this->assertEqualsWithDelta((float) Invoice::sum('value'), $headline['to_distributors'], 0.01);
        $this->assertEqualsWithDelta(4170, $headline['by_distributors'], 0.01);
        $this->assertSame([], $overview->build('direct', $period, [])['rows']);
        $this->assertSame(['distributors', 'direct'], array_keys(SalesOverviewRepository::VIEWS));   // R4a: no customers tab

        $this->get('/sales?period=2026-10')->assertOk()->assertSee('Irfan Enterprises')->assertSee('They sold on (units)');
        $other = Product::where('code', '!=', 'GYN')->firstOrFail();
        $this->get('/sales?period=2026-10&product='.$other->id)->assertOk()
            ->assertSee('Confirmed file · No matching sales')->assertSee('No confirmed file')
            ->assertViewHas('rows', function ($rows) {
                $irfan = $rows->getCollection()->firstWhere('distributor', 'Irfan Enterprises');

                return $irfan['_missing'] === 'Confirmed file · No matching sales'
                    && $irfan['sold_value'] === null && $irfan['difference'] === null;
            });
        $this->get('/customers?period=2026-10')->assertOk()->assertSee($customer->name);
        $this->get('/sales/export?period=2026-10&view=distributors')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    }

    public function test_reports_and_statements_print_every_row_on_one_page(): void
    {
        $this->confirmFileSellingTo(MedicalRep::orderBy('id')->value('id'));
        $this->get('/customers?period=2026-10&print=1&per_page=10')->assertOk()->assertSee('data-print', false)->assertSee('window.print()', false)->assertSee('ZAMAN MEDICAL STORE');
        $this->get('/reports/sales?period=2026-10')->assertOk()->assertSee('Print / PDF')->assertSee('Export to Excel');
        $this->get('/sales?period=2026-10')->assertOk()->assertSee('Print / PDF');
        $this->issue('invoice', 3, 'none');
        $this->get('/invoices?period=2026-10')->assertOk()->assertSee('Print or save', false);
    }
}
