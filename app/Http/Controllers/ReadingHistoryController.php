<?php

namespace App\Http\Controllers;

use App\ReadingHistory\ReadingHistory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReadingHistoryController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'enabled' => ['required', 'boolean'],
        ]);

        $enabled = $request->boolean('enabled');
        $user = $request->user();
        $user->update(['reading_history_enabled' => $enabled]);
        ReadingHistory::forgetSignalCache((string) $user->id);

        return redirect()
            ->route('profile.edit', ['tab' => 'so-thich'])
            ->with('status', $enabled ? 'reading-history-enabled' : 'reading-history-disabled');
    }

    public function destroy(Request $request, ReadingHistory $history): RedirectResponse
    {
        $user = $request->user();
        $history->erase((string) $user->id, $user->created_at ?? now()->subMonths(59));

        return redirect()
            ->route('profile.edit', ['tab' => 'so-thich'])
            ->with('status', 'reading-history-erased');
    }
}
