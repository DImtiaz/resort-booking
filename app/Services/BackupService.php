<?php

namespace App\Services;

use App\Support\InternetCheck;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Backups: database dump + uploaded files → one zip in storage/backups.
 * Keeps the newest N zips. Uploads to Google Drive with rclone when the internet is up;
 * zips that could not be uploaded stay "pending" and go up on the next run.
 *
 * Upload state lives in storage/backups/uploaded.json (list of uploaded file names).
 */
class BackupService
{
    public const PREFIX = 'hotel-backup-';

    public function __construct(private InternetCheck $internet) {}

    /** Make a new backup zip. Returns its full path. Throws if the database dump fails. */
    public function create(): string
    {
        $dir = $this->directory();
        // Never reuse a name: two backups in the same second (scheduled task + "Backup now") would overwrite
        // each other, and an already-uploaded name would never be uploaded again.
        $time = now();
        do {
            $name = self::PREFIX.$time->format('Y-m-d_His').'.zip';
            $zipPath = $dir.DIRECTORY_SEPARATOR.$name;
            $time = $time->addSecond();
        } while (File::exists($zipPath));
        $sqlPath = $dir.DIRECTORY_SEPARATOR.'database-'.now()->format('YmdHis').'.sql';

        try {
            $this->dumpDatabase($sqlPath);

            $zip = new ZipArchive;
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException("Cannot create {$zipPath}");
            }
            $zip->addFile($sqlPath, 'database.sql');
            foreach (config('backup.storage_directories') as $storageDir) {
                foreach (Storage::disk('local')->allFiles($storageDir) as $file) {
                    $zip->addFile(Storage::disk('local')->path($file), 'files/'.$file);
                }
            }
            $zip->addFromString('README.txt', "Hotel Booking backup {$name}\nRestore: see docs/BACKUP.md in the project.\n"
                ."database.sql = full MariaDB dump; files/ = contents of storage/app/private.\n");
            $zip->close();
        } finally {
            File::delete($sqlPath);
        }

        $this->prune();

        return $zipPath;
    }

    /**
     * Upload every zip that is not on Google Drive yet.
     *
     * @return array{status: 'disabled'|'offline'|'done'|'failed', uploaded: list<string>, error?: string}
     */
    public function uploadPending(): array
    {
        $remote = trim((string) config('backup.rclone_remote'));
        if ($remote === '') {
            return ['status' => 'disabled', 'uploaded' => []];
        }

        $pending = $this->list()->where('uploaded', false)->pluck('name')->reverse()->values(); // oldest first
        if ($pending->isEmpty()) {
            return ['status' => 'done', 'uploaded' => []];
        }

        // Offline is normal on the island: skip quietly, try again next time.
        if (! $this->internet->isOnline()) {
            return ['status' => 'offline', 'uploaded' => []];
        }

        $uploaded = [];
        foreach ($pending as $name) {
            $result = Process::timeout(1800)->run($this->rcloneCommand([
                'copy', $this->directory().DIRECTORY_SEPARATOR.$name, $remote,
                '--contimeout', '20s', '--retries', '2',
            ]));

            if (! $result->successful()) {
                Log::warning('Backup upload failed', ['file' => $name, 'error' => $result->errorOutput()]);

                return ['status' => 'failed', 'uploaded' => $uploaded, 'error' => trim($result->errorOutput()) ?: 'rclone failed'];
            }

            $this->markUploaded($name);
            $uploaded[] = $name;
        }

        return ['status' => 'done', 'uploaded' => $uploaded];
    }

    /** @return Collection<int, array{name: string, size: int, created_at: Carbon, uploaded: bool}> newest first */
    public function list(): Collection
    {
        $uploaded = $this->uploadedNames();

        return collect(File::glob($this->directory().DIRECTORY_SEPARATOR.self::PREFIX.'*.zip'))
            ->map(fn (string $path) => [
                'name' => basename($path),
                'size' => File::size($path),
                // createFromTimestamp() is UTC by default — show hotel time.
                'created_at' => Carbon::createFromTimestamp(File::lastModified($path), config('app.timezone')),
                'uploaded' => in_array(basename($path), $uploaded, true),
            ])
            ->sortByDesc('name')   // names contain the timestamp
            ->values();
    }

    /** Full path of a backup, or null if the name is not one of our files (prevents path tricks). */
    public function path(string $name): ?string
    {
        if (! preg_match('/^'.preg_quote(self::PREFIX, '/').'\d{4}-\d{2}-\d{2}_\d{6}\.zip$/', $name)) {
            return null;
        }
        $path = $this->directory().DIRECTORY_SEPARATOR.$name;

        return File::exists($path) ? $path : null;
    }

    public function directory(): string
    {
        $dir = config('backup.path');
        File::ensureDirectoryExists($dir);

        return $dir;
    }

    // ---------------------------------------------------------------------------------------------

    private function dumpDatabase(string $sqlPath): void
    {
        $db = config('database.connections.'.(config('backup.connection') ?? config('database.default')));
        if (! in_array($db['driver'], ['mysql', 'mariadb'], true)) {
            throw new RuntimeException("Backups need MySQL/MariaDB, not [{$db['driver']}].");
        }

        $result = Process::timeout(600)
            ->env(['MYSQL_PWD' => (string) $db['password']])   // keeps the password out of the process list
            ->run([
                config('backup.dump_binary'),
                '--host='.$db['host'],
                '--port='.$db['port'],
                '--user='.$db['username'],
                '--single-transaction',     // consistent copy without locking the tables
                '--routines',
                '--triggers',
                '--default-character-set=utf8mb4',
                '--result-file='.$sqlPath,
                $db['database'],
            ]);

        if (! $result->successful() || ! File::exists($sqlPath) || File::size($sqlPath) === 0) {
            throw new RuntimeException('Database dump failed: '.trim($result->errorOutput() ?: $result->output()));
        }
    }

    /**
     * rclone with an explicit --config when RCLONE_CONFIG is set. Needed for "Backup now" in the browser:
     * the web server (Apache/PHP) runs without the user's home folder, so rclone can't find its config there.
     */
    private function rcloneCommand(array $arguments): array
    {
        $config = config('backup.rclone_config');

        return array_merge(
            [config('backup.rclone_binary')],
            filled($config) ? ['--config', $config] : [],
            $arguments,
        );
    }

    /** Keep the newest N zips. */
    private function prune(): void
    {
        $keep = max(1, (int) config('backup.keep'));
        $old = $this->list()->slice($keep);

        foreach ($old as $backup) {
            File::delete($this->directory().DIRECTORY_SEPARATOR.$backup['name']);
        }

        if ($old->isNotEmpty()) {
            $names = $this->list()->pluck('name')->all();
            $this->writeUploaded(array_values(array_intersect($this->uploadedNames(), $names)));
        }
    }

    /** @return list<string> */
    private function uploadedNames(): array
    {
        $file = $this->directory().DIRECTORY_SEPARATOR.'uploaded.json';

        return File::exists($file) ? (array) json_decode(File::get($file), true) : [];
    }

    private function markUploaded(string $name): void
    {
        $this->writeUploaded(array_values(array_unique([...$this->uploadedNames(), $name])));
    }

    private function writeUploaded(array $names): void
    {
        File::put($this->directory().DIRECTORY_SEPARATOR.'uploaded.json', json_encode($names, JSON_PRETTY_PRINT));
    }
}
