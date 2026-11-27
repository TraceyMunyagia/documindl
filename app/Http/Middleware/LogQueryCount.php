<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Local development only: adds an X-Query-Count header to every response,
 * and logs a warning when a request runs more queries than expected.
 */
class LogQueryCount
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->isLocal()) {
            return $next($request);
        }

        $count = 0;
        $milliseconds = 0.0;

        DB::listen(function (QueryExecuted $query) use (&$count, &$milliseconds): void {
            $count++;
            $milliseconds += $query->time;
        });

        $response = $next($request);

        $response->headers->set('X-Query-Count', (string) $count);

        if ($count > (int) config('documind.debug.query_warning_threshold')) {
            Log::warning("{$count} queries for {$request->method()} /{$request->path()}", [
                'total_ms' => round($milliseconds, 1),
            ]);
        }

        return $response;
    }
}
