<?php

namespace App\Listeners;

use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Throwable;

/**
 * Makes /up fail (HTTP 500) when the database, cache or queue is unreachable,
 * so uptime monitors catch more than "PHP is running". The original error is
 * reported to the logs and Sentry under the name of the failing service.
 */
class CheckApplicationHealth
{
    /**
     * Test a database query, a cache write and read, and access to the default queue. The
     * queue check measures connectivity only.
     */
    public function handle(DiagnosingHealth $event): void
    {
        $this->check('database', fn () => DB::select('select 1'));
        $this->check('cache', function () {
            Cache::put('health-check', true, 10);

            if (Cache::get('health-check') !== true) {
                throw new RuntimeException('The cache did not return what was stored.');
            }
        });
        $this->check('queue', fn () => Queue::connection()->size('default'));
    }

    /**
     * Report the original exception for diagnosis and give the health endpoint a short
     * error naming the unavailable service.
     */
    private function check(string $service, callable $probe): void
    {
        try {
            $probe();
        } catch (Throwable $exception) {
            report($exception);

            throw new RuntimeException("The {$service} is unavailable.");
        }
    }
}
