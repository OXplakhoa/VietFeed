<x-admin-layout>
    <x-slot name="title">{{ $source->name }} — Quản trị VietFeed</x-slot>
    @php
        $states = ['healthy' => ['Ổn định', 'ok'], 'warning' => ['Cần để ý', 'slow'], 'failed' => ['Lỗi', 'bad'], 'stale' => ['Lâu không có tin', 'slow'], 'critical' => ['Lỗi nhiều lần', 'bad'], 'disabled' => ['Đang tắt', 'off'], 'never_fetched' => ['Chưa lấy lần nào', 'off'], 'success' => ['Lấy được', 'ok'], 'queued' => ['Đang chờ', 'off']];
        $state = fn ($status) => $states[$status] ?? ['Không rõ', 'off'];
        $at = fn ($time) => $time?->timezone('Asia/Ho_Chi_Minh')->format('H:i, d/m/Y') ?? 'Chưa có';
    @endphp

    <a class="ad-back" href="{{ route('admin.sources.index') }}">‹ Nguồn tin</a>
    <header class="ad-head"><h1>{{ $source->name }}</h1><p><span class="ad-st is-{{ $state($source->health_status)[1] }}">{{ $state($source->health_status)[0] }}</span></p>
        <div class="ad-row ad-end">
            @can(\App\Authorization\Permissions::OPERATIONS)
            <form action="{{ route('admin.sources.retry', $source) }}" method="POST">@csrf<button class="ad-btn ad-go">Lấy tin ngay</button></form>
            <form action="{{ route('admin.sources.test', $source) }}" method="POST">@csrf<button class="ad-btn">Thử đọc</button></form>
            @endcan
            <form action="{{ route('admin.sources.toggle-active', $source) }}" method="POST">@csrf @method('PATCH')<input type="hidden" name="active" value="{{ $source->is_active ? 0 : 1 }}"><button class="ad-btn">{{ $source->is_active ? 'Tắt nguồn' : 'Bật nguồn' }}</button></form>
            <a href="{{ route('admin.sources.edit', $source) }}" class="ad-btn">Sửa</a>
        </div>
    </header>
    @if($source->last_error_type)<p class="ad-alert"><span title="{{ $source->last_error_message }}">Lần lấy tin gần nhất bị lỗi: {{ Str::lcfirst(\App\Admin\Words::feedError($source->last_error_type, $source->last_error_message)) }}.</span></p>@endif

    <div class="ad-case">
        <div>
            <section><h2 class="mb-2">Bài viết từ nguồn này</h2>
                <table class="ad-list">
                    <thead><tr><th>Bài viết</th><th>Độc giả</th><th>Ngày đăng</th></tr></thead>
                    <tbody>@forelse($articles as $a)
                        <tr><td class="ad-main-cell"><a class="ad-clamp" href="{{ route('admin.articles.show', $a) }}">{{ $a->title }}</a></td><td data-l="Độc giả" class="text-nowrap">{{ $a->bookmarks_count }} lưu</td><td data-l="Ngày đăng">{{ $a->published_at?->format('d/m/Y') ?? 'Không rõ' }}</td></tr>
                    @empty<tr><td colspan="3" class="ad-none">Chưa có bài viết.</td></tr>@endforelse</tbody>
                </table>
                {{ $articles->links() }}
            </section>
            <section><h2 class="mb-2">Các lần lấy tin gần đây</h2>
                @unless($historyAvailable)<p class="ad-alert">Lịch sử lấy tin tạm thời không khả dụng.</p>
                @else
                <table class="ad-list">
                    <thead><tr><th>Kết quả</th><th>Số bài</th><th>Lúc</th><th>Lỗi</th></tr></thead>
                    <tbody>@forelse($recentLogs as $log)
                        <tr><td class="ad-main-cell"><span class="ad-st is-{{ $state($log->status)[1] }}">{{ $state($log->status)[0] }}</span></td>
                            <td data-l="Số bài">{{ $log->items_found === null ? 'Không rõ' : $log->items_found.' đọc được, '.($log->items_created ?? 0).' mới' }}</td>
                            <td data-l="Lúc"><span>{{ $log->started_at?->timezone('Asia/Ho_Chi_Minh')->format('H:i, d/m') ?? 'Chưa chạy' }}<small>{{ ['scheduled_fetch' => 'Theo lịch', 'manual_retry' => 'Lấy tay', 'rss_test' => 'Thử đọc'][$log->type] ?? $log->type }}</small></span></td>
                            <td data-l="Lỗi">@if($log->error_type)<span title="{{ $log->error_message }}">{{ \App\Admin\Words::feedError($log->error_type, $log->error_message) }}</span>@else Không @endif</td></tr>
                    @empty<tr><td colspan="4" class="ad-none">Chưa lấy lần nào.</td></tr>@endforelse</tbody>
                </table>
                @endunless
            </section>
        </div>
        <aside><section><h2>Thông tin</h2>
            <dl class="ad-facts">
                @foreach(['Chủ đề' => $source->category->name ?? 'Chưa có', 'Bài đã lấy' => number_format($articles->total(), 0, ',', '.'), 'Lấy được gần nhất' => $at($source->last_successful_fetch_at), 'Lỗi gần nhất' => $at($source->last_failed_fetch_at), 'Lỗi liên tiếp' => $source->consecutive_failures, 'Lần cuối đọc được' => ($source->last_valid_items ?? 0).' bài', 'Trong đó đã có sẵn' => ($source->last_duplicate_count ?? 0).' bài'] as $label => $value)
                    <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                @endforeach
            </dl>
            <p class="ad-mut ad-break">Trang báo: <a href="{{ $source->url }}" target="_blank" rel="noopener">{{ $source->url }}</a><br>Địa chỉ lấy tin: <a href="{{ $source->feed_url }}" target="_blank" rel="noopener">{{ $source->feed_url }}</a></p>
        </section></aside>
    </div>
</x-admin-layout>
