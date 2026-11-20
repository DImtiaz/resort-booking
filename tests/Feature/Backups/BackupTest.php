<?php

use App\Models\User;
use App\Services\BackupService;
use App\Support\InternetCheck;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->dir = storage_path('framework/testing/backups-'.uniqid());
    config([
        'backup.path' => $this->dir,
        'backup.keep' => 3,
        'backup.rclone_remote' => 'gdrive:hotel-backups',
        // Backups need MariaDB settings even though tests run on SQLite (the dump is faked).
        'database.connections.backupdb' => ['driver' => 'mariadb', 'host' => '127.0.0.1', 'port' => 3306, 'database' => 'hotel_booking', 'username' => 'root', 'password' => 'secret'],
        'backup.connection' => 'backupdb',
    ]);
    Storage::fake('local');
    Storage::disk('local')->put('booking-photos/1/a.jpg', 'photo');
    Storage::disk('local')->put('settings/logo.png', 'logo');

    $this->online = true;
    $this->mock(InternetCheck::class, fn ($m) => $m->shouldReceive('isOnline')->andReturnUsing(fn () => $this->online));
    $this->rcloneFails = false;

    // Fake mysqldump (writes a small SQL file) and rclone.
    Process::fake(function (PendingProcess $process) {
        $cmd = $process->command;
        if (str_contains($cmd[0], 'dump')) {
            $file = substr(collect($cmd)->first(fn ($a) => str_starts_with($a, '--result-file=')), 14);
            file_put_contents($file, "-- dump\nCREATE TABLE x (id int);\n");

            return Process::result();
        }

        return $this->rcloneFails ? Process::result(errorOutput: 'network down', exitCode: 1) : Process::result();
    });
});

afterEach(fn () => File::deleteDirectory($this->dir));

test('a backup zip contains the database dump and the uploaded files', function () {
    $path = app(BackupService::class)->create();

    $zip = new ZipArchive;
    $zip->open($path);
    $names = collect(range(0, $zip->numFiles - 1))->map(fn ($i) => $zip->getNameIndex($i))->all();

    expect(basename($path))->toMatch('/^hotel-backup-\d{4}-\d{2}-\d{2}_\d{6}\.zip$/')
        ->and($names)->toContain('database.sql', 'files/booking-photos/1/a.jpg', 'files/settings/logo.png', 'README.txt')
        ->and($zip->getFromName('database.sql'))->toContain('CREATE TABLE')
        ->and(File::glob($this->dir.'/*.sql'))->toBe([]);   // temp dump cleaned up
});

test('mysqldump is called safely: consistent dump, password not on the command line', function () {
    app(BackupService::class)->create();

    Process::assertRan(function (PendingProcess $p) {
        return str_contains($p->command[0], 'dump')
            && in_array('--single-transaction', $p->command, true)
            && in_array('hotel_booking', $p->command, true)
            && ! collect($p->command)->contains(fn ($a) => str_contains($a, 'secret'))
            && ($p->environment['MYSQL_PWD'] ?? null) === 'secret';
    });
});

test('a failed dump throws and leaves no zip', function () {
    Process::fake(['*' => Process::result(errorOutput: 'Access denied', exitCode: 2)]);

    expect(fn () => app(BackupService::class)->create())->toThrow(RuntimeException::class, 'Access denied');
    expect(File::glob($this->dir.'/*.zip'))->toBe([]);
});

test('two backups in the same second get different names and both get uploaded', function () {
    $this->freezeTime();
    $service = app(BackupService::class);

    $a = basename($service->create());
    $service->uploadPending();
    $b = basename($service->create());

    expect($a)->not->toBe($b)
        ->and($service->uploadPending()['uploaded'])->toBe([$b]);
});

test('only the newest N backups are kept', function () {
    $service = app(BackupService::class);
    foreach (range(1, 5) as $i) {
        $this->travel(1)->minutes();
        $service->create();
    }

    expect($service->list())->toHaveCount(3)
        ->and($service->list()->first()['name'])->toContain(now()->format('Y-m-d_Hi'));
});

