@extends('pdf.layout')

@section('content')
    @php($s = $summary)
    @php($p = $s['period'])
    <h1>{{ $hotel }} — {{ __('reports.title') }}</h1>
    <div class="muted">{{ __('reports.modes.'.$p->mode) }}: {{ $p->label() }} · {{ __('reports.generated', ['date' => format_date(today()), 'name' => auth()->user()->name]) }}</div>

    <table class="stats" style="margin-top:4mm">
        <tr>
            <td>{{ __('reports.bookings') }}<div class="v">{{ format_number($s['bookings']->count()) }}</div></td>
            <td>{{ __('reports.guests') }}<div class="v">{{ format_number($s['guests']) }}</div></td>
            <td>{{ __('reports.nights_sold') }}<div class="v">{{ format_number($s['nights_sold']) }}</div></td>
            <td>{{ __('reports.occupancy') }}<div class="v">{{ \App\Support\Format::digits((string) $s['occupancy']) }}%</div></td>
            <td>{{ __('reports.arrivals') }} / {{ __('reports.departures') }}<div class="v">{{ format_number($s['arrivals']) }} / {{ format_number($s['departures']) }}</div></td>
        </tr>
    </table>

    @if ($money)
        <h2>{{ __('reports.money') }}</h2>
        <table>
            <tr><th>{{ __('reports.revenue') }}</th><td class="num">{{ format_money($money['revenue']) }}</td></tr>
            @foreach ($money['payments_by_method'] as $method => $amount)
                <tr><td>{{ __('reports.payments_received') }} — {{ \App\Enums\PaymentMethod::from($method)->label() }}</td><td class="num">{{ format_money($amount) }}</td></tr>
            @endforeach
            <tr class="total"><td>{{ __('reports.payments_received') }}</td><td class="num">{{ format_money($money['payments_total']) }}</td></tr>
            <tr><th>{{ __('reports.outstanding') }}</th><td class="num">{{ format_money($money['outstanding']) }}</td></tr>
        </table>
    @endif

    @if ($s['daily']->count() > 1)
        <h2>{{ __('reports.per_day') }}</h2>
        <table>
            <tr>
                <th>{{ __('reports.date') }}</th><th class="num">{{ __('reports.occupied') }}</th>
                <th class="num">{{ __('reports.arrivals') }}</th><th class="num">{{ __('reports.departures') }}</th>
                @if ($money)<th class="num">{{ __('reports.revenue') }}</th>@endif
            </tr>
            @foreach ($s['daily'] as $key => $row)
                <tr>
                    <td>{{ \App\Support\Format::weekday($row['date']) }} {{ format_date($row['date']) }}</td>
                    <td class="num">{{ format_number($row['occupied']) }}</td>
                    <td class="num">{{ format_number($row['arrivals']) }}</td>
                    <td class="num">{{ format_number($row['departures']) }}</td>
                    @if ($money)<td class="num">{{ format_money($money['revenue_by_day'][$key] ?? 0) }}</td>@endif
                </tr>
            @endforeach
        </table>
    @endif

    <h2>{{ __('reports.bookings_in_period') }}</h2>
    @if ($s['bookings']->isEmpty())
        <p>{{ __('reports.no_bookings') }}</p>
    @else
        <table>
            <tr>
                <th>{{ __('bookings.booking_no') }}</th><th>{{ __('bookings.guest') }}</th><th>{{ __('bookings.rooms') }}</th>
                <th>{{ __('bookings.check_in') }}</th><th>{{ __('bookings.check_out') }}</th><th class="num">{{ __('reports.guests') }}</th>
            </tr>
            @foreach ($s['bookings'] as $b)
                <tr>
                    <td>{{ $b->booking_no }}</td>
                    <td>{{ $b->guest->name }}<br><span class="muted">{{ $b->guest->phone }}</span></td>
                    <td>{{ $b->rooms->pluck('number')->implode(', ') }}</td>
                    <td>{{ format_date($b->check_in) }}</td>
                    <td>{{ format_date($b->check_out) }}</td>
                    <td class="num">{{ format_number($b->adults + $b->children) }}</td>
                </tr>
            @endforeach
        </table>
    @endif
@endsection
