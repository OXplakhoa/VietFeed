<x-admin-layout>
    <x-slot name="title">Tình trạng nguồn tin — Quản trị VietFeed</x-slot>
    @php
        $states = [
            'healthy' => ['Ổn định', 'ok'], 'warning' => ['Cần để ý', 'slow'], 'failed' => ['Lỗi', 'bad'], 'stale' => ['Lâu không có tin', 'slow'],
            'critical' => ['Lỗi nhiều lần', 'bad'], 'disabled' => ['Đang tắt', 'off'], 'never_fetched' => ['Chưa lấy lần nào', 'off'], 'success' => ['Lấy được', 'ok'], 'queued' => ['Đang chờ', 'off'],
        ];
        $state = fn ($status) => $states[$status] ?? [$status, 'off'];
        $when = fn ($at) => $at ? $at->locale('vi')->diffForHumans() : 'Chưa có';
    @endphp

    <header class="ad-head"><h1>Nguồn tin</h1><p>Tình trạng lấy tin từ các báo</p></header>
    @include('admin.sources.tabs')

    @if($test = session('test_result'))
        <section class="ad-panel p-3 mb-4">
            <h2>Kết quả thử {{ $test['source'] }}</h2>
            @if($test['error_type'])
                <p class="mb-0"><span title="{{ $test['error_message'] }}">{{ \App\Admin\Words::feedError($test['error_type'], $test['error_message'], $test['http_status']) }}.</span></p>
            @else
                <p>Đọc được {{ $test['valid_items'] }} trên {{ $test['items_found'] }} bài trong {{ $test['duration_ms'] }} ms. Thiếu ảnh {{ $test['missing_image_count'] }}, sai ngày {{ $test['date_parse_error_count'] }}.</p>
                <ul class="ad-lines">@foreach($test['sample_items'] ?? [] as $item)<li><a href="{{ $item['link'] }}" target="_blank" rel="noopener">{{ $item['title'] }}</a></li>@endforeach</ul>
            @endif
        </section>
    @endif
    @unless($historyAvailable)<p class="ad-alert" role="status">Lịch sử lấy tin tạm thời không khả dụng.</p>@endunless

    <div class="ad-tools">
        <nav class="ad-tabs" aria-label="Lọc theo tình trạng">
            <a href="{{ route('admin.sources.health', array_filter(['q' => request('q'), 'category' => request('category')])) }}" @if(! request('status')) aria-current="true" @endif>Tất cả</a>
            @foreach($summary as $status => $count)
                @if($count || request('status') === $status)<a href="{{ route('admin.sources.health', array_filter(['status' => $status, 'q' => request('q'), 'category' => request('category')])) }}" @if(request('status') === $status) aria-current="true" @endif>{{ $state($status)[0] }} {{ $count }}</a>@endif
            @endforeach
        </nav>
        <form method="GET" class="ad-row" role="search">
            <input type="hidden" name="status" value="{{ request('status') }}">
            <input type="search" name="q" value="{{ request('q') }}" class="ad-input" style="width:220px" placeholder="Tìm nguồn tin" aria-label="Tìm nguồn tin">
            <select name="category" class="form-select" style="width:auto" aria-label="Chủ đề" onchange="this.form.submit()"><option value="">Mọi chủ đề</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected((string) request('category') === (string) $category->id)>{{ $category->name }}</option>@endforeach</select>
            <select name="sort" class="form-select" style="width:auto" aria-label="Sắp xếp" onchange="this.form.submit()">@foreach(['name' => 'Theo tên', 'health_status' => 'Theo tình trạng', 'last_successful_fetch_at' => 'Theo lần lấy được', 'consecutive_failures' => 'Theo số lần lỗi'] as $value => $name)<option value="{{ $value }}" @selected(request('sort', 'name') === $value)>{{ $name }}</option>@endforeach</select>
        </form>
    </div>

    <table class="ad-list">
        <thead><tr><th>Nguồn tin</th><th>Tình trạng</th><th>Lấy được gần nhất</th><th>Lần lấy cuối</th><th><span class="visually-hidden">Hành động</span></th></tr></thead>
        <tbody>
        @forelse($sources as $source)
            <tr>
                <td class="ad-main-cell">@can(\App\Authorization\Permissions::CONTENT)<a href="{{ route('admin.sources.show', $source) }}">{{ $source->name }}</a>@else{{ $source->name }}@endcan<small>{{ $source->category->name ?? 'Chưa có chủ đề' }}, {{ number_format($source->articles_count, 0, ',', '.') }} bài</small></td>
                <td data-l="Tình trạng"><span class="ad-st is-{{ $state($source->health_status)[1] }}">{{ $state($source->health_status)[0] }}</span>@if($source->consecutive_failures)<small>{{ $source->consecutive_failures }} lần liên tiếp</small>@endif</td>
                <td data-l="Lấy được">{{ $when($source->last_successful_fetch_at) }}</td>
                <td data-l="Lần cuối" style="max-width:300px">@if($source->last_error_type)<span title="{{ $source->last_error_message }}">{{ \App\Admin\Words::feedError($source->last_error_type, $source->last_error_message) }}</span>@else{{ $source->last_valid_items ?? 0 }} bài đọc được<small>{{ $source->last_duplicate_count ?? 0 }} bài đã có sẵn</small>@endif</td>
                <td class="ad-acts">
                    <form action="{{ route('admin.sources.retry', $source) }}" method="POST">@csrf<button class="ad-txt">Lấy tin ngay</button></form>
                    <form action="{{ route('admin.sources.test', $source) }}" method="POST">@csrf<button class="ad-txt">Thử đọc</button></form>
                    @can(\App\Authorization\Permissions::CONTENT)<form action="{{ route('admin.sources.toggle-active', $source) }}" method="POST">@csrf @method('PATCH')<input type="hidden" name="active" value="{{ $source->is_active ? 0 : 1 }}"><button class="ad-txt">{{ $source->is_active ? 'Tắt' : 'Bật' }}</button></form>@endcan
                </td>
            </tr>
        @empty
            <tr><td colspan="5" class="ad-none">Không có nguồn tin phù hợp.</td></tr>
        @endforelse
        </tbody>
    </table>
    {{ $sources->links() }}

    @if($historyAvailable && $recentLogs->isNotEmpty())
    <section class="mt-5"><h2 class="mb-2">Các lần lấy tin gần đây</h2>
        <table class="ad-list">
            <thead><tr><th>Nguồn tin</th><th>Kết quả</th><th>Số bài</th><th>Lúc</th><th>Lỗi</th></tr></thead>
            <tbody>@foreach($recentLogs as $log)
                <tr><td class="ad-main-cell">{{ $log->source->name }}</td><td data-l="Kết quả"><span class="ad-st is-{{ $state($log->status)[1] }}">{{ $state($log->status)[0] }}</span></td>
                    <td data-l="Số bài">{{ $log->items_found ?? 'Không rõ' }}</td><td data-l="Lúc">{{ $log->started_at?->timezone('Asia/Ho_Chi_Minh')->format('H:i, d/m') ?? 'Chưa chạy' }}</td>
                    <td data-l="Lỗi" style="max-width:300px">@if($log->error_type)<span title="{{ $log->error_message }}">{{ \App\Admin\Words::feedError($log->error_type, $log->error_message) }}</span>@else Không @endif</td></tr>
            @endforeach</tbody>
        </table>
    </section>
    @endif
</x-admin-layout>