test('offline: upload is skipped quietly and done on the next run', function () {
    $service = app(BackupService::class);
    $this->online = false;
    $first = basename($service->create());

    expect($service->uploadPending())->toBe(['status' => 'offline', 'uploaded' => []])
        ->and($service->list()->firstWhere('name', $first)['uploaded'])->toBeFalse();
    Process::assertDidntRun(fn (PendingProcess $p) => $p->command[0] === 'rclone');

    // Back online: both the old and the new zip go up, oldest first.
    $this->online = true;
    $this->travel(1)->minutes();
    $second = basename($service->create());
    $result = $service->uploadPending();

    expect($result['status'])->toBe('done')
        ->and($result['uploaded'])->toBe([$first, $second])
        ->and($service->list()->pluck('uploaded')->unique()->all())->toBe([true]);

    // Nothing left to upload.
    expect($service->uploadPending())->toBe(['status' => 'done', 'uploaded' => []]);
});

test('rclone gets an explicit --config when RCLONE_CONFIG is set', function () {
    config(['backup.rclone_config' => '/home/hotel/rclone.conf']);
    app(BackupService::class)->create();
    app(BackupService::class)->uploadPending();

    Process::assertRan(fn (PendingProcess $p) => $p->command[0] === 'rclone'
        && array_slice($p->command, 1, 2) === ['--config', '/home/hotel/rclone.conf']
        && in_array('gdrive:hotel-backups', $p->command, true));
});

test('backup times are shown in hotel time, not UTC', function () {
    $this->travelTo(Carbon::parse('2026-11-20 16:14:00', 'Asia/Dhaka'));
    $path = app(BackupService::class)->create();
    touch($path, now()->getTimestamp());

    expect(app(BackupService::class)->list()->first()['created_at']->format('H:i'))->toBe('16:14');
});

test('a failed upload stays pending', function () {
    $service = app(BackupService::class);
    $service->create();
    $this->rcloneFails = true;

    $result = $service->uploadPending();

    expect($result['status'])->toBe('failed')->and($result['error'])->toBe('network down')
        ->and($service->list()->first()['uploaded'])->toBeFalse();
});

test('upload is disabled when no rclone remote is configured', function () {
    config(['backup.rclone_remote' => '']);
    app(BackupService::class)->create();

    expect(app(BackupService::class)->uploadPending()['status'])->toBe('disabled');
});

test('backup:run command creates and uploads; offline still succeeds', function () {
    $this->artisan('backup:run')->expectsOutputToContain('Backup created')->expectsOutputToContain('Uploaded')->assertSuccessful()->run();

    $this->travel(1)->minutes();
    $this->online = false;
    $this->artisan('backup:run')->expectsOutputToContain('No internet')->assertSuccessful()->run();

    $this->travel(1)->minutes();
    $this->artisan('backup:run --no-upload')->doesntExpectOutputToContain('Upload')->assertSuccessful()->run();
});

test('backup:run fails loudly when the dump fails', function () {
    Process::fake(['*' => Process::result(errorOutput: 'mysqldump: not found', exitCode: 127)]);

    $this->artisan('backup:run')->expectsOutputToContain('Backup FAILED')->assertFailed();
});

test('only the owner can see, make and download backups', function () {
    $name = basename(app(BackupService::class)->create());
    $staff = User::factory()->staff()->create();
    $owner = User::factory()->owner()->create(['locale' => 'en']);

    $this->actingAs($staff)->get(route('backups.index'))->assertForbidden();
    $this->actingAs($staff)->get(route('backups.download', $name))->assertForbidden();

    $this->actingAs($owner)->get(route('backups.index'))->assertOk()->assertSee($name);
    $this->actingAs($owner)->get(route('backups.download', $name))->assertOk()->assertDownload($name);
});

test('download refuses anything that is not a backup file name', function (string $name) {
    $this->actingAs(User::factory()->owner()->create())->get('/backups/'.rawurlencode($name).'/download')->assertNotFound();
})->with(['..%2F.env', 'uploaded.json', 'hotel-backup-2026-01-01_000000.zip']);

test('owner presses Backup now', function () {
    $this->actingAs(User::factory()->owner()->create());

    Livewire::test('pages::backups.index')->call('backupNow');

    expect(app(BackupService::class)->list())->toHaveCount(1)
        ->and(app(BackupService::class)->list()->first()['uploaded'])->toBeTrue();
});
