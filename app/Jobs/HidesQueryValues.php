<?php

namespace App\Jobs;

use Closure;
use Illuminate\Database\QueryException;
use RuntimeException;

/** Job middleware. A failed job is kept with its full error text, and a database error quotes names and numbers. */
class HidesQueryValues
{
    public function handle(object $job, Closure $next): mixed
    {
        try {
            return $next($job);
        } catch (QueryException $e) {
            report($e);
            // Without the original as "previous": it would be stored too.
            throw new RuntimeException('Database error '.($e->errorInfo[1] ?? $e->getCode()).'. See the server log.');
        }
    }
}
