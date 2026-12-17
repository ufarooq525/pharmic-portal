<?php

namespace App\Modules\Offline\Actions;

use App\Modules\Billing\Actions\IssueInvoice;
use App\Modules\Billing\Enums\InvoiceKind;
use App\Modules\Billing\Http\Requests\IssueInvoiceRequest;
use App\Modules\Ledger\Actions\RecordPayment;
use App\Modules\Ledger\Http\Requests\StorePaymentRequest;
use App\Modules\Ledger\Support\Account;
use App\Modules\Offline\Repositories\DeviceRepository;
use App\Modules\Offline\Repositories\DraftReview;
use App\Support\Actions\Action;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SubmitDraft extends Action
{
    public function __construct(private readonly DeviceRepository $devices, private readonly DraftReview $review, private readonly IssueInvoice $issue, private readonly RecordPayment $record) {}

    public function status(Request $request, string $draft): array
    {
        $device = $this->devices->approved($request);
        $saved = DB::table('offline_submissions')->where('draft_id', $draft)->where('device_id', $device->id)->first();
        if (! $saved) {
            return ['posted' => false];
        }
        abort_unless($this->devices->rights($request->user())[$saved->kind] && Account::fromKey($saved->account, $request->user()->visibleDistributorIds()), 403);

        return ['posted' => true, 'draft' => $draft, 'reference' => $saved->reference];
    }

    /** The device row serializes retries. The posted record and its acknowledgment commit together. */
    public function handle(IssueInvoiceRequest|StorePaymentRequest $request, string $draft, string $step): array
    {
        return $this->transaction(function () use ($request, $draft, $step) {
            $device = $this->devices->approved($request, true);
            $user = $request->user();
            $invoice = $request instanceof IssueInvoiceRequest;
            $kind = $invoice ? 'invoice' : 'payment';
            abort_unless($this->devices->rights($user)[$kind], 403);
            if ($invoice) {
                abort_unless($request->kind() === InvoiceKind::Invoice && ! $request->filled('corrects'), 422, 'Only new sales invoices are supported.');
                $input = [$request->invoiceDate()->toDateString(), $request->lines(), $request->details()];
            } else {
                abort_unless($request->payment()['type'] === 'payment' && in_array($request->input('allocation'), ['account', 'oldest'], true), 422, 'Choose oldest invoices first or on account.');
                $input = [$request->payment(), $request->input('allocation')];
            }
            $account = $request->account() ?? abort(403);
            $hash = hash('sha256', json_encode([$device->id, $kind, $draft, $account->key(), $input], JSON_THROW_ON_ERROR));
            $saved = DB::table('offline_submissions')->where('draft_id', $draft)->first();
            if ($saved) {
                abort_unless(hash_equals($saved->payload_hash, $hash), 409, 'This draft ID was already used. Check its status.');

                return ['posted' => true, 'draft' => $draft, 'reference' => $saved->reference];
            }

            [$review,$state] = $this->review->$kind($request);
            $slot = intdiv(now()->timestamp, 600);
            $signature = fn ($slot) => hash_hmac('sha256', json_encode([$hash, $state, $review, $slot], JSON_THROW_ON_ERROR), config('app.key'));
            if ($step === 'review') {
                return $review + ['posted' => false, 'token' => $signature($slot)];
            }
            $token = (string) $request->header('X-Offline-Review');
            abort_unless(hash_equals($signature($slot), $token) || hash_equals($signature($slot - 1), $token), 409, 'Details changed or review expired. Review the current figures again.');
            $result = $invoice
                ? $this->issue->handle($account, $request->invoiceDate(), InvoiceKind::Invoice, $request->lines(), $user, $request->details())
                : $this->record->handle($account, $request->payment(), $user, $request->safe()->only('allocation'));
            $reference = $invoice ? $result->number : 'Payment #'.$result->id;
            DB::table('offline_submissions')->insert(['draft_id' => $draft, 'device_id' => $device->id, 'kind' => $kind, 'account' => $account->key(),
                'payload_hash' => $hash, 'record_id' => $result->id, 'reference' => $reference, 'posted_at' => now()]);

            return ['posted' => true, 'draft' => $draft, 'reference' => $reference];
        });
    }
}
