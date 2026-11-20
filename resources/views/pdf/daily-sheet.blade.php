@extends('pdf.layout')

{{-- One page for the front desk: who is in which room tonight, arrivals and departures. No money totals. --}}
@section('content')
    @include('pdf.partials.hotel-header', ['docTitle' => __('print.daily_sheet')])

    <div style="font-size: 13pt; font-weight: bold">{{ \App\Support\Format::weekday($date) }}, {{ format_date($date) }}</div>
    <div class="muted">{{ __('print.sheet_hint') }}</div>

    <h2>{{ __('print.tonight') }}</h2>
    <table>
        <tr>
            <th style="width: 14mm">{{ __('print.room') }}</th>
            <th>{{ __('bookings.guest') }}</th>
            <th>{{ __('bookings.phone') }}</th>
            <th class="num">{{ __('print.persons') }}</th>
            <th>{{ __('print.checkout') }}</th>
        </tr>
        @foreach ($rooms as $row)
            <tr>
                <td><b>{{ $row->room->number }}</b></td>
                @if ($row->booking)
                    <td>{{ $row->booking->guest->name }} <span class="muted">{{ $row->booking->booking_no }}</span></td>
                    <td>{{ $row->booking->guest->phone }}</td>
                    <td class="num">{{ format_number($row->booking->adults + $row->booking->children) }}</td>
                    <td>{{ format_date($row->booking->check_out) }}</td>
                @else
                    <td colspan="4" class="muted">{{ __('print.vacant') }}</td>
                @endif
            </tr>
        @endforeach
    </table>

    <h2>{{ __('print.arrivals') }} ({{ format_number($arrivals->count()) }})</h2>
    <table>
        @forelse ($arrivals as $b)
            <tr>
                <td style="width: 22mm">{{ $b->rooms->pluck('number')->implode(', ') }}</td>
                <td>{{ $b->guest->name }} <span class="muted">{{ $b->booking_no }}</span></td>
                <td>{{ $b->guest->phone }}</td>
                <td>{{ format_date($b->check_out) }}</td>
                <td class="num">{{ __('print.due') }}: {{ format_money(max(0, $b->due)) }}</td>
            </tr>
        @empty
            <tr><td>{{ __('print.none') }}</td></tr>
        @endforelse
    </table>

    <h2>{{ __('print.departures') }} ({{ format_number($departures->count()) }})</h2>
    <table>
        @forelse ($departures as $b)
            <tr>
                <td style="width: 22mm">{{ $b->rooms->pluck('number')->implode(', ') }}</td>
                <td>{{ $b->guest->name }} <span class="muted">{{ $b->booking_no }}</span></td>
                <td>{{ $b->guest->phone }}</td>
                <td class="num">{{ __('print.due') }}: {{ format_money(max(0, $b->due)) }}</td>
            </tr>
        @empty
            <tr><td>{{ __('print.none') }}</td></tr>
        @endforelse
    </table>
@endsection
