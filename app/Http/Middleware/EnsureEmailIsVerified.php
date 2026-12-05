<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureEmailIsVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user() || $request->user()->hasVerifiedEmail()) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Vui lòng xác minh email để sử dụng tính năng này.',
                'verify_required' => true,
            ], 403);
        }

        // The session's previous URL is overwritten by background GETs such as /api/ticker,
        // so only a real page may be redirected back to; otherwise fall back to home.
        $previous = url()->previous();
        $path = ltrim((string) parse_url($previous, PHP_URL_PATH), '/');
        $target = parse_url($previous, PHP_URL_HOST) !== $request->getHost() || $previous === $request->fullUrl() || $path === 'api' || str_starts_with($path, 'api/')
            ? route('home')
            : $previous;

        return redirect($target)->with('verify_email_required', true);
    }
}
