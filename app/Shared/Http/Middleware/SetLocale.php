<?php

declare(strict_types=1);

namespace App\Shared\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets the application locale from the Accept-Language header.
 *
 * Falls back to the configured app locale when the header is absent
 * or the locale is not supported.
 */
final class SetLocale
{
    /** @param string[] $supported */
    public function __construct(
        private readonly array $supported = ['en'],
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->getPreferredLanguage($this->supported) ?? config('app.locale', 'en');

        App::setLocale($locale);

        return $next($request);
    }
}
