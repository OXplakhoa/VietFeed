<?php

namespace App\Http\Middleware;

use App\Content\Edition;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocaleFromEdition
{
    public function __construct(private Edition $edition) {}

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $this->edition->isInternational() ? 'en' : 'vi';

        app()->setLocale($locale);
        app()->setFallbackLocale($locale);
        Carbon::setLocale($locale);
        CarbonImmutable::setLocale($locale);

        return $next($request);
    }
}
