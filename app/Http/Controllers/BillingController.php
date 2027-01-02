<?php

namespace App\Http\Controllers;

use App\Billing\BillingGateway;
use App\Billing\BillingUnavailable;
use App\Billing\InvalidWebhook;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class BillingController extends Controller
{
    public function pricing(Request $request): View
    {
        $user = $request->user();
        $gateway = app(BillingGateway::class);

        return view('billing.pricing', [
            'priceIdConfigured' => filled(config('services.stripe.pro_price_id')),
            'isPro' => $user?->isPro() ?? false,
            'paymentFailed' => $user ? $gateway->hasUnresolvedSubscription($user) : false,
            'cancelsAt' => $user ? $gateway->scheduledCancelAt($user) : null,
        ]);
    }

    public function checkout(Request $request)
    {
        $priceId = config('services.stripe.pro_price_id');

        if (! $priceId) {
            return redirect()->route('pricing')
                ->with('error', __('Chưa cấu hình gói Stripe Pro. Kiểm tra STRIPE_PRO_PRICE_ID trong .env.'));
        }

        if ($request->user()->isPro()) {
            return redirect()->route('profile.reading-pass')
                ->with('success', __('Tài khoản của bạn đang dùng VietFeed Pro.'));
        }

        if (app(BillingGateway::class)->hasUnresolvedSubscription($request->user())) {
            return redirect()->route('profile.reading-pass')
                ->with('error', __('Thanh toán gia hạn gần nhất thất bại. Hãy cập nhật phương thức thanh toán thay vì đăng ký lại.'));
        }

        try {
            $url = app(BillingGateway::class)->checkout($request->user());

            return $url !== null ? redirect()->away($url, 303) : redirect()->route('profile.reading-pass')
                ->with('success', __('Bạn đã đăng ký VietFeed Pro. Trạng thái gói sẽ được cập nhật trong giây lát.'));
        } catch (BillingUnavailable) {
            return redirect()->route('pricing')->with('error', __('Stripe hiện không khả dụng. Vui lòng thử lại sau.'));
        }
    }

    public function portal(Request $request)
    {
        if (! $request->user()->stripe_customer_id) {
            return redirect()->route('pricing')
                ->with('error', __('Bạn chưa có hồ sơ thanh toán Stripe.'));
        }

        try {
            return redirect()->away(app(BillingGateway::class)->portal($request->user()), 303);
        } catch (BillingUnavailable) {
            return redirect()->route('pricing')->with('error', __('Stripe hiện không khả dụng. Vui lòng thử lại sau.'));
        }
    }

    public function webhook(Request $request)
    {
        try {
            app(BillingGateway::class)->receive($request->getContent(), $request->header('Stripe-Signature'));

            return new Response('OK', 200);
        } catch (InvalidWebhook) {
            return new Response('Invalid webhook', 400);
        } catch (\Throwable $e) {
            Log::warning('Billing webhook unavailable', ['exception' => $e::class]);

            return new Response('Webhook temporarily unavailable', 503);
        }
    }

    public function success(): RedirectResponse
    {
        return redirect()->route('profile.reading-pass')
            ->with('success', __('Cảm ơn bạn! Thanh toán đã thành công, gói Pro sẽ được kích hoạt trong giây lát.'))
            ->with('flash_stays', true);
    }
}
