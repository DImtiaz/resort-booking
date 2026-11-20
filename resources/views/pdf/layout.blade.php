{{-- Base for mPDF documents. mPDF supports simple CSS only: use tables, not flex/grid. --}}
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ $title ?? '' }}</title>
    <style>
        body { font-family: hindsiliguri; font-size: 10.5pt; color: #111; }
        h1 { font-size: 16pt; margin: 0 0 2mm; }
        h2 { font-size: 12pt; margin: 6mm 0 2mm; }
        .muted { color: #666; font-size: 9pt; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 0.2mm solid #bbb; padding: 1.4mm 2mm; text-align: left; vertical-align: top; }
        th { background: #f0f0f0; }
        .num { text-align: right; }
        .stats td { border: 0.2mm solid #ccc; text-align: center; }
        .stats .v { font-size: 15pt; font-weight: bold; }
        .total td { font-weight: bold; background: #f7f7f7; }
    </style>
</head>
<body>
    @yield('content')
</body>
</html>
