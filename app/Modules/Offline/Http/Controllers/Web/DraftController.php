<?php

namespace App\Modules\Offline\Http\Controllers\Web;

use App\Modules\Billing\Http\Requests\IssueInvoiceRequest;
use App\Modules\Ledger\Http\Requests\StorePaymentRequest;
use App\Modules\Offline\Actions\SubmitDraft;
use App\Modules\Sales\Exceptions\MonthClosedException;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DraftController
{
    public function __construct(private readonly SubmitDraft $submit) {}

    public function status(Request $request, string $draft): JsonResponse
    {
        return response()->json($this->submit->status($request, $draft));
    }

    public function invoice(IssueInvoiceRequest $request, string $draft, string $step): JsonResponse
    {
        return $this->process($request, $draft, $step);
    }

    public function payment(StorePaymentRequest $request, string $draft, string $step): JsonResponse
    {
        return $this->process($request, $draft, $step);
    }

    private function process(IssueInvoiceRequest|StorePaymentRequest $request, string $draft, string $step): JsonResponse
    {
        try {
            return response()->json($this->submit->handle($request, $draft, $step));
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], $e instanceof MonthClosedException ? 423 : 422);
        }
    }
}
