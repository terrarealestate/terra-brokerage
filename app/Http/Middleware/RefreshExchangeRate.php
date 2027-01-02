<?php

namespace App\Http\Middleware;

use App\Services\ExchangeRate;
use Closure;
use Illuminate\Http\Request;
use Throwable;

/** The server has no cron job, so the daily rate update runs after a visitor's page was sent. */
class RefreshExchangeRate
{
    public function handle(Request $request, Closure $next)
    {
        return $next($request);
    }

    public function terminate(Request $request, $response): void
    {
        try {
            ExchangeRate::refreshIfDue();
        } catch (Throwable $e) {
            report($e); // never a reason to break a page
        }
    }
}
