<x-app-layout>
    <x-slot name="title">{{ __('VietFeed Pro — Gói đọc không giới hạn') }}</x-slot>
    <x-slot name="meta">
        <x-share-meta :title="__('VietFeed Pro — Gói đọc không giới hạn')" :url="\App\Support\ShareMeta::url('pricing')"
            :description="__('Đọc không giới hạn, theo dõi trọn câu chuyện từ nhiều tờ báo.')" />
    </x-slot>

    @push('styles')
    <style>
        .pricing-press {
            position: relative;
            overflow: hidden;
            border: 1px solid rgba(230,57,70,.28);
            border-radius: 26px;
            background:
                radial-gradient(circle at 12% 8%, rgba(230,57,70,.22), transparent 28%),
                linear-gradient(135deg, color-mix(in srgb, var(--surface) 92%, #e63946), var(--surface));
        }
        .pricing-press::after {
            content: "PRO";
            position: absolute;
            right: -1.2rem;
            bottom: -2.4rem;
            font-family: 'Playfair Display', serif;
            font-size: clamp(7rem, 18vw, 15rem);
            line-height: 1;
            color: rgba(230,57,70,.07);
            pointer-events: none;
        }
        .pricing-press h1,
        .pricing-plan h2,
        .pricing-proof h3 {
            font-variant-numeric: lining-nums;
        }
        .pricing-lead,
        .pricing-proof p {
            text-wrap: pretty;
        }
        .pricing-price {
            font-variant-numeric: lining-nums tabular-nums;
            white-space: nowrap;
        }
        .pricing-actions .btn-accent,
        .pricing-actions .btn-outline-accent {
            min-height: 44px;
            padding: .625rem 1.25rem;
            justify-content: center;
            transition: background-color 180ms cubic-bezier(0.16, 1, 0.3, 1), color 180ms cubic-bezier(0.16, 1, 0.3, 1), transform 180ms cubic-bezier(0.16, 1, 0.3, 1);
        }
        .pricing-proof {
            border: 1px solid var(--border);
            background: color-mix(in srgb, var(--surface) 88%, transparent);
            border-radius: 16px;
        }
        .pricing-plan {
            position: relative;
            border: 1px solid rgba(230,57,70,.34);
            border-radius: 22px;
            background: var(--surface);
            box-shadow: 0 28px 80px rgba(0,0,0,.18);
        }
        .pricing-plan__stamp {
            display: inline-flex;
            gap: .35rem;
            align-items: center;
            padding: .35rem .7rem;
            border: 1px solid rgba(230,57,70,.3);
            border-radius: 999px;
            color: var(--accent);
            background: rgba(230,57,70,.1);
            font-size: .75rem;
            font-weight: 700;
            letter-spacing: .06em;
            text-transform: uppercase;
        }
        @media (prefers-reduced-motion: reduce) {
            .pricing-actions .btn-accent,
            .pricing-actions .btn-outline-accent {
                transition: background-color 150ms cubic-bezier(0.16, 1, 0.3, 1), color 150ms cubic-bezier(0.16, 1, 0.3, 1);
            }
            .pricing-actions .btn-accent:hover {
                transform: none;
            }
        }
    </style>
    @endpush

    <div class="container py-5" style="max-width:1080px">
        <div class="pricing-press p-4 p-lg-5 mb-4">
            <div class="row align-items-center g-4 position-relative" style="z-index:1">
                <div class="col-lg-7">
                    <div class="pricing-plan__stamp mb-3"><i class="bi bi-stars"></i> {{ __('Gói thành viên') }}</div>
                    <h1 class="serif mb-3" style="font-size:clamp(2.4rem,7vw,5.5rem);line-height:1.02;color:var(--text)">
                        VietFeed Pro
                    </h1>
                    <p class="pricing-lead mb-4" style="color:var(--text-secondary);font-size:1.02rem;max-width:620px">
                        {{ __('Mở bài không giới hạn trong VietFeed: không phải chờ làm mới lượt đọc, không gián đoạn mạch đọc, vẫn giữ tinh thần báo chí gọn gàng.') }}
                    </p>
                    <div class="d-flex flex-wrap gap-2 pricing-actions">
                        @auth
                            @if($isPro || $paymentFailed)
                            <a href="{{ route('billing.portal') }}" class="btn-accent" style="text-decoration:none">
                                <i class="bi bi-credit-card me-1"></i>{{ __('Quản lý thanh toán') }}
                            </a>
                            @elseif(auth()->user()->hasVerifiedEmail())
                            <form method="POST" action="{{ route('billing.checkout') }}" class="m-0">
                                @csrf
                                <button type="submit" class="btn-accent" @disabled(! $priceIdConfigured)>
                                    <i class="bi bi-lock-fill me-1"></i>{{ __('Nâng cấp lên Pro') }}
                                </button>
                            </form>
                            @else
                            <a href="{{ route('verification.notice') }}" class="btn-accent" style="text-decoration:none">
                                {{ __('Xác minh email để nâng cấp') }}
                            </a>
                            @endif
                        @else
                        <a href="{{ route('register') }}" class="btn-accent" style="text-decoration:none">{{ __('Tạo tài khoản để nâng cấp') }}</a>
                        <a href="{{ route('login') }}" class="btn-outline-accent" style="text-decoration:none">{{ __('Đăng nhập') }}</a>
                        @endauth
                    </div>
                    @if($paymentFailed)
                    <div class="mt-3" style="color:#f59e0b;font-size:.9rem"><i class="bi bi-exclamation-triangle me-1"></i>{{ __('Thanh toán gia hạn thất bại — cập nhật phương thức thanh toán để tiếp tục dùng Pro.') }}</div>
                    @elseif($cancelsAt)
                    <div class="mt-3" style="color:#f59e0b;font-size:.9rem"><i class="bi bi-calendar-x me-1"></i>{{ __('VietFeed Pro đến hết ngày :date — đã hủy gia hạn.', ['date' => $cancelsAt->format(app()->getLocale() === 'en' ? 'M j, Y' : 'd/m/Y')]) }}</div>
                    @endif
                    @unless($priceIdConfigured)
                    <div class="mt-3" style="color:#f59e0b;font-size:.86rem">
                        <i class="bi bi-exclamation-triangle me-1"></i>{{ __('Gói VietFeed Pro hiện tạm ngừng mở đăng ký mới. Vui lòng quay lại sau.') }}
                    </div>
                    @endunless
                </div>

                <div class="col-lg-5">
                    <div class="pricing-plan p-4">
                        <div class="d-flex justify-content-between align-items-start mb-3">
                            <div>
                                <div style="color:var(--text-muted);font-size:.78rem;text-transform:uppercase;letter-spacing:.1em">{{ __('Gói tháng') }}</div>
                                <h2 class="serif mb-0" style="font-size:1.75rem;color:var(--text)">Pro</h2>
                            </div>
                        </div>
                        <div class="mb-3">
                            <span class="serif pricing-price" style="font-size:2.8rem;color:var(--text);line-height:1">49.000₫</span>
                            <span style="color:var(--text-muted)">{{ __('/ tháng') }}</span>
                        </div>
                        <ul class="list-unstyled m-0" style="color:var(--text-secondary);font-size:.92rem">
                            <li class="mb-2"><i class="bi bi-check2-circle me-2" style="color:#22c55e"></i>{{ __('Không giới hạn lượt mở bài') }}</li>
                            <li class="mb-2"><i class="bi bi-check2-circle me-2" style="color:#22c55e"></i>{{ __('Huy hiệu Pro trên hồ sơ và bình luận') }}</li>
                            <li class="mb-2"><i class="bi bi-check2-circle me-2" style="color:#22c55e"></i>{{ __('Hủy gói bất cứ lúc nào') }}</li>
                            <li><i class="bi bi-check2-circle me-2" style="color:#22c55e"></i>{{ __('Tóm tắt so sánh cách các báo đưa tin') }}</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-3">
            @foreach([
                ['icon' => 'bi-ticket-perforated', 'title' => __('Không đếm lượt'), 'body' => __('Đọc thoải mái mọi bài viết trên VietFeed mà không bị giới hạn số lượt mỗi ngày.')],
                ['icon' => 'bi-shield-check', 'title' => __('Thanh toán an toàn'), 'body' => __('Gói Pro được kích hoạt ngay sau khi thanh toán; bạn có thể quản lý hoặc hủy gói bất cứ lúc nào trong mục Gói Pro & thanh toán của hồ sơ.')],
                ['icon' => 'bi-newspaper', 'title' => __('Đúng chất VietFeed'), 'body' => __('Đọc đầy đủ tin tức tổng hợp trong VietFeed và luôn có liên kết dẫn trực tiếp tới trang gốc của tờ báo.')],
            ] as $item)
            <div class="col-md-4">
                <div class="pricing-proof h-100 p-3">
                    <i class="bi {{ $item['icon'] }}" style="color:var(--accent);font-size:1.35rem"></i>
                    <h3 class="serif mt-2 mb-1" style="font-size:1.25rem;color:var(--text)">{{ $item['title'] }}</h3>
                    <p class="mb-0" style="font-size:.88rem;color:var(--text-muted)">{{ $item['body'] }}</p>
                </div>
            </div>
            @endforeach
        </div>
    </div>
</x-app-layout>
