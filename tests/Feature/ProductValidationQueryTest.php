<?php

namespace Tests\Feature;

use App\Modules\Billing\Http\Requests\IssueInvoiceRequest;
use App\Modules\Billing\Http\Requests\TransferOutRequest;
use App\Modules\Catalog\Models\Product;
use App\Modules\Imports\Http\Requests\LinkProductNameRequest;
use App\Modules\Sales\Http\Requests\DistributorOpeningRequest;
use App\Modules\Sales\Http\Requests\StoreStockReceiptRequest;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class ProductValidationQueryTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_form_checks_products_once_and_reports_the_original_row(): void
    {
        $this->seed(DatabaseSeeder::class);
        $ids = Product::take(10)->pluck('id')->map(fn ($id) => (string) $id);
        $this->assertCount(10, $ids);
        foreach ([new IssueInvoiceRequest, new TransferOutRequest, new StoreStockReceiptRequest, new DistributorOpeningRequest, new LinkProductNameRequest] as $request) {
            $list = match (true) {
                $request instanceof DistributorOpeningRequest => 'entries',
                $request instanceof LinkProductNameRequest => 'links',
                default => 'lines',
            };
            $field = $list === 'entries' ? 'product' : 'product_id';
            $key = "$list.*.$field";
            $rows = $ids->map(fn ($id) => [$field => $id])->all();
            $rows[13] = [$field => 9999999];
            $rows[16] = [$field => null];
            $rows[18] = [$field => $ids->first()];
            $rows[19] = [$field => 'not-an-id'];
            $check = Validator::make([$list => $rows], [$key => $request->rules()[$key]], $request->messages());

            DB::flushQueryLog();
            DB::enableQueryLog();
            try {
                $errors = $check->errors();
                $this->assertCount(1, DB::getQueryLog(), $request::class);
            } finally {
                DB::disableQueryLog();
            }
            $this->assertFalse($errors->has("$list.3.$field"));
            $this->assertTrue($errors->has("$list.13.$field"));
            $this->assertTrue($errors->has("$list.19.$field"));
            $this->assertSame(! ($request instanceof StoreStockReceiptRequest || $request instanceof LinkProductNameRequest), $errors->has("$list.16.$field"));
            $this->assertSame($list === 'entries', $errors->has("$list.18.$field"));
            if ($request instanceof IssueInvoiceRequest) {
                $this->assertSame('Line 14: choose a product from the list.', $errors->first('lines.13.product_id'));
            }
        }
    }
}
