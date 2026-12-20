<?php

namespace App\Http\Controllers\Organizer;

use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Models\AttendeeAnswer;
use App\Models\AttendeeMessage;
use App\Models\Event;
use App\Models\EventQuestion;
use App\Models\Organization;
use App\Models\Ticket;
use App\Support\Messaging\AttendeeMessenger;
use App\Support\Payouts\PayoutException;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Ticket holders per event: search, CSV and Excel export, and messaging.
 */
class AttendeeController extends Controller
{
    private const STATUSES = ['valid', 'used', 'void', 'transferred'];

    public function __construct(private AttendeeMessenger $messenger) {}

    public function index(Request $request): Response
    {
        $organization = $this->organization($request);
        Gate::authorize('viewSales', $organization);

        $filters = $this->filters($request);
        $events = $organization->events()->whereHas('tickets')->latest('starts_at')->get(['id', 'ulid', 'title', 'starts_at']);
        $event = $filters['event'] ? $events->firstWhere('ulid', $filters['event']) : $events->first();

        $tickets = $event
            ? $this->query($event, $filters)
                ->with(['ticketType:id,name', 'seat:id,label', 'order:id,ulid,reference'])
                ->orderBy('holder_name')
                ->orderBy('id')
                ->paginate(50)
                ->withQueryString()
                ->through(fn (Ticket $ticket) => [
                    'ulid' => $ticket->ulid,
                    'holder' => $ticket->holder_name,
                    'phone' => $ticket->holder_phone,
                    'email' => $ticket->holder_email,
                    'type' => $ticket->ticketType?->name,
                    'seat' => $ticket->seat?->label,
                    'number' => $ticket->number,
                    'status' => $ticket->status->value,
                    'checked_in_at' => $ticket->checked_in_at?->toIso8601String(),
                    'order' => $ticket->order ? ['ulid' => $ticket->order->ulid, 'reference' => $ticket->order->reference] : null,
                ])
            : null;

        return Inertia::render('organizer/attendees/index', [
            'events' => $events->map(fn (Event $option) => ['ulid' => $option->ulid, 'title' => $option->title, 'starts_at' => $option->starts_at?->toIso8601String()]),
            'event' => $event ? ['ulid' => $event->ulid, 'title' => $event->title] : null,
            'filters' => ['search' => $filters['search'], 'status' => $filters['status'], 'event' => $event?->ulid ?? ''],
            'tickets' => $tickets,
            'checkIns' => $event ? $this->checkIns($event) : null,
            'canMessage' => $event !== null && $request->user()->can('messageAttendees', $organization),
            'messages' => $event ? AttendeeMessage::where('event_id', $event->id)->with('user:id,name')->latest('id')->limit(10)->get()->map(fn (AttendeeMessage $message) => [
                'ulid' => $message->ulid,
                'channel' => $message->channel,
                'subject' => $message->subject,
                'body' => Str::limit($message->body, 120),
                'recipients' => $message->recipients,
                'sent' => $message->sent,
                'failed' => $message->failed,
                'cost' => $message->cost + $message->vat,
                'status' => $message->status->value,
                'by' => $message->user?->name,
                'created_at' => $message->created_at->toIso8601String(),
            ]) : [],
        ]);
    }

    /**
     * How many of the event's usable tickets are inside and how many are still to come.
     *
     * @return array{checked_in: int, not_checked_in: int}
     */
    private function checkIns(Event $event): array
    {
        $counts = Ticket::where('event_id', $event->id)->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return ['checked_in' => (int) ($counts[TicketStatus::Used->value] ?? 0), 'not_checked_in' => (int) ($counts[TicketStatus::Valid->value] ?? 0)];
    }

