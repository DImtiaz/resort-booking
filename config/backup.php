<?php

return [
    // Where zip files are kept on the laptop. The newest `keep` files are kept, older ones deleted.
    'path' => env('BACKUP_PATH', storage_path('backups')),
    'keep' => (int) env('BACKUP_KEEP', 30),

    // Database connection to dump (null = the app's default connection).
    'connection' => env('BACKUP_DB_CONNECTION'),

    // mysqldump / mariadb-dump. On Laragon e.g. C:\laragon\bin\mysql\mariadb-12.3.2-winx64\bin\mysqldump.exe
    // If it is on the PATH, "mysqldump" is enough.
    'dump_binary' => env('BACKUP_DUMP_BINARY', 'mysqldump'),

    // Google Drive upload with rclone (https://rclone.org). Leave RCLONE_REMOTE empty to disable uploading.
    'rclone_binary' => env('RCLONE_BINARY', 'rclone'),
    'rclone_remote' => env('RCLONE_REMOTE', ''),
    // Full path to rclone.conf. Required for the "Backup now" button (the web server has no home folder),
    // e.g. C:\Users\Hotel\AppData\Roaming\rclone\rclone.conf
    'rclone_config' => env('RCLONE_CONFIG', ''),

    // Quick "is the internet up?" check before uploading (TCP connect, a few seconds at most).
    'online_check_host' => env('BACKUP_ONLINE_HOST', 'www.googleapis.com'),
    'online_check_port' => (int) env('BACKUP_ONLINE_PORT', 443),
    'online_check_timeout' => 3,

    // Uploaded photos and settings files included in each backup (paths on the private "local" disk).
    'storage_directories' => ['booking-photos', 'settings'],
];
