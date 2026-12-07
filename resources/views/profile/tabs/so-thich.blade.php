{{-- Tab: Sở thích --}}
@php
    $icons = [
        'thoi-su'    => 'bi-newspaper',
        'the-gioi'   => 'bi-globe2',
        'kinh-doanh' => 'bi-briefcase',
        'cong-nghe'  => 'bi-cpu',
        'the-thao'   => 'bi-trophy',
        'giai-tri'   => 'bi-music-note-beamed',
        'suc-khoe'   => 'bi-heart-pulse',
        'giao-duc'   => 'bi-book',
    ];
@endphp

@php $editionNow = app(\App\Content\Edition::class)->current(); @endphp
<section class="vf-p-panel" aria-labelledby="edition-heading">
    <div class="vf-p-panel__head">
        <div>
            <p class="vf-p-eyebrow">Ấn bản</p>
            <h2 class="vf-p-heading" id="edition-heading">Bạn muốn đọc ấn bản nào?</h2>
            <p class="vf-p-lead">
                Ấn bản Việt Nam tổng hợp báo chí trong nước. Ấn bản Quốc tế mang đến tin từ BBC, The Guardian và The New York Times, giữ nguyên tiêu đề tiếng Anh.
            </p>
        </div>
    </div>
    <form method="POST" action="{{ route('edition.switch') }}" class="vf-p-actions">
        @csrf
        <input type="hidden" name="back" value="{{ route('profile.edit', ['tab' => 'so-thich'], false) }}">
        @foreach(\App\Content\Edition::LABELS as $key => $label)
            <button type="submit" name="edition" value="{{ $key }}"
                    class="vf-p-btn {{ $editionNow === $key ? 'vf-p-btn--primary' : 'vf-p-btn--ghost' }}"
                    aria-pressed="{{ $editionNow === $key ? 'true' : 'false' }}">
                @if($editionNow === $key)<i class="bi bi-check2" aria-hidden="true"></i>@endif{{ $label }}
            </button>
        @endforeach
    </form>
</section>

<section class="vf-p-panel" aria-labelledby="preferences-heading">
    <div class="vf-p-panel__head">
        <div>
            <p class="vf-p-eyebrow">Cá nhân hóa</p>
            <h2 class="vf-p-heading" id="preferences-heading">Chuyên mục yêu thích</h2>
            <p class="vf-p-lead">
                Chọn các chuyên mục bạn quan tâm để trang chủ ưu tiên những bài viết phù hợp với bạn.
            </p>
        </div>
    </div>

    @if(session('status') === 'preferences-updated')
        <div class="vf-p-alert vf-p-alert--ok" role="status">
            <i class="bi bi-check-circle" aria-hidden="true"></i>
            <span>Đã lưu chuyên mục yêu thích của bạn.</span>
        </div>
    @endif

    @if($errors->has('categories') || $errors->has('categories.*'))
        <div class="vf-p-alert vf-p-alert--danger" role="alert">
            <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
            <span>{{ $errors->first('categories') ?: $errors->first('categories.*') }}</span>
        </div>
    @endif

    @if(!$user->hasVerifiedEmail())
        <div class="vf-p-alert vf-p-alert--info">
            <i class="bi bi-envelope-check" aria-hidden="true"></i>
            <span>Hãy xác minh địa chỉ email ở khung phía trên để lưu các chuyên mục yêu thích của bạn.</span>
        </div>
    @endif

    @if($categories->isEmpty())
        <div class="vf-p-empty">Hiện chưa có chuyên mục nào để lựa chọn.</div>
    @else
        <form method="POST" action="{{ route('profile.preferences') }}">
            @csrf @method('PUT')

            <div class="vf-p-cat-grid">
                @foreach($categories as $cat)
                    @php
                        $catId = (string) $cat->getKey();
                        $checked = in_array($catId, $selectedCategories, true);
                    @endphp
                    <label class="vf-p-cat-card {{ $checked ? 'is-selected' : '' }}" for="pref-cat-{{ $catId }}">
                        <input type="checkbox"
                               id="pref-cat-{{ $catId }}"
                               name="categories[]"
                               value="{{ $catId }}"
                               {{ $checked ? 'checked' : '' }}
                               @disabled(!$user->hasVerifiedEmail())
                               onchange="this.closest('.vf-p-cat-card').classList.toggle('is-selected', this.checked)">
                        <i class="bi {{ $icons[$cat->slug] ?? 'bi-tag' }} vf-p-cat-card__icon" aria-hidden="true"></i>
                        <span class="vf-p-cat-card__name">{{ $cat->name }}</span>
                    </label>
                @endforeach
            </div>

            <div class="vf-p-actions">
                <button type="submit" class="vf-p-btn vf-p-btn--primary" @disabled(!$user->hasVerifiedEmail())>
                    <i class="bi bi-check2" aria-hidden="true"></i>Lưu sở thích
                </button>
            </div>
        </form>
    @endif
</section>
