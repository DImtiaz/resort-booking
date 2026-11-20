<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Room;
use App\Services\PdfService;
use App\Services\ReportService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Printable documents. Each comes as a browser print page (Ctrl+P / Share → Print) and as a PDF,
 * both from the same template in resources/views/pdf.
 */
class PrintController extends Controller
{
    public function __construct(private PdfService $pdf, private ReportService $reports) {}

    // --- Guest receipt (staff may see one booking's total/paid/due) -----------------------------

    public function receipt(Booking $booking): View
    {
        return view('pdf.receipt', $this->receiptData($booking) + [
            'pdfUrl' => route('bookings.receipt.pdf', $booking),
            'backUrl' => route('bookings.show', $booking),
        ]);
    }

    public function receiptPdf(Booking $booking): Response
    {
        return $this->pdf->response('pdf.receipt', $this->receiptData($booking), "receipt-{$booking->booking_no}.pdf");
    }

    private function receiptData(Booking $booking): array
    {
        Gate::authorize('view', $booking);
        $booking->load(['guest', 'bookingRooms.room.roomType', 'bookingRooms.nights', 'payments']);

        return [
            'title' => __('print.receipt').' '.$booking->booking_no,
            'booking' => $booking,
            'total' => (int) $booking->bookingRooms->flatMap->nights->sum('rent'),
            'paid' => (int) $booking->payments->sum('amount'),
        ];
    }

    // --- Daily sheet ------------------------------------------------------------------------------

    public function dailySheet(Request $request): View
    {
        $data = $this->dailySheetData($request);

        return view('pdf.daily-sheet', $data + [
            'pdfUrl' => route('daily-sheet.pdf', ['date' => $data['date']->toDateString()]),
            'backUrl' => route('dashboard'),
        ]);
    }

    public function dailySheetPdf(Request $request): Response
    {
        $data = $this->dailySheetData($request);

        return $this->pdf->response('pdf.daily-sheet', $data, "daily-sheet-{$data['date']->toDateString()}.pdf");
    }

    private function dailySheetData(Request $request): array
    {
        $validated = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);
        $date = isset($validated['date']) ? CarbonImmutable::createFromFormat('!Y-m-d', $validated['date']) : CarbonImmutable::today();
        $today = $this->reports->today($date);

        // Per-booking due (allowed for staff) — never a sum.
        $withDue = fn ($bookings) => $bookings->each(function (Booking $b) {
            $b->loadSum('nights as total_rent', 'booking_nights.rent')->loadSum('payments as total_paid', 'amount');
            $b->due = (int) $b->total_rent - (int) $b->total_paid;
        });

        // Room → booking staying tonight.
        $tonight = Booking::query()->active()->where('check_in', '<=', $date->toDateString())->where('check_out', '>', $date->toDateString())
            ->with(['guest', 'bookingRooms'])->get();
        // Plain loop on purpose: flatMap() re-numbers keys and would lose the room ids.
        $byRoom = [];
        foreach ($tonight as $booking) {
            foreach ($booking->bookingRooms as $bookingRoom) {
                $byRoom[$bookingRoom->room_id] = $booking;
            }
        }

        return [
            'title' => __('print.daily_sheet').' '.$date->toDateString(),
            'date' => $date,
            'rooms' => Room::query()->active()->ordered()->get()->map(fn (Room $r) => (object) ['room' => $r, 'booking' => $byRoom[$r->id] ?? null]),
            'arrivals' => $withDue($today['arrivals']),
            'departures' => $withDue($today['departures']),
        ];
    }
}
