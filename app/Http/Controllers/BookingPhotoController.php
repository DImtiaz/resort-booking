<?php

namespace App\Http\Controllers;

use App\Models\BookingPhoto;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** Guest document photos are private: only logged-in users can see them (route has `auth`). */
class BookingPhotoController extends Controller
{
    public function __invoke(BookingPhoto $photo): Response
    {
        Gate::authorize('view', $photo->booking);

        abort_unless(Storage::disk('local')->exists($photo->path), 404);

        return Storage::disk('local')->response($photo->path, null, ['Cache-Control' => 'private, max-age=3600']);
    }
}
