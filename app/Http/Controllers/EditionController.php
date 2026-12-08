<?php

namespace App\Http\Controllers;

use App\Content\Edition;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EditionController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'edition' => ['required', 'string', Rule::in(array_keys(Edition::LABELS))],
            'back' => ['nullable', 'string', 'max:500'],
        ]);

        /** @var User|null $user */
        $user = $request->user();
        if ($user !== null && $user->edition !== $data['edition']) {
            $user->update(['edition' => $data['edition']]);
        }

        return redirect($this->safeBack($data['back'] ?? null))
            ->withCookie(cookie(Edition::COOKIE, $data['edition'], 60 * 24 * 365, sameSite: 'lax'));
    }

    /**
     * Only a same-site path: never "//evil.test" or a full URL to another host.
     */
    private function safeBack(?string $back): string
    {
        if (! is_string($back) || ! str_starts_with($back, '/') || str_starts_with($back, '//') || str_contains($back, '\\')) {
            return route('home');
        }

        $path = parse_url($back, PHP_URL_PATH) ?: '/';
        parse_str((string) parse_url($back, PHP_URL_QUERY), $query);
        // Paginated lists from the other edition would point past their end: start from the top.
        unset($query['page']);

        return url($path).($query === [] ? '' : '?'.http_build_query($query));
    }
}
