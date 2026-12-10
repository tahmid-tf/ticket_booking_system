<?php

namespace App\Support\Payouts;

use App\Enums\PayoutStatus;
use App\Enums\SettlementStatus;
use App\Models\Payout;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A CSV of payouts ready to send, for the bank's bulk transfer upload or the
 * bKash disbursement sheet. Exported payouts move to Processing so the next
 * export does not include them again.
 */
class PayoutTransferExport
{
    public const HEADERS = ['payout_id', 'organizer', 'method', 'account_name', 'bank', 'branch', 'account_number', 'routing_number', 'wallet_number', 'amount_taka'];

    /**
     * Pending payouts that may be sent: organizer requests, or settlements finance approved.
     *
     * @return Builder<Payout>
     */
    public function ready(): Builder
    {
        return Payout::where('status', PayoutStatus::Pending)
            ->where(fn (Builder $query) => $query->whereNull('settlement_id')->orWhereHas('settlement', fn (Builder $settlement) => $settlement->where('status', SettlementStatus::Approved)))
            ->whereHas('account', fn (Builder $account) => $account->whereNotNull('verified_at'));
    }

    /**
     * Build the CSV and mark the payouts as processing. Returns null when nothing is ready.
     */
    public function export(User $staff): ?string
    {
        return DB::transaction(function () use ($staff) {
            /** @var Collection<int, Payout> $payouts */
            $payouts = $this->ready()->with(['organization:id,name', 'account'])->lockForUpdate()->orderBy('id')->get();

            if ($payouts->isEmpty()) {
                return null;
            }

            $handle = fopen('php://temp', 'r+');
            fputcsv($handle, self::HEADERS);

            foreach ($payouts as $payout) {
                $details = $payout->account->details ?? [];
                fputcsv($handle, array_map(self::safeCell(...), [
                    $payout->ulid,
                    $payout->organization->name,
                    $payout->account->type->value,
                    $payout->account->account_name,
                    $details['bank_name'] ?? '',
                    $details['branch'] ?? '',
                    $details['account_number'] ?? '',
                    $details['routing_number'] ?? '',
                    $details['wallet_number'] ?? '',
                    number_format($payout->amount / 100, 2, '.', ''),
                ]));
            }

            rewind($handle);
            $csv = stream_get_contents($handle);
            fclose($handle);

            Payout::whereKey($payouts->modelKeys())->update(['status' => PayoutStatus::Processing, 'processed_by' => $staff->id]);

            activity('payouts')->causedBy($staff)->withProperties([
                'payout_ids' => $payouts->modelKeys(),
                'total' => $payouts->sum('amount'),
            ])->log('payouts_exported');

            return "\u{FEFF}".$csv;
        });
    }

    /**
     * Stop spreadsheet apps from running a cell as a formula.
     */
    private static function safeCell(string $value): string
    {
        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
