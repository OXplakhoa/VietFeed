<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsPro
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && $user->isPro()) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('Tính năng này dành cho thành viên VietFeed Pro.'),
                'upsell_url' => route('study.index'),
            ], 402);
        }

        return response()->view('study.upsell', [], 200);
    }
}