    public function export(Request $request, Event $event): StreamedResponse
    {
        $this->authorizeEvent($request, $event, 'viewSales');
        $filters = $this->filters($request);
        $questions = $this->exportQuestions($event);

        activity('attendees')->causedBy($request->user())->performedOn($event)->log('attendees_exported');

        return response()->streamDownload(function () use ($event, $filters, $questions) {
            $out = fopen('php://output', 'w');
            // Excel needs the BOM to read Bangla names as UTF-8.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $this->exportHeadings($questions));

            foreach ($this->exportRows($event, $filters, $questions) as $row) {
                fputcsv($out, array_map(self::safeCell(...), $row));
            }

            fclose($out);
        }, $this->exportFilename($event, 'csv'), ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function exportExcel(Request $request, Event $event): StreamedResponse
    {
        $this->authorizeEvent($request, $event, 'viewSales');
        $filters = $this->filters($request);
        $questions = $this->exportQuestions($event);

        activity('attendees')->causedBy($request->user())->performedOn($event)->log('attendees_exported');

        return response()->streamDownload(function () use ($event, $filters, $questions) {
            $headings = $this->exportHeadings($questions);
            $options = new Options;
            $options->setColumnWidth(22, ...range(1, count($headings)));

            $writer = new Writer($options);
            $writer->openToFile('php://output');
            $writer->getCurrentSheet()->setSheetView((new SheetView)->setFreezeRow(2));
            $writer->addRow(self::excelRow($headings, (new Style)->setFontBold()));

            foreach ($this->exportRows($event, $filters, $questions) as $row) {
                $writer->addRow(self::excelRow($row));
            }

            $writer->close();
        }, $this->exportFilename($event, 'xlsx'), ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /**
     * Every cell is plain text, so phone numbers and codes keep all their digits and nothing runs as a formula.
     *
     * @param  list<string|null>  $values
     */
    private static function excelRow(array $values, ?Style $style = null): Row
    {
        return new Row(array_map(fn (?string $value) => new StringCell((string) $value, null), $values), $style);
    }

    private function exportFilename(Event $event, string $extension): string
    {
        return Str::slug($event->title).'-attendees-'.now(config('brand.display_timezone'))->format('Y-m-d').'.'.$extension;
    }

    /**
     * @return Collection<int, EventQuestion>
     */
    private function exportQuestions(Event $event): Collection
    {
        return $event->questions()->orderBy('sort_order')->get(['id', 'label']);
    }

    /**
     * @param  Collection<int, EventQuestion>  $questions
     * @return list<string>
     */
    private function exportHeadings(Collection $questions): array
    {
        return [__('Name'), __('Phone'), __('Email'), __('Ticket type'), __('Seat'), __('Ticket number'), __('Ticket code'), __('Check-in'), __('Checked in at'), __('Order'), ...$questions->pluck('label')->all()];
    }

    /**
     * Load answers once per batch of tickets. Prefer the attendee's answer and fall back to
     * the answer shared by everyone on the order.
     *
     * @param  array{search: string, status: string, event: string}  $filters
     * @param  Collection<int, EventQuestion>  $questions
     * @return Generator<int, list<string|null>>
     */
    private function exportRows(Event $event, array $filters, Collection $questions): Generator
    {
        $chunks = $this->query($event, $filters)
            ->with(['ticketType:id,name', 'seat:id,label', 'order:id,reference'])
            ->lazyById(500)
            ->chunk(500);

        foreach ($chunks as $tickets) {
            $answers = AttendeeAnswer::whereIn('order_id', $tickets->pluck('order_id')->unique())->get();

            foreach ($tickets as $ticket) {
                yield [
                    $ticket->holder_name,
                    $ticket->holder_phone,
                    $ticket->holder_email,
                    $ticket->ticketType?->name,
                    $ticket->seat?->label,
                    $ticket->number,
                    $ticket->short_code,
                    $ticket->status === TicketStatus::Valid ? __('Not checked in') : $ticket->status->getLabel(),
                    $ticket->checked_in_at?->timezone(config('brand.display_timezone'))->format('Y-m-d H:i'),
                    $ticket->order?->reference,
                    ...$questions->map(fn (EventQuestion $question) => $answers->first(fn (AttendeeAnswer $answer) => $answer->event_question_id === $question->id && $answer->ticket_id === $ticket->id)?->answer
                        ?? $answers->first(fn (AttendeeAnswer $answer) => $answer->event_question_id === $question->id && $answer->order_id === $ticket->order_id && $answer->ticket_id === null)?->answer)->all(),
                ];
            }
        }
    }

    public function quote(Request $request, Event $event): JsonResponse
    {
        $organization = $this->authorizeEvent($request, $event, 'messageAttendees');
        $validated = $this->validateMessage($request, forQuote: true);

        return response()->json($this->messenger->quote($organization, $event, $validated['channel'], $validated['audience'], (string) ($validated['body'] ?? '')));
    }

    public function message(Request $request, Event $event): RedirectResponse
    {
        $organization = $this->authorizeEvent($request, $event, 'messageAttendees');
        $validated = $this->validateMessage($request);

        try {
            $message = $this->messenger->send($organization, $event, $request->user(), $validated['channel'], $validated['audience'], $validated['subject'] ?? null, $validated['body']);
        } catch (PayoutException $exception) {
            throw ValidationException::withMessages(['body' => $exception->getMessage()]);
        }

        activity('attendees')->causedBy($request->user())->performedOn($message)->log('attendees_messaged');

        return back()->with('success', trans_choice('{1} Sending to :count person.|[2,*] Sending to :count people.', $message->recipients, ['count' => $message->recipients]));
    }

    /**
     * Spreadsheet apps run cells starting with =, +, - or @ as formulas.
     */
    private static function safeCell(?string $value): ?string
    {
        return $value !== null && preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }

    /**
     * @return array{search: string, status: string, event: string}
     */
    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in([...self::STATUSES, 'active'])],
            'event' => ['nullable', 'string', 'size:26'],
        ]);

        return ['search' => trim((string) ($validated['search'] ?? '')), 'status' => (string) ($validated['status'] ?? ''), 'event' => (string) ($validated['event'] ?? '')];
    }

