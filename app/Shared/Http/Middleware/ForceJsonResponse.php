<?php

declare(strict_types=1);

namespace App\Shared\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Forces all requests to expect a JSON response.
 *
 * This ensures Laravel returns JSON error responses (e.g. validation errors,
 * auth errors) rather than HTML redirects, even if the client did not send
 * an Accept: application/json header.
 *
 * Register this middleware in bootstrap/app.php for the api middleware group.
 */
final class ForceJsonResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');

        return $next($request);
    }
}
