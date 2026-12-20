<?php

namespace App\Support\Payouts;

use App\Support\Money;
use Closure;

/**
 * Spells a payout out as sums people can check, e.g. "৳50 × 2 tickets = ৳100".
 * The organizer page, the admin review and the PDF all show these same rows.
 *
 * Every formula is checked against the amount it explains. A row whose sums do
 * not reach the amount is shown without a formula, never with a wrong one.
 *
 * @phpstan-type Row array{label: string, amount: int, formulas: list<string>, note: string|null, kind: 'line'|'total'}
 */
class PayoutWorking
{
    /** @var Closure(int): string */
    private Closure $money;

    /**
     * @param  (Closure(int): string)|null  $money  how to write an amount; defaults to taka in the current language
     */
    public function __construct(?Closure $money = null)
    {
        $this->money = $money ?? fn (int $paisa) => Money::format($paisa, app()->getLocale());
    }

    /**
     * @return list<array{title: string, note: string|null, rows: list<Row>}>
     */
    public function sections(PayoutBreakdown $breakdown, bool $forOrganizer): array
    {
        return array_values(array_filter([
            $this->sales($breakdown),
            $this->buyers($breakdown),
            $this->payout($breakdown, $forOrganizer),
        ]));
    }

    /**
     * @return array{title: string, note: string|null, rows: list<Row>}
     */
    private function sales(PayoutBreakdown $breakdown): array
    {
        $rows = array_map(fn (array $line) => $this->row(
            $line['name'],
            $line['total'],
            [[
                $this->perTicket($line['discount'] > 0 ? "({$this->money($line['unit_price'])} − {$this->money($line['discount'])})" : $this->money($line['unit_price']), $line['quantity']),
                ($line['unit_price'] - $line['discount']) * $line['quantity'],
            ]],
            $line['discount'] > 0 ? __(':amount off with a promo code', ['amount' => $this->money($line['discount'])]) : null,
        ), $breakdown->lines);

        $rows[] = $this->total(__('Ticket sales'), array_column($breakdown->lines, 'total'), $breakdown->sales);

        return ['title' => __('Tickets sold'), 'note' => null, 'rows' => $rows];
    }

    /**
     * What buyers paid on top of the tickets. Null when the organizer bears all fees.
     *
     * @return array{title: string, note: string|null, rows: list<Row>}|null
     */
    private function buyers(PayoutBreakdown $breakdown): ?array
    {
        $service = $breakdown->serviceCharge - $breakdown->absorbedServiceCharge;
        $gateway = $breakdown->gatewayFee - $breakdown->absorbedGatewayFee;

        if ($service === 0 && $gateway === 0) {
            return null;
        }

        return [
            'title' => __('What buyers paid'),
            'note' => __('Buyers pay these fees on top of the ticket price. They are not taken from the organizer.'),
            'rows' => [
                $this->row(__('Ticket sales'), $breakdown->sales),
                ...$service === 0 ? [] : [$this->row(__('Service charge'), $service, $this->serviceSteps($breakdown, absorbed: false))],
                ...$gateway === 0 ? [] : [$this->row(__('Gateway fee'), $gateway, $this->gatewaySteps($breakdown, absorbed: false))],
                $this->total(__('Buyers paid'), array_values(array_filter([$breakdown->sales, $service, $gateway])), $breakdown->collected),
            ],
        ];
    }

    /**
     * @return array{title: string, note: string|null, rows: list<Row>}
     */
    private function payout(PayoutBreakdown $breakdown, bool $forOrganizer): array
    {
        $rows = [
            $this->row(__('Ticket sales'), $breakdown->sales),
            $this->row(__('Service charge'), -$breakdown->absorbedServiceCharge, $this->serviceSteps($breakdown, absorbed: true), __('Paid by the organizer for this event')),
            $this->row(__('Gateway fee'), -$breakdown->absorbedGatewayFee, $this->gatewaySteps($breakdown, absorbed: true), __('Paid by the organizer for this event')),
            $this->row(__('VAT on platform services'), -$breakdown->vat, $this->vatSteps($breakdown), __('Government VAT, charged on our service charge only, not on ticket sales')),
            $this->row(__('SMS and add-ons'), -$breakdown->addons),
            $this->row(__('Refunds'), -$breakdown->refunds, note: __('Given back to buyers')),
            $this->row(__('Adjustments'), $breakdown->adjustments, note: __('Corrections made by our finance team')),
            $this->row(__('Balance carried over'), $breakdown->carriedOver, note: __('Adjustments and refunds from outside this event')),
        ];
        $rows = array_values(array_filter($rows, fn (array $row, int $index) => $index === 0 || $row['amount'] !== 0, ARRAY_FILTER_USE_BOTH));
        $rows[] = $this->total($forOrganizer ? __('You receive') : __('To pay the organizer'), array_column($rows, 'amount'), $breakdown->payable());

        return ['title' => $forOrganizer ? __('Your payout') : __('Payout'), 'note' => null, 'rows' => $rows];
    }

