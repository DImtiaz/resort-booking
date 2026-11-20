<?php

namespace App\Support;

/** "Is the internet reachable right now?" — a quick TCP connect, never blocks for long. */
class InternetCheck
{
    public function isOnline(): bool
    {
        $socket = @fsockopen(
            config('backup.online_check_host'),
            config('backup.online_check_port'),
            $errno,
            $errstr,
            config('backup.online_check_timeout'),
        );

        if ($socket === false) {
            return false;
        }
        fclose($socket);

        return true;
    }
}
