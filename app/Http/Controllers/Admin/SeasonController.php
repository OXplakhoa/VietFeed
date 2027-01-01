<?php

namespace App\Http\Controllers\Admin;

use App\Content\SiteSeason;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class SeasonController extends Controller
{
    public function index(SiteSeason $season): View
    {
        return view('admin.season.index', ['saved' => $season->saved() ?? SiteSeason::NONE]);
    }

    public function update(Request $request, SiteSeason $season): RedirectResponse
    {
        $choice = $request->validate(
            ['season' => ['required', 'string', Rule::in(array_keys(SiteSeason::LABELS))]],
            ['season.*' => 'Hãy chọn một giao diện.'],
        )['season'];
        $season->set($choice === SiteSeason::NONE ? null : $choice, (string) $request->user()->getKey());

        return redirect()->route('admin.season.index')->with('success', $choice === SiteSeason::NONE
            ? 'Trang báo đã về giao diện thường.'
            : 'Trang báo đã đổi sang giao diện '.SiteSeason::LABELS[$choice].'.');
    }
}
