<?php

namespace App\Modules\Ledger\Actions;

use App\Modules\Ledger\Support\Account;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;
use App\Support\Csv;
use Illuminate\Http\UploadedFile;

/**
 * Go-live balances from a CSV: what each distributor and direct customer owed on day one
 * (negative = paid in advance). A blank balance leaves that account as it is; any bad row rejects
 * the whole file. The opening balance is the start of every month's ledger, so no month may be closed.
 */
class SetOpeningBalances extends Action
{
    /** @return array{changed: int, total: float} */
    public function handle(UploadedFile $file): array
    {
        MonthLock::assertOpenFrom('2000-01-01', 'opening balances');

        $rows = Csv::read($file, ['account' => ['account', 'key'], 'name' => ['name', 'account_name'], 'balance' => ['opening_balance', 'balance', 'opening']], '“account, name, opening_balance”');
        $accounts = Account::all(null)->keyBy(fn (Account $a) => $a->key());
        $byName = $accounts->groupBy(fn (Account $a) => mb_strtolower($a->name()));

        $set = $errors = [];
        foreach ($rows as ['row' => $row, 'values' => $v]) {
            if ($v['balance'] === '') {
                continue;
            }
            $account = $v['account'] !== '' ? $accounts->get($v['account']) : (($byName->get(mb_strtolower($v['name']))?->count() === 1) ? $byName->get(mb_strtolower($v['name']))->first() : null);
            $amount = Csv::number($v['balance']);

            match (true) {
                $account === null => $errors[] = "Row {$row}: no distributor or direct customer “".($v['account'] ?: $v['name'])."”.",
                $amount === null => $errors[] = "Row {$row}: opening balance “{$v['balance']}” is not a number.",
                abs($amount) > 999_999_999 => $errors[] = "Row {$row}: opening balance is too large.",
                isset($set[$account->key()]) => $errors[] = "Row {$row}: {$account->name()} appears twice.",
                default => $set[$account->key()] = [$account, round($amount, 2)],
            };
        }
        Csv::failIf($errors);

        $changed = 0;
        $this->transaction(function () use ($set, &$changed) {
            foreach ($set as [$account, $amount]) {
                $model = $account->customer ?? $account->distributor;
                if (abs((float) $model->opening_balance - $amount) > 0.004) {
                    $model->update(['opening_balance' => $amount]);
                    $changed++;
                }
            }
        });
        Account::forget();

        $total = round(array_sum(array_map(fn ($s) => $s[1], $set)), 2);
        if ($changed) {
            $this->log('Set opening balances', $changed.' '.str('account')->plural($changed).' changed; the file’s balances total '.fmt_rs($total).'.');
        }

        return ['changed' => $changed, 'total' => $total];
    }
}
