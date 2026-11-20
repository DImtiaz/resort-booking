<?php

use App\Models\User;
use Illuminate\Support\Facades\File;

/**
 * The hotel is often offline: nothing may load from the internet (no CDN fonts, scripts, styles or images).
 * Scans Blade views, JS/CSS sources and the built assets for src/href/url()/@import pointing at http(s)://.
 */
function externalAssetReferences(array $paths, array $extensions): array
{
    $patterns = [
        '/\b(?:src|href)\s*=\s*["\']\s*(?:https?:)?\/\/(?!www\.w3\.org)[^"\']+/i',
        '/url\(\s*["\']?\s*(?:https?:)?\/\/[^)"\']+/i',
        '/@import\s+(?:url\()?\s*["\']\s*(?:https?:)?\/\/[^"\']+/i',
        '/\bimport\s*(?:[^;]*?from\s*)?["\']https?:\/\/[^"\']+/i',
    ];

    $hits = [];
    foreach ($paths as $path) {
        if (! File::isDirectory($path)) {
            continue;
        }
        foreach (File::allFiles($path) as $file) {
            if (! in_array($file->getExtension(), $extensions, true) && ! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $content = $file->getContents();
            $content = preg_replace('/\{\{--.*?--\}\}/s', '', $content);   // Blade comments
            foreach ($patterns as $pattern) {
                if (preg_match_all($pattern, $content, $m)) {
                    foreach ($m[0] as $match) {
                        $hits[] = str_replace(base_path().'/', '', $file->getPathname()).': '.$match;
                    }
                }
            }
        }
    }

    return $hits;
}

test('views, sources and built assets load nothing from the internet', function () {
    $hits = externalAssetReferences(
        [resource_path('views'), resource_path('js'), resource_path('css'), public_path('build'), public_path()],
        ['php', 'js', 'css', 'html', 'json', 'webmanifest'],
    );

    expect($hits)->toBe([]);
});

test('the built assets bundle the Bangla web font', function () {
    $manifest = public_path('build/manifest.json');
    if (! File::exists($manifest)) {
        $this->markTestSkipped('Run npm run build first.');
    }

    expect(collect(File::files(public_path('build/assets')))->map->getFilename()->filter(fn ($f) => str_contains($f, 'noto-sans-bengali'))->isNotEmpty())->toBeTrue();
});

test('rendered pages reference only local assets', function () {
    $this->actingAs(User::factory()->owner()->create());

    foreach (['/dashboard', '/availability', '/bookings/create', '/reports', '/hotel-settings'] as $url) {
        $html = $this->get($url)->assertOk()->getContent();
        preg_match_all('/\b(?:src|href)\s*=\s*["\']((?:https?:)?\/\/[^"\']+)/i', $html, $m);
        $external = array_filter($m[1], fn ($u) => parse_url($u, PHP_URL_HOST) !== parse_url(config('app.url'), PHP_URL_HOST));

        expect($external)->toBe([], "External asset on {$url}");
    }
});

test('PWA manifest, icons and service worker are served locally', function () {
    $this->get(route('manifest'))->assertOk()
        ->assertHeader('Content-Type', 'application/manifest+json')
        ->assertJsonPath('start_url', '/dashboard')
        ->assertJsonPath('display', 'standalone');

    expect(File::exists(public_path('sw.js')))->toBeTrue()
        ->and(File::exists(public_path('icons/icon-192.png')))->toBeTrue()
        ->and(File::exists(public_path('icons/maskable-512.png')))->toBeTrue();

    $this->get(route('login'))->assertSee(route('manifest'))->assertSee("register('/sw.js')", false);
});

test('the service worker never caches pages or data, only static files', function () {
    $sw = File::get(public_path('sw.js'));

    expect($sw)->toContain("startsWith('/build/')")
        ->and($sw)->not->toContain('/api/')
        ->and($sw)->toContain("event.request.method === 'GET'");
});
