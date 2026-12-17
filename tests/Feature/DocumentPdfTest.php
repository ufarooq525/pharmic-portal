<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Sales\Enums\ReportType;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DocumentPdfTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_authenticated_users_can_export_documents(): void
    {
        $this->get('/reports/summary/export?format=pdf')->assertRedirect();
        $this->get('/ledger/statement/export?format=pdf')->assertRedirect();
    }

    public function test_share_controls_export_real_pdf_files_and_keep_csv(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-11-25 10:00:00');
        $this->actingAs(User::whereHas('role', fn ($q) => $q->where('is_owner', true))->firstOrFail());
        $account = 'd:'.Distributor::where('name', 'Hamdan Enterprises')->value('id');
        $this->post('/invoices', ['account' => $account, 'kind' => 'invoice', 'issued_on' => '2026-11-04', 'medical_rep' => 'none', 'action' => 'issue',
            'lines' => [['product_id' => Product::where('code', 'GYN')->value('id'), 'units' => 3, 'bonus' => 0]]])->assertSessionHasNoErrors();
        $invoice = route('invoices.print', Invoice::firstOrFail());
        $this->get($invoice)->assertOk()->assertSee('Share PDF via WhatsApp');
        $this->get('/reports/summary')->assertOk()->assertSee('Download PDF');
        $this->get('/reports/summary/export')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $urls = [$invoice, '/sales/distributor-stock', '/ledger/direct', '/ledger/statement/export?account='.$account, '/reports/performance/export', '/payroll/pack-preview/export', '/payroll/'.MedicalRep::firstOrFail()->id.'/payslip'];
        foreach (ReportType::groups() as $reports) {
            foreach ($reports as $report) {
                $urls[] = '/reports/'.$report->value.'/export';
            }
        }
        foreach ($urls as $url) {
            $response = $this->get(url()->query($url, ['format' => 'pdf', 'period' => '2026-11']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $this->assertStringStartsWith('%PDF-', $response->streamedContent(), $url);
        }
    }
}
