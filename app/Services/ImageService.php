<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

/**
 * Shrinks uploaded images before storing them on the private "local" disk
 * (storage/app/private). Uses GD, which Laragon's PHP ships with.
 */
class ImageService
{
    private ImageManager $manager;

    public function __construct()
    {
        $this->manager = new ImageManager(new Driver);
    }

    /**
     * Resize so the longest side is at most $maxSide px (never enlarges), fix phone-camera rotation,
     * save as JPEG. Returns the stored path relative to the local disk.
     */
    public function storeAsJpeg(UploadedFile $file, string $directory, int $maxSide = 1600, int $quality = 80): string
    {
        $image = $this->manager->read($file->getRealPath())->orient()->scaleDown($maxSide, $maxSide);
        $path = trim($directory, '/').'/'.bin2hex(random_bytes(16)).'.jpg';

        Storage::disk('local')->put($path, (string) $image->toJpeg($quality));

        return $path;
    }

    /** Same as storeAsJpeg but keeps transparency (used for the hotel logo). */
    public function storeAsPng(UploadedFile $file, string $directory, int $maxSide = 600): string
    {
        $image = $this->manager->read($file->getRealPath())->orient()->scaleDown($maxSide, $maxSide);
        $path = trim($directory, '/').'/'.bin2hex(random_bytes(16)).'.png';

        Storage::disk('local')->put($path, (string) $image->toPng());

        return $path;
    }
}
