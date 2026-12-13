<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Billing\Actions\CancelInvoice;
use App\Modules\Billing\Actions\IssueInvoice;
use App\Modules\Billing\Actions\IssueTransferOut;
use App\Modules\Billing\Enums\InvoiceKind;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Actions\AssignCustomerRep;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Imports\Actions\ConfirmImport;
use App\Modules\Imports\Enums\ImportStatus;
use App\Modules\Imports\Models\Import;
use App\Modules\Ledger\Actions\RecordPayment;
use App\Modules\Ledger\Support\Account;
use App\Modules\Sales\Actions\PostStockReceipt;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Demo data for local work, screenshots and UI checks (never for production): a November 2026 like the
 * live one, made through the app's own actions so every figure is consistent.
 *
 *   php artisan migrate:fresh --seed && php artisan db:seed --class=DemoSeeder
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $owner = User::whereHas('role', fn ($q) => $q->where('is_owner', true))->firstOrFail();
        auth()->login($owner);
        $p = Product::pluck('id', 'code');
        $reps = MedicalRep::orderBy('id')->pluck('id')->all();

        // Customer-wise files for three distributors (statistics only).
        foreach ([['Hamdan Enterprises', 'MARDAN', 0], ['Monal Enterprises', 'BATKHELA', 3], ['Umar Drug Agencies', 'PESHAWAR', 6]] as [$name, $area, $seed]) {
            $d = Distributor::where('name', $name)->firstOrFail();
            $import = Import::create([
                'distributor_id' => $d->id, 'period' => '2026-11-01', 'status' => ImportStatus::NeedsReview, 'layout' => 'lineitem',
                'original_name' => 'CUSTOMER WISE NOV.PDF', 'file_path' => 'imports/2026-11/demo-'.$d->id.'.pdf', 'distributor_in_file' => strtoupper($name),
                'period_from' => '2026-11-01', 'period_to' => '2026-11-30', 'file_units' => 0, 'file_value' => 0, 'parsed_units' => 0, 'parsed_value' => 0,
                'checks' => [['key' => 'totals', 'ok' => true, 'message' => 'Units and value match the grand total printed in the file.']],
                'customers' => [], 'uploaded_by' => $owner->id,
            ]);
            $units = $value = 0;
            $customers = [];
            foreach (range(1, 8) as $i) {
                $code = (string) (100 + $seed * 10 + $i);
                [$product, $tp] = [['GYN', 417], ['FEM', 417], ['PRO', 1190], ['BIO', 935]][($i + $seed) % 4];
                $u = 10 * (1 + ($i + $seed) % 4);
                $import->rows()->create(['customer_code' => $code, 'customer_name' => ['AL SHIFA', 'MADINA', 'KHYBER', 'CITY', 'ZAM ZAM', 'NEW LIFE', 'HAYAT', 'REHMAN'][$i - 1].' MEDICAL STORE '.$area,
                    'area' => $area, 'trade_price' => $tp, 'product_name' => $product, 'product_id' => $p[$product] ?? $p->first(), 'units' => $u, 'bonus' => intdiv($u, 10) * 2, 'value' => $u * $tp]);
                $units += $u;
                $value += $u * $tp;
                // The file's customer list, as the parser writes it; confirming registers these customers.
                $customers[] = ['code' => $code, 'name' => ['AL SHIFA', 'MADINA', 'KHYBER', 'CITY', 'ZAM ZAM', 'NEW LIFE', 'HAYAT', 'REHMAN'][$i - 1].' MEDICAL STORE '.$area,
                    'area' => $area, 'file_units' => $u, 'file_bonus' => intdiv($u, 10) * 2, 'file_value' => $u * $tp];
            }
            $import->update(['customers' => $customers, 'file_units' => $units, 'file_value' => $value, 'parsed_units' => $units, 'parsed_value' => $value]);
            app(ConfirmImport::class)->handle($import->fresh(), $owner);
        }

        // MRs for some of those customers; the rest still need one.
        Customer::where('distributor_id', '!=', Distributor::where('is_direct', true)->value('id'))->orderBy('id')->take(9)->get()->each(fn ($c, $i) => app(AssignCustomerRep::class)->handle($c, $reps[$i % count($reps)]));

        // A delivery of stock.
        app(PostStockReceipt::class)->handle(['received_on' => '2026-11-04', 'reference' => 'GRN-1104', 'supplier' => 'Factory', 'note' => null],
            [['product_id' => $p['GYN'], 'units' => 500, 'unit_cost' => null], ['product_id' => $p['FEM'], 'units' => 300, 'unit_cost' => null]], $owner);

        // Invoices: every distributor, one direct customer, bonus, a priced bonus, a bonus item, a return and a cancellation.
        $issue = app(IssueInvoice::class);
        $direct = app(\App\Modules\Distribution\Actions\SaveDirectCustomer::class)->handle(['name' => 'Al Shifa Pharmacy', 'area' => 'Peshawar', 'phone' => null, 'code' => null], $reps[0]);

        $n = 0;
        foreach (Distributor::where('is_direct', false)->orderBy('name')->get() as $d) {
            foreach ([5, 18] as $k => $day) {
                $lines = [['product_id' => $p['GYN'], 'units' => 40 + 10 * $k, 'bonus' => 8], ['product_id' => $p['PRO'], 'units' => 20, 'bonus' => 4]];
                if ($n === 1) $lines[] = ['product_id' => $p['FEM'], 'units' => 0, 'bonus' => 5];
                if ($n === 2) $lines[0]['bonus_price'] = 100;
                $issue->handle(Account::fromKey('d:'.$d->id, null), CarbonImmutable::parse("2026-11-$day"), InvoiceKind::Invoice, $lines, $owner,
                    ['reference' => 'DEMO', 'medical_rep_id' => $reps[$n % count($reps)]]);
                $n++;
            }
        }
        $issue->handle(Account::fromKey('c:'.$direct->id, null), CarbonImmutable::parse('2026-11-09'), InvoiceKind::Invoice, [['product_id' => $p['FEM'], 'units' => 20, 'bonus' => 4]], $owner, ['reference' => 'DEMO']);
        $hamdan = 'd:'.Distributor::where('name', 'Hamdan Enterprises')->value('id');
        $issue->handle(Account::fromKey($hamdan, null), CarbonImmutable::parse('2026-11-22'), InvoiceKind::ReturnInvoice, [['product_id' => $p['GYN'], 'units' => 5]], $owner, ['reference' => 'DEMO', 'medical_rep_id' => $reps[1]]);
        $wrong = $issue->handle(Account::fromKey($hamdan, null), CarbonImmutable::parse('2026-11-23'), InvoiceKind::Invoice, [['product_id' => $p['BIO'], 'units' => 10]], $owner, ['reference' => 'DEMO', 'medical_rep_id' => null]);
        app(CancelInvoice::class)->handle($wrong, 'Wrong distributor', $owner);
        app(IssueTransferOut::class)->handle(CarbonImmutable::parse('2026-11-25'), [['product_id' => $p['GYN'], 'units' => 6]], 'Expired batch 2410', $owner);

        // Payments and a claim.
        $pay = app(RecordPayment::class);
        $pay->handle(Account::fromKey($hamdan, null), ['type' => 'payment', 'paid_on' => '2026-11-20', 'amount' => 50000, 'method' => 'bank', 'reference' => 'TRX-2011', 'note' => 'Payment against Oct-26 sale'], $owner);
        $pay->handle(Account::fromKey($hamdan, null), ['type' => 'discount_claim', 'paid_on' => '2026-11-28', 'amount' => 1650, 'method' => null, 'reference' => null, 'note' => 'Discount claim for Oct-26'], $owner);
        $pay->handle(Account::fromKey('d:'.Distributor::where('name', 'Monal Enterprises')->value('id'), null), ['type' => 'payment', 'paid_on' => '2026-11-26', 'amount' => 30000, 'method' => 'cheque', 'reference' => 'CHQ 4471', 'note' => null], $owner);
    }
}
