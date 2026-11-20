<?php

namespace App\Http\Controllers;

use App\Services\BackupService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Owner only (route middleware can:manage-backups). Only our own backup file names are accepted. */
class BackupDownloadController extends Controller
{
    public function __invoke(BackupService $backups, string $name): BinaryFileResponse
    {
        $path = $backups->path($name);
        abort_if($path === null, 404);

        return response()->download($path, $name, ['Content-Type' => 'application/zip']);
    }
}
