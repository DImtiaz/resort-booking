{{-- Hotel name, logo, address and phone from Settings. Use ($pdf ?? false): content renders before the layout sets $pdf. --}}
@php($logo = \App\Models\Setting::get('hotel_logo'))
<table class="plain">
    <tr>
        @if ($logo && \Illuminate\Support\Facades\Storage::disk('local')->exists($logo))
            <td style="width: 24mm">
                <img src="{{ ($pdf ?? false) ? \Illuminate\Support\Facades\Storage::disk('local')->path($logo) : route('hotel-logo') }}" style="max-height: 20mm; max-width: 22mm" alt="">
            </td>
        @endif
        <td>
            <h1>{{ \App\Models\Setting::get('hotel_name') }}</h1>
            @if (filled(\App\Models\Setting::get('hotel_address')))<div>{{ \App\Models\Setting::get('hotel_address') }}</div>@endif
            @if (filled(\App\Models\Setting::get('hotel_phone')))<div>{{ __('print.phone') }}: {{ \App\Models\Setting::get('hotel_phone') }}</div>@endif
        </td>
        <td class="num" style="vertical-align: bottom">
            <div style="font-size: 14pt; font-weight: bold">{{ $docTitle }}</div>
            <div class="muted">{{ __('print.printed', ['date' => format_date(today())]) }}</div>
        </td>
    </tr>
</table>
<hr style="margin: 3mm 0">
