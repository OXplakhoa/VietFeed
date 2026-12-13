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
                Ấn bản Việt Nam tổng hợp báo chí trong nước. Ấn bản Quốc tế mang đến tin từ BBC, The Guardian và The New York Times, giữ nguyên tiêu đề tiếng Anh. Ấn bản Nhật Bản mang đến tin từ NHK, Asahi Shimbun và Jiji Press, giữ nguyên tiêu đề tiếng Nhật.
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

@php
    $levelLabels = ['primary' => 'Ưu tiên', 'extra' => 'Thêm', '' => 'Bình thường', 'hidden' => 'Ẩn'];
@endphp
<section class="vf-p-panel" aria-labelledby="publishers-heading">
    <div class="vf-p-panel__head">
        <div>
            <p class="vf-p-eyebrow">Nguồn báo</p>
            <h2 class="vf-p-heading" id="publishers-heading">Tờ báo bạn tin đọc</h2>
            <p class="vf-p-lead">
                <strong>Ưu tiên</strong> tờ báo chính của bạn, chọn <strong>Thêm</strong> cho những tờ bạn muốn đọc kèm. Bài từ các tờ này được đưa lên trước trên trang chủ, nhưng tin lớn từ báo khác vẫn hiện. Chọn <strong>Ẩn</strong> để không thấy một tờ báo nữa.
            </p>
        </div>
    </div>

    @if(session('status') === 'publishers-updated')
        <div class="vf-p-alert vf-p-alert--ok" role="status">
            <i class="bi bi-check-circle" aria-hidden="true"></i>
            <span>Đã lưu lựa chọn nguồn báo của bạn.</span>
        </div>
    @endif

    @if(empty($publishers))
        <div class="vf-p-empty">Hiện chưa có tờ báo nào để lựa chọn.</div>
    @else
        <form method="POST" action="{{ route('profile.publishers') }}">
            @csrf @method('PUT')
            @foreach($publishers as $edition => $rows)
                <h3 class="vf-p-subheading">{{ \App\Content\Edition::LABELS[$edition] ?? $edition }}</h3>
                <ul class="vf-p-pubs">
                    @foreach($rows as $row)
                        @php $pubId = 'pub-'.\Illuminate\Support\Str::slug($edition.'-'.$row['name']); @endphp
                        <li class="vf-p-pub">
                            <span class="vf-p-pub__name" id="{{ $pubId }}">{{ $row['name'] }}</span>
                            <span class="vf-p-seg" role="radiogroup" aria-labelledby="{{ $pubId }}">
                                @foreach($levelLabels as $value => $label)
                                    <label class="vf-p-seg__opt vf-p-seg__opt--{{ $value ?: 'none' }}">
                                        <input type="radio" name="publishers[{{ $row['name'] }}]" value="{{ $value }}"
                                               @checked(($row['level'] ?? '') === $value)>
                                        <span>{{ $label }}</span>
                                    </label>
                                @endforeach
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endforeach

            <div class="vf-p-actions">
                <button type="submit" class="vf-p-btn vf-p-btn--primary">
                    <i class="bi bi-check2" aria-hidden="true"></i>Lưu nguồn báo
                </button>
            </div>
        </form>
    @endif
</section>

@php $historyEnabled = $user->readingHistoryEnabled(); @endphp
<section class="vf-p-panel" aria-labelledby="reading-history-heading">
    <div class="vf-p-panel__head">
        <div>
            <p class="vf-p-eyebrow">Lịch sử đọc</p>
            <h2 class="vf-p-heading" id="reading-history-heading">Lịch sử đọc của bạn</h2>
            <p class="vf-p-lead">
                Lưu lại các bài bạn đã mở để hiển thị mục Đọc gần đây, tính chuỗi đọc và gợi ý bài viết phù hợp với bạn. Khi bạn tắt tính năng này, VietFeed sẽ ngừng ghi thêm bài mới mà vẫn giữ nguyên những bài đã ghi lại trước đó.
            </p>
        </div>
    </div>

    @if(session('status') === 'reading-history-enabled')
        <div class="vf-p-alert vf-p-alert--ok" role="status">
            <i class="bi bi-check-circle" aria-hidden="true"></i>
            <span>Đã bật ghi lại lịch sử đọc.</span>
        </div>
    @elseif(session('status') === 'reading-history-disabled')
        <div class="vf-p-alert vf-p-alert--ok" role="status">
            <i class="bi bi-pause-circle" aria-hidden="true"></i>
            <span>Đã tạm dừng ghi lại lịch sử đọc. Các bài đã ghi trước đó vẫn được giữ nguyên.</span>
        </div>
    @elseif(session('status') === 'reading-history-erased')
        <div class="vf-p-alert vf-p-alert--ok" role="status">
            <i class="bi bi-check-circle" aria-hidden="true"></i>
            <span>Đã xóa toàn bộ lịch sử đọc của bạn.</span>
        </div>
    @endif

    @if(!$user->hasVerifiedEmail())
        <div class="vf-p-alert vf-p-alert--info">
            <i class="bi bi-envelope-check" aria-hidden="true"></i>
            <span>Hãy xác minh địa chỉ email ở khung phía trên để thay đổi hoặc xóa lịch sử đọc của bạn.</span>
        </div>
    @endif

    <div class="vf-p-toggle-row">
        <div class="vf-p-toggle-row__copy">
            <span class="vf-p-toggle-row__title">Ghi lại các bài mình đã đọc</span>
            <span class="vf-p-hint mb-0">
                {{ $historyEnabled ? 'Đang bật — các bài bạn mở khi đăng nhập sẽ xuất hiện trong mục Đọc gần đây.' : 'Đang tạm tắt — VietFeed không ghi thêm bài bạn mở.' }}
            </span>
        </div>
        <form method="POST" action="{{ route('profile.reading-history.update') }}" class="m-0">
            @csrf @method('PATCH')
            <button type="submit"
                    name="enabled"
                    value="{{ $historyEnabled ? '0' : '1' }}"
                    role="switch"
                    aria-checked="{{ $historyEnabled ? 'true' : 'false' }}"
                    aria-label="Ghi lại các bài mình đã đọc"
                    class="vf-p-switch"
                    @disabled(!$user->hasVerifiedEmail())>
                <span class="vf-p-switch__track" aria-hidden="true">
                    <span class="vf-p-switch__thumb"></span>
                </span>
            </button>
        </form>
    </div>

    <hr class="vf-p-divider">

    <div class="vf-p-actions">
        <form method="POST"
              action="{{ route('profile.reading-history.destroy') }}"
              class="m-0"
              onsubmit="return confirm('Xóa toàn bộ lịch sử đọc của bạn? Thao tác này không thể hoàn tác.')">
            @csrf @method('DELETE')
            <button type="submit" class="vf-p-btn vf-p-btn--danger" @disabled(!$user->hasVerifiedEmail())>
                <i class="bi bi-trash" aria-hidden="true"></i>Xóa toàn bộ lịch sử đọc
            </button>
        </form>
    </div>
</section>
