<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Base class for tests in tests/MariaDB (Pest group "mariadb").
 * Runs against a real MariaDB database (DB_TEST_DATABASE, default hotel_booking_test)
 * so row locking (SELECT ... FOR UPDATE) and date comparisons behave as in production.
 *
 * Run: php artisan test --group=mariadb
 */
abstract class MariaDbTestCase extends TestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $database = $app['config']->get('database.connections.mariadb_testing.database');

        // RefreshDatabase wipes the database: never let that happen to the live one.
        if (! str_ends_with((string) $database, '_test')) {
            throw new RuntimeException("Refusing to run MariaDB tests against [{$database}]: the name must end with _test.");
        }

        $app['config']->set('database.default', 'mariadb_testing');

        try {
            DB::connection('mariadb_testing')->getPdo();
        } catch (Throwable $e) {
            throw new RuntimeException(
                "Cannot connect to MariaDB test database [{$database}]. Start MariaDB and create it:\n".
                "  CREATE DATABASE {$database} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\n".
                'Original error: '.$e->getMessage()
            );
        }

        return $app;
    }
}
