<?php

namespace App\Http\Controllers;

use App\Enums\TicketStatus;
use App\Http\Resources\TicketPassResource;
use App\Models\Order;
use App\Models\Ticket;
use App\Support\PhoneNumber;
use App\Support\Tickets\TicketLinks;
use App\Support\Tickets\TicketPdf;
use App\Support\Tickets\TicketWallet;
use App\Support\Tickets\Wallet\AppleWalletPass;
use App\Support\Tickets\Wallet\GoogleWalletPass;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * My Tickets (tickets held by this browser's verified phones) and the public
 * ticket links sent by SMS and email.
 */
class TicketController extends Controller
{
    /**
     * Organizers manage tickets from their dashboard, so My tickets sends them there.
     */
    public function index(Request $request): Response|RedirectResponse
    {
        if ($request->user()?->organizations()->exists()) {
            return redirect()->route('organizer.dashboard');
        }

        $tickets = TicketWallet::query($request)
            ->with(TicketPassResource::relations())
            ->get()
            ->sortBy(fn (Ticket $ticket) => $ticket->event->starts_at)
            ->values();

        return Inertia::render('tickets/index', [
            'tickets' => TicketPassResource::collection($tickets)->resolve(),
            'phones' => array_map(fn (string $phone) => PhoneNumber::mask($phone), TicketWallet::phones($request)),
            'lookupPhone' => $request->session()->get('tickets.lookup_phone'),
        ]);
    }

    public function show(Ticket $ticket, string $token): Response
    {
        abort_unless(TicketLinks::valid($ticket->ulid, $token), 404);
        $ticket->load(TicketPassResource::relations());

        return $this->linkPage(collect([$ticket]), $ticket->order->reference, TicketLinks::ticketPdf($ticket));
    }

    public function pdf(Ticket $ticket, string $token): HttpResponse
    {
        abort_unless(TicketLinks::valid($ticket->ulid, $token), 404);

        return $this->pdfResponse(collect([$ticket]), $ticket->order->reference);
    }

    public function order(Order $order, string $token): Response
    {
        abort_unless(TicketLinks::valid($order->ulid, $token), 404);
        $tickets = $this->orderTickets($order);
        abort_if($tickets->isEmpty(), 404);

        return $this->linkPage($tickets, $order->reference, TicketLinks::orderPdf($order));
    }

    public function orderPdf(Order $order, string $token): HttpResponse
    {
        abort_unless(TicketLinks::valid($order->ulid, $token), 404);
        $tickets = $this->orderTickets($order);
        abort_if($tickets->isEmpty(), 404);

        return $this->pdfResponse($tickets, $order->reference);
    }

    public function appleWallet(Ticket $ticket, string $token, AppleWalletPass $pass): HttpResponse
    {
        abort_unless(TicketLinks::valid($ticket->ulid, $token) && $pass->enabled() && $this->walletAllowed($ticket), 404);

        return response($pass->build($ticket), 200, [
            'Content-Type' => 'application/vnd.apple.pkpass',
            'Content-Disposition' => 'attachment; filename="ticket-'.$ticket->short_code.'.pkpass"',
        ]);
    }

    public function googleWallet(Ticket $ticket, string $token, GoogleWalletPass $pass): RedirectResponse
    {
        abort_unless(TicketLinks::valid($ticket->ulid, $token) && $pass->enabled() && $this->walletAllowed($ticket), 404);

        return redirect()->away($pass->saveUrl($ticket));
    }

    /**
     * @param  Collection<int, Ticket>  $tickets
     */
    private function linkPage($tickets, string $reference, string $pdfUrl): Response
    {
        return Inertia::render('tickets/show', [
            'tickets' => TicketPassResource::collection($tickets)->resolve(),
            'reference' => $reference,
            'pdfUrl' => $pdfUrl,
        ]);
    }

    /**
     * @param  Collection<int, Ticket>  $tickets
     */
    private function pdfResponse($tickets, string $reference): HttpResponse
    {
        return response(TicketPdf::render($tickets), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.TicketPdf::filename($reference).'"',
        ]);
    }

    /**
     * The buyer's own tickets from an order (not ones transferred to others).
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Ticket>
     */
    private function orderTickets(Order $order)
    {
        return $order->tickets()
            ->whereIn('status', [TicketStatus::Valid, TicketStatus::Used])
            ->where('holder_phone', $order->buyer_phone)
            ->with(TicketPassResource::relations())
            ->orderBy('id')
            ->get();
    }

    /**
     * For wallet eligibility, a used ticket still counts as live. Voided and
     * transferred tickets no longer qualify for a pass.
     */
    private function isLive(Ticket $ticket): bool
    {
        return in_array($ticket->status, [TicketStatus::Valid, TicketStatus::Used], true);
    }

    /**
     * Wallet passes carry a fixed code, so they are off for rotating-code events.
     */
    private function walletAllowed(Ticket $ticket): bool
    {
        return $this->isLive($ticket) && ! $ticket->event->rotating_qr;
    }
}
