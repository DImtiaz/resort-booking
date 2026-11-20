{{--
    Base for printable documents, used two ways:
      - PDF ($pdf = true): rendered by mPDF with the bundled Hind Siliguri font. Simple CSS only (tables, no flex/grid).
      - Browser print page ($pdf = false): same HTML + the app's bundled web fonts and a Print button.
--}}
@php($pdf = $pdf ?? false)
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? '' }}</title>
    @unless ($pdf)
        @vite(['resources/css/app.css'])
    @endunless
    <style>
        body { font-family: hindsiliguri, 'Instrument Sans', 'Noto Sans Bengali', sans-serif; font-size: 10.5pt; color: #111; background: #fff; }
        h1 { font-size: 16pt; margin: 0 0 1mm; font-weight: bold; }
        h2 { font-size: 12pt; margin: 5mm 0 2mm; font-weight: bold; }
        .muted { color: #555; font-size: 9pt; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 0.2mm solid #bbb; padding: 1.4mm 2mm; text-align: left; vertical-align: top; }
        th { background: #f0f0f0; font-weight: bold; }
        .num { text-align: right; white-space: nowrap; }
        .plain td, .plain th { border: none; padding: 0.6mm 0; }
        .stats td { border: 0.2mm solid #ccc; text-align: center; }
        .stats .v { font-size: 15pt; font-weight: bold; }
        .total td { font-weight: bold; background: #f7f7f7; }
        .big td { font-size: 12pt; }
        .sign { margin-top: 16mm; }
        .sign td { border: none; border-top: 0.3mm solid #333; text-align: center; width: 40%; padding-top: 1mm; }
        .sign td.gap { border-top: none; width: 20%; }
        @unless ($pdf)
        .page { max-width: 190mm; margin: 0 auto; padding: 10mm 8mm; }
        .toolbar { display: flex; gap: 8px; justify-content: flex-end; margin-bottom: 6mm; }
        .toolbar a, .toolbar button { min-height: 44px; padding: 0 16px; border: 1px solid #999; border-radius: 8px; background: #fff; font: inherit; cursor: pointer; display: inline-flex; align-items: center; color: #111; text-decoration: none; }
        .toolbar button { background: #111; color: #fff; border-color: #111; }
        @media print { .toolbar { display: none; } .page { padding: 0; max-width: none; } @page { margin: 10mm; } }
        @endunless
    </style>
</head>
<body>
    <div class="page">
        @unless ($pdf)
            <div class="toolbar">
                <a href="{{ $backUrl ?? url()->previous() }}">{{ __('print.back') }}</a>
                @isset($pdfUrl)<a href="{{ $pdfUrl }}">PDF</a>@endisset
                <button type="button" onclick="window.print()">{{ __('print.print') }}</button>
            </div>
        @endunless
        @yield('content')
    </div>
</body>
</html>
