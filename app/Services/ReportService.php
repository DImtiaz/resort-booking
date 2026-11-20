<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingNight;
use App\Models\Payment;
use App\Models\Room;
use App\Support\ReportPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Numbers for the dashboard and reports.
 *
 * Definitions (keep these consistent everywhere):
 *  - nights sold   = active (non-cancelled) booked room-nights whose night STARTS in the period
 *  - occupancy %   = nights sold / (active rooms × days in period) × 100
 *  - revenue       = sum of rents of those nights (revenue "by booked nights", not by payment date)
 *  - payments      = money received in the period (by paid_on), any booking incl. cancelled
 *  - outstanding   = unpaid balance (total − paid, if > 0) of non-cancelled bookings whose stay has
 *                    started by the end of the period (future bookings are not "due" yet)
 *
 * Money is computed in moneyFor() only, which is called only for users allowed to 'view-money'.
 */
class ReportService
{
    /** Figures everyone (staff included) may see. */
    public function summary(ReportPeriod $p): array
    {
        $nights = $this->activeNights($p);
        $roomsCount = Room::query()->active()->count();
        $nightsSold = (clone $nights)->count();

        $bookings = Booking::query()->active()->overlapping($p->from, $p->end())
            ->with(['guest', 'rooms'])->orderBy('check_in')->get();

        return [
            'period' => $p,
            'rooms_count' => $roomsCount,
            'nights_sold' => $nightsSold,
            'occupancy' => $roomsCount > 0 ? round($nightsSold / ($roomsCount * $p->days()) * 100, 1) : 0.0,
            'bookings' => $bookings,
            'guests' => (int) $bookings->sum(fn (Booking $b) => $b->adults + $b->children),
            'arrivals' => $bookings->filter(fn (Booking $b) => $b->check_in->betweenIncluded($p->from, $p->to))->count(),
            'departures' => Booking::query()->active()->whereBetween('check_out', [$p->from->toDateString(), $p->to->toDateString()])->count(),
            'daily' => $this->daily($p),
        ];
    }

    /** Owner-only money figures. */
    public function moneyFor(ReportPeriod $p): array
    {
        $byMethod = Payment::query()
            ->whereBetween('paid_on', [$p->from->toDateString(), $p->to->toDateString()])
            ->selectRaw('method, SUM(amount) as total')
            ->groupBy('method')
            ->pluck('total', 'method')
            ->map(fn ($v) => (int) $v);

        return [
            'revenue' => (int) $this->activeNights($p)->sum('rent'),
            'payments_by_method' => $byMethod->all(),
            'payments_total' => (int) $byMethod->sum(),
            'outstanding' => $this->outstanding($p->to),
            'revenue_by_day' => $this->activeNights($p)
                ->selectRaw('night_date, SUM(rent) as total')->groupBy('night_date')
                ->pluck('total', 'night_date')->map(fn ($v) => (int) $v)->all(),
        ];
    }

    /** Sum of unpaid balances of non-cancelled bookings that started on or before $asOf. */
    public function outstanding(CarbonImmutable $asOf): int
    {
        return (int) Booking::query()->active()
            ->where('check_in', '<=', $asOf->toDateString())
            ->withSum('nights as total_rent', 'booking_nights.rent')
            ->withSum('payments as total_paid', 'amount')
            ->get()
            ->sum(fn (Booking $b) => max(0, (int) $b->total_rent - (int) $b->total_paid));
    }

    /** Today's numbers for the dashboard (no money). */
    public function today(?CarbonImmutable $day = null): array
    {
        $day ??= CarbonImmutable::today();
        $date = $day->toDateString();

        $occupiedIds = BookingNight::query()->where('active_flag', 1)->where('night_date', $date)->distinct()->pluck('room_id');
        $activeRooms = Room::query()->active()->with('roomType')->ordered()->get();

        return [
            'date' => $day,
            'arrivals' => Booking::query()->active()->where('check_in', $date)->with(['guest', 'rooms'])->get(),
            'departures' => Booking::query()->active()->where('check_out', $date)->with(['guest', 'rooms'])->get(),
            'staying' => Booking::query()->active()->where('check_in', '<', $date)->where('check_out', '>', $date)->with(['guest', 'rooms'])->get(),
            'occupied_count' => $occupiedIds->count(),
            'free_rooms' => $activeRooms->whereNotIn('id', $occupiedIds)->values(),
            'rooms_count' => $activeRooms->count(),
        ];
    }

    /** Owner-only money cards on the dashboard. */
    public function todayMoney(?CarbonImmutable $day = null): array
    {
        $day ??= CarbonImmutable::today();
        $month = new ReportPeriod('monthly', $day->startOfMonth(), $day->endOfMonth()->startOfDay());

        return [
            'collected_today' => (int) Payment::query()->where('paid_on', $day->toDateString())->sum('amount'),
            'month_revenue' => (int) $this->activeNights($month)->sum('rent'),
            'outstanding' => $this->outstanding($day),
        ];
    }

    // ------------------------------------------------------------------------------------------

    private function activeNights(ReportPeriod $p)
    {
        return BookingNight::query()->where('active_flag', 1)
            ->whereBetween('night_date', [$p->from->toDateString(), $p->to->toDateString()]);
    }

    /** One row per day: rooms occupied, arrivals, departures. @return Collection<string, array> */
    private function daily(ReportPeriod $p): Collection
    {
        $occupied = $this->activeNights($p)->selectRaw('night_date, COUNT(DISTINCT room_id) as c')->groupBy('night_date')->pluck('c', 'night_date');
        $range = [$p->from->toDateString(), $p->to->toDateString()];
        $arrivals = Booking::query()->active()->whereBetween('check_in', $range)->selectRaw('check_in as d, COUNT(*) as c')->groupBy('check_in')->pluck('c', 'd');
        $departures = Booking::query()->active()->whereBetween('check_out', $range)->selectRaw('check_out as d, COUNT(*) as c')->groupBy('check_out')->pluck('c', 'd');

        $rows = collect();
        for ($d = $p->from; $d->lte($p->to); $d = $d->addDay()) {
            $key = $d->toDateString();
            $rows[$key] = [
                'date' => $d,
                'occupied' => (int) ($occupied[$key] ?? 0),
                'arrivals' => (int) ($arrivals[$key] ?? 0),
                'departures' => (int) ($departures[$key] ?? 0),
            ];
        }

        return $rows;
    }
}
