<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * One answer for both ways an admin action is sent: the desk posts in place and reads JSON, a plain
 * form gets a redirect with a message. `undo` is the request that takes the action back.
 */
trait Answers
{
    /** @param  array{url: string, method?: string, data?: array<string, mixed>}|null  $undo */
    protected function done(Request $request, string $message, ?array $undo = null, ?RedirectResponse $to = null): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'undo' => $undo]);
        }

        return ($to ?? back())->with('success', $message)->with('undo', $undo);
    }

    protected function refused(Request $request, string $message, ?RedirectResponse $to = null): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 422);
        }

        return ($to ?? back()->withInput())->with('error', $message);
    }
}
