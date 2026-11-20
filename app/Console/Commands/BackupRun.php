<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;
use Throwable;

/**
 * php artisan backup:run            → new zip + upload anything pending (if online)
 * php artisan backup:run --no-upload
 *
 * Scheduled every 2 hours by Windows Task Scheduler (scripts/backup.bat, docs/BACKUP.md).
 * Being offline is not an error: exit code 0, the upload is retried next run.
 */
class BackupRun extends Command
{
    protected $signature = 'backup:run {--no-upload : Only create the local zip}';

    protected $description = 'Back up the database and uploaded photos; upload to Google Drive when online';

    public function handle(BackupService $backups): int
    {
        try {
            $path = $backups->create();
        } catch (Throwable $e) {
            $this->error('Backup FAILED: '.$e->getMessage());
            report($e);

            return self::FAILURE;
        }

        $this->info('Backup created: '.$path.' ('.round(filesize($path) / 1024).' KB)');

        if ($this->option('no-upload')) {
            return self::SUCCESS;
        }

        $result = $backups->uploadPending();
        match ($result['status']) {
            'disabled' => $this->line('Upload disabled (RCLONE_REMOTE is empty).'),
            'offline' => $this->line('No internet — upload skipped, will retry next time.'),
            'failed' => $this->warn('Upload failed (will retry next time): '.($result['error'] ?? '')),
            'done' => $this->info('Uploaded: '.(count($result['uploaded']) ? implode(', ', $result['uploaded']) : 'nothing pending')),
        };

        // An upload problem is reported but does not fail the job: the local backup exists.
        return self::SUCCESS;
    }
}
