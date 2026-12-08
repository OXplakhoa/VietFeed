<?php

namespace App\Http\Controllers;

use App\Auth\UserSessionIndex;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class ProfileDevicesController extends Controller
{
    public function destroyOthers(Request $request, UserSessionIndex $sessionIndex): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasPassword()) {
            $validator = Validator::make($request->only('current_password'), [
                'current_password' => ['required', 'current_password'],
            ], [
                'current_password.required' => 'Vui lòng nhập mật khẩu hiện tại.',
                'current_password.current_password' => 'Mật khẩu hiện tại không đúng.',
            ]);

            if ($validator->fails()) {
                return redirect()->route('profile.edit', ['tab' => 'bao-mat'])
                    ->withErrors($validator, 'otherDevices');
            }
        }

        $currentId = $request->session()->getId();
        $removed = $sessionIndex->logoutOtherDevices($user, $currentId, $request->session()->getHandler());

        $user->forceFill(['remember_token' => Str::random(60)])->save();
        if ($request->cookies->has(Auth::guard('web')->getRecallerName())) {
            Auth::guard('web')->login($user, remember: true);
        }

        return redirect()->route('profile.edit', ['tab' => 'bao-mat'])
            ->with('status', 'other-devices-logged-out')
            ->with('success', $removed > 0 ? 'Đã đăng xuất khỏi các thiết bị khác.' : 'Không có thiết bị nào khác đang đăng nhập.');
    }
}
