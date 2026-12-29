<?php

namespace Tests\Unit;

use Tests\TestCase;

class QueueConfigTest extends TestCase
{
    public function test_job_stores_use_the_default_connection_when_db_connection_is_unset(): void
    {
        $this->withDbConnection(null, function (): void {
            $database = require config_path('database.php');
            $queue = require config_path('queue.php');

            $this->assertSame('mysql', $database['default']);
            $this->assertSame($database['default'], $queue['batching']['database']);
            $this->assertSame($database['default'], $queue['failed']['database']);
        });
    }

    public function test_job_stores_follow_db_connection(): void
    {
        $this->withDbConnection('pgsql', function (): void {
            $queue = require config_path('queue.php');

            $this->assertSame('pgsql', $queue['batching']['database']);
            $this->assertSame('pgsql', $queue['failed']['database']);
        });
    }

    /**
     * Run the callback with DB_CONNECTION set to the value, or unset for null,
     * then put back whatever was there before.
     */
    private function withDbConnection(?string $value, callable $callback): void
    {
        $key = 'DB_CONNECTION';
        $previous = [
            'getenv' => getenv($key),
            'env' => array_key_exists($key, $_ENV) ? $_ENV[$key] : null,
            'envSet' => array_key_exists($key, $_ENV),
            'server' => array_key_exists($key, $_SERVER) ? $_SERVER[$key] : null,
            'serverSet' => array_key_exists($key, $_SERVER),
        ];

        if ($value === null) {
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);
        } else {
            putenv("{$key}={$value}");
            $_ENV[$key] = $_SERVER[$key] = $value;
        }

        try {
            $callback();
        } finally {
            if ($previous['getenv'] === false) {
                putenv($key);
            } else {
                putenv("{$key}={$previous['getenv']}");
            }

            if ($previous['envSet']) {
                $_ENV[$key] = $previous['env'];
            } else {
                unset($_ENV[$key]);
            }

            if ($previous['serverSet']) {
                $_SERVER[$key] = $previous['server'];
            } else {
                unset($_SERVER[$key]);
            }
        }
    }
}
