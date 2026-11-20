@extends('pdf.layout')

{{-- Guest receipt / invoice, in the current user's language. --}}
@section('content')
    @include('pdf.partials.hotel-header', ['docTitle' => __('print.receipt')])

    <table class="plain">
        <tr>
            <td style="width: 55%">
                <b>{{ __('bookings.guest') }}:</b> {{ $booking->guest->name }}<br>
                {{ __('bookings.phone') }}: {{ $booking->guest->phone }}
                @if ($booking->guest->address)<br>{{ __('bookings.address') }}: {{ $booking->guest->address }}@endif
                @if ($booking->guest->id_number)<br>{{ __('bookings.id_number') }}: {{ $booking->guest->id_number }}@endif
            </td>
            <td class="num">
                <b>{{ __('bookings.booking_no') }}:</b> {{ $booking->booking_no }}<br>
                {{ __('bookings.check_in') }}: {{ format_date($booking->check_in) }}<br>
                {{ __('bookings.check_out') }}: {{ format_date($booking->check_out) }}<br>
                {{ trans_choice('bookings.nights_count', $booking->nightCount(), ['count' => format_number($booking->nightCount())]) }} ·
                {{ __('bookings.adults') }} {{ format_number($booking->adults) }}@if ($booking->children), {{ __('bookings.children') }} {{ format_number($booking->children) }}@endif
            </td>
        </tr>
    </table>

    @if ($booking->isCancelled())
        <p style="color: #b00; font-weight: bold">{{ __('enums.booking_status.cancelled') }}</p>
    @endif

    <h2>{{ __('bookings.rooms') }}</h2>
    <table>
        <tr><th>{{ __('print.room') }}</th><th>{{ __('print.night') }}</th><th class="num">{{ __('print.rent') }}</th></tr>
        @foreach ($booking->bookingRooms as $br)
            @foreach ($br->nights as $night)
                <tr>
                    @if ($loop->first)
                        <td rowspan="{{ $br->nights->count() }}"><b>{{ $br->room->number }}</b><br><span class="muted">{{ $br->room->roomType->name }}</span></td>
                    @endif
                    <td>
                        {{ \App\Support\Format::weekday($night->night_date) }} {{ format_date($night->night_date) }}
                        @if ($night->is_custom)<span class="muted">({{ __('print.custom') }})</span>@elseif ($night->is_weekend)<span class="muted">({{ __('print.weekend') }})</span>@endif
                    </td>
                    <td class="num">{{ format_money($night->rent) }}</td>
                </tr>
            @endforeach
        @endforeach
        <tr class="total big"><td colspan="2">{{ __('payments.total') }}</td><td class="num">{{ format_money($total) }}</td></tr>
    </table>

    <h2>{{ __('print.payments') }}</h2>
    <table>
        @forelse ($booking->payments->sortBy('paid_on') as $payment)
            <tr>
                <td>{{ format_date($payment->paid_on) }}</td>
                <td>{{ $payment->method->label() }}@if ($payment->reference) <span class="muted">· {{ $payment->reference }}</span>@endif</td>
                <td class="num">{{ format_money($payment->amount) }}</td>
            </tr>
        @empty
            <tr><td colspan="3">{{ __('payments.none') }}</td></tr>
        @endforelse
        <tr class="total"><td colspan="2">{{ __('payments.paid') }}</td><td class="num">{{ format_money($paid) }}</td></tr>
        <tr class="total big">
            <td colspan="2">{{ $total - $paid < 0 ? __('payments.overpaid') : __('payments.due') }}</td>
            <td class="num">{{ format_money(abs($total - $paid)) }}</td>
        </tr>
    </table>

    <table class="sign">
        <tr>
            <td>{{ __('print.guest_signature') }}</td>
            <td class="gap"></td>
            <td>{{ __('print.hotel_signature') }}</td>
        </tr>
    </table>

    @if (filled(\App\Models\Setting::get('receipt_footer')))
        {{-- nl2br: mPDF ignores white-space: pre-line --}}
        <p class="muted" style="margin-top: 8mm; text-align: center">{!! nl2br(e(\App\Models\Setting::get('receipt_footer'))) !!}</p>
    @endif
@endsection
