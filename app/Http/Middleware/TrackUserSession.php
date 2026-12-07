<?php

namespace App\Http\Middleware;

use App\Auth\UserSessionIndex;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class TrackUserSession
{
    public function __construct(private UserSessionIndex $index) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (Auth::check() && $request->hasSession()) {
            $user = Auth::user();
            if ($user instanceof User && ! $user->isPendingDeletion()) {
                $sid = $request->session()->getId();
                $now = now()->getTimestamp();
                $recentlyTracked = $request->session()->get('_vf_tracked_sid') === $sid
                    && ($now - (int) $request->session()->get('_vf_tracked_at', 0)) < 60;

                if ($sid !== '' && ! $recentlyTracked) {
                    try {
                        $this->index->record($user, $sid, $request);
                        $request->session()->put([
                            '_vf_tracked_sid' => $sid,
                            '_vf_tracked_at' => $now,
                        ]);
                    } catch (Throwable $e) {
                        Log::warning('User session index update unavailable', [
                            'user_id' => (string) $user->id,
                            'exception_type' => $e::class,
                        ]);
                    }
                }
            }
        }

        return $response;
    }
}
