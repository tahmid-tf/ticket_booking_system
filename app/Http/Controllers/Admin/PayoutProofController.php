<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payout;
use App\Support\Payouts\EventPayouts;
use App\Support\Payouts\SettlementStatement;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Payout paperwork for finance staff: the calculation, the transaction copy and the statement.
 */
class PayoutProofController extends Controller
{
    public function __invoke(Request $request, Payout $payout): Response
    {
        $this->authorizeFinance($request);
        abort_if(($proof = $payout->proof()) === null, 404);

        return $proof->toInlineResponse($request);
    }

    public function calculation(Request $request, string $event, SettlementStatement $statement): Response
    {
        $this->authorizeFinance($request);

        return $statement->downloadCalculation(EventPayouts::events()->where('ulid', $event)->firstOrFail());
    }

    public function statement(Request $request, Payout $payout, SettlementStatement $statement): Response
    {
        $this->authorizeFinance($request);
        abort_if($payout->settlement === null, 404);

        return $statement->download($payout->settlement);
    }

    private function authorizeFinance(Request $request): void
    {
        abort_unless($request->user()->hasAnyRole(EventPayouts::FINANCE_ROLES), 403);
    }
}