    /**
     * Use the same filters for the attendee list and exports. Active tickets include people
     * already checked in.
     *
     * @param  array{search: string, status: string, event: string}  $filters
     * @return Builder<Ticket>
     */
    private function query(Event $event, array $filters): Builder
    {
        $like = '%'.addcslashes($filters['search'], '%_\\').'%';

        return Ticket::where('event_id', $event->id)
            ->when($filters['status'] === 'active', fn (Builder $query) => $query->whereIn('status', [TicketStatus::Valid, TicketStatus::Used]))
            ->when(in_array($filters['status'], self::STATUSES, true), fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($filters['search'] !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('holder_name', 'like', $like)
                ->orWhere('holder_email', 'like', $like)
                ->orWhere('number', $filters['search'])
                ->orWhere('short_code', $filters['search'])
                ->when(strlen((string) preg_replace('/\D/', '', $filters['search'])) >= 6, fn (Builder $query) => $query->orWhere('holder_phone', 'like', '%'.substr((string) preg_replace('/\D/', '', $filters['search']), -10)))));
    }

    /**
     * @return array{channel: string, audience: string, subject?: string|null, body?: string|null}
     */
    private function validateMessage(Request $request, bool $forQuote = false): array
    {
        return $request->validate([
            'channel' => ['required', Rule::in(['email', 'sms'])],
            'audience' => ['required', Rule::in(AttendeeMessenger::AUDIENCES)],
            'subject' => [$forQuote ? 'nullable' : 'required_if:channel,email', 'nullable', 'string', 'max:150'],
            'body' => [$forQuote ? 'nullable' : 'required', 'string', 'max:'.($request->input('channel') === 'sms' ? 480 : 5000)],
        ]);
    }

    private function authorizeEvent(Request $request, Event $event, string $ability): Organization
    {
        $organization = $this->organization($request);
        abort_unless($event->organization_id === $organization->id, 404);
        Gate::authorize($ability, $organization);

        return $organization;
    }

    private function organization(Request $request): Organization
    {
        return $request->attributes->get('organization');
    }
}
