<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** Serves the logo from private storage (no public symlink needed on Windows). */
class HotelLogoController extends Controller
{
    public function __invoke(): Response
    {
        $path = Setting::get('hotel_logo');

        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, max-age=86400']);
    }
}
