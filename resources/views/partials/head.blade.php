<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover" />

<title>
    {{ filled($title ?? null) ? $title.' - '.\App\Models\Setting::get('hotel_name') : \App\Models\Setting::get('hotel_name') }}
</title>

{{-- Icons + PWA (all local files, no CDN) --}}
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="icon" href="/icons/favicon-32.png" sizes="32x32" type="image/png">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<link rel="manifest" href="{{ route('manifest') }}">
<meta name="theme-color" content="#18181b">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="{{ \App\Models\Setting::get('hotel_name') }}">

@vite(['resources/css/app.css', 'resources/js/app.js'])
@fluxAppearance

<script>
    // Service workers only work on HTTPS/localhost; on plain-HTTP LAN this silently does nothing.
    if ('serviceWorker' in navigator && window.isSecureContext) {
        window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
    }
</script>
