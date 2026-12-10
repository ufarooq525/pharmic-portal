<?php

namespace App\Modules\Billing\Enums;

use App\Support\Enums\HasOptions;

/**
 * The documents that move stock: the invoice for what was sold, the return invoice for what came back
 * (lines with negative units), the transfer out that writes off unusable stock (expired, very old,
 * damaged; no account, no ledger, no tax), and the credit note that cancels any of them.
 */
enum InvoiceKind: string
{
    use HasOptions;

    case Invoice = 'invoice';
    case ReturnInvoice = 'return';
    case CreditNote = 'credit_note';
    case TransferOut = 'transfer_out';

    public function label(): string
    {
        return match ($this) {
            self::Invoice => 'Invoice',
            self::ReturnInvoice => 'Return invoice',
            self::CreditNote => 'Credit note',
            self::TransferOut => 'Transfer out',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Invoice => 'ok',
            self::ReturnInvoice => 'warn',
            self::CreditNote => 'info',
            self::TransferOut => 'mute',
        };
    }

    /** Number prefix: INV-2610-0001, RET-2610-0001, CN-2610-0001, TO-2610-0001. */
    public function prefix(): string
    {
        return match ($this) {
            self::Invoice => 'INV',
            self::ReturnInvoice => 'RET',
            self::CreditNote => 'CN',
            self::TransferOut => 'TO',
        };
    }

    /** A transfer out is booked to no account: it never reaches a ledger. */
    public function hasAccount(): bool
    {
        return $this !== self::TransferOut;
    }

    /** The kinds issued from confirmed sales (a credit note only cancels one of them). @return list<self> */
    public static function issuable(): array
    {
        return [self::Invoice, self::ReturnInvoice];
    }

    /** "Invoice" or "Return invoice" from the screen's ?kind=, defaulting to an invoice. */
    public static function issuableFrom(?string $value): self
    {
        $kind = self::tryFrom((string) $value);

        return in_array($kind, self::issuable(), true) ? $kind : self::Invoice;
    }
}