    /**
     * @return list<array{string, int}>
     */
    private function serviceSteps(PayoutBreakdown $breakdown, bool $absorbed): array
    {
        $lines = collect($breakdown->feeLines)->where('absorbed', $absorbed);

        $charges = $lines->where('service', '>', 0)->groupBy('service')->map(fn ($group, int $each) => [
            $this->perTicket($this->money($each), $group->sum('quantity')), $each * $group->sum('quantity'),
        ]);
        $rounding = $lines->sum(fn (array $line) => $line['rounding'] * $line['quantity']);

        return [...$charges->values()->all(), ...$rounding === 0 ? [] : [[__('Rounding ticket prices up to whole taka'), $rounding]]];
    }

    /**
     * @return list<array{string, int}>
     */
    private function gatewaySteps(PayoutBreakdown $breakdown, bool $absorbed): array
    {
        return collect($breakdown->feeLines)
            ->where('absorbed', $absorbed)
            ->where('gateway', '>', 0)
            ->groupBy(fn (array $line) => "{$line['price']}:{$line['gateway']}:{$line['gateway_bps']}")
            ->map(function ($group) {
                $line = $group->first();
                $each = $line['gateway_bps'] === null
                    ? $this->money($line['gateway'])
                    : __(':amount (:rate of :price)', ['amount' => $this->money($line['gateway']), 'rate' => $this->rate($line['gateway_bps']), 'price' => $this->money($line['price'])]);

                return [$this->perTicket($each, $group->sum('quantity')), $line['gateway'] * $group->sum('quantity')];
            })
            ->values()
            ->all();
    }

    /**
     * VAT is rounded to the paisa on every order, so the sum over all orders can
     * differ by a few paisa; that difference gets its own step.
     *
     * @return list<array{string, int}>
     */
    private function vatSteps(PayoutBreakdown $breakdown): array
    {
        $steps = [];
        $rounding = 0;

        foreach ($breakdown->vatLines as $line) {
            $steps[] = [__(':amount service charge × :rate', ['amount' => $this->money($line['base']), 'rate' => $this->rate($line['bps'])]), $line['exact']];
            $rounding += $line['amount'] - $line['exact'];
        }

        if ($rounding !== 0) {
            $steps[] = [__('Rounding on each order'), $rounding];
        }

        $onAddons = $breakdown->vat - array_sum(array_column($breakdown->vatLines, 'amount'));

        if ($onAddons > 0 && $breakdown->addons > 0) {
            $steps[] = [__('VAT on SMS and add-ons'), $onAddons];
        }

        return $steps;
    }

    /**
     * Show the calculation only when its steps add up to the displayed amount. Deductions
     * use the absolute value because the row already carries the sign.
     *
     * @param  list<array{string, int}>  $steps  what is calculated, and its result
     * @return Row
     */
    private function row(string $label, int $amount, array $steps = [], ?string $note = null): array
    {
        $explains = array_sum(array_column($steps, 1)) === abs($amount);

        return [
            'label' => $label,
            'amount' => $amount,
            'formulas' => $explains ? array_map(fn (array $step) => "{$step[0]} = {$this->money($step[1])}", $steps) : [],
            'note' => $note,
            'kind' => 'line',
        ];
    }

    /**
     * @param  list<int>  $parts
     * @return Row
     */
    private function total(string $label, array $parts, int $amount): array
    {
        $sum = '';

        foreach ($parts as $index => $part) {
            $sign = $part < 0 ? '−' : '+';
            $sum .= ($index === 0 ? ($part < 0 ? '−' : '') : " {$sign} ").$this->money(abs($part));
        }

        return [
            'label' => $label,
            'amount' => $amount,
            'formulas' => count($parts) > 1 && array_sum($parts) === $amount ? ["{$sum} = {$this->money($amount)}"] : [],
            'note' => null,
            'kind' => 'total',
        ];
    }

    private function perTicket(string $each, int $quantity): string
    {
        return trans_choice(':each × :count ticket|:each × :count tickets', $quantity, ['each' => $each, 'count' => $this->digits((string) $quantity)]);
    }

    private function rate(int $bps): string
    {
        return $this->digits(rtrim(rtrim(number_format($bps / 100, 2, '.', ''), '0'), '.')).'%';
    }

    private function money(int $paisa): string
    {
        return ($this->money)($paisa);
    }

    private function digits(string $value): string
    {
        return app()->getLocale() === 'bn' ? Money::toBanglaDigits($value) : $value;
    }
}
