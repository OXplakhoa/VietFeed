<x-admin-layout>
    <x-slot name="title">Tiến trình — Quản trị VietFeed</x-slot>
    @php $says = \App\Admin\Desk::streams(); $states = ['pending' => 'Đang chờ', 'ready' => 'Xong', 'failed' => 'Lỗi']; @endphp

    <header class="ad-head"><h1>Tiến trình</h1><p>Những việc trang tự làm phía sau</p></header>
    @if($unavailable)<p class="ad-alert" role="alert">Tạm thời không thể tải tình trạng xử lý.</p>@endif

    @foreach($overview['sections'] as $name => $section)
    <section class="mb-5" id="{{ $name }}">
        <h2>{{ $says[$name] }}</h2>
        <p class="ad-mut">{{ $section['lengths']['pending'] ? $section['lengths']['pending'].' việc đang làm' : 'Không có việc nào đang làm' }}, {{ $section['lengths']['dead_letters'] ? $section['lengths']['dead_letters'].' việc bị kẹt' : 'không có việc nào bị kẹt' }}.</p>
        @if($section['pending'])
        <details class="mb-3"><summary class="ad-txt">Xem các việc đang làm</summary>
            <ul class="ad-lines">@foreach($section['pending'] as $entry)@php [$id, $worker, $idle, $tries] = array_values($entry); @endphp<li>{{ $id }}<small>{{ $worker }}, chờ {{ number_format($idle / 1000, 1, ',', '.') }} giây, giao {{ $tries }} lần</small></li>@endforeach</ul>
        </details>
        @endif
        @if($section['dead'])
        <table class="ad-list">
            <thead><tr><th>Story</th><th>Việc</th><th>Đã thử</th><th><span class="visually-hidden">Hành động</span></th></tr></thead>
            <tbody>@foreach($section['dead'] as $entry)
                <tr><td class="ad-main-cell">@if($entry['story'] && Str::isUuid($entry['story']))<a href="{{ route('stories.show', $entry['story']) }}">{{ $entry['story_title'] }}</a>@else Không xác định @endif</td><td data-l="Việc" title="{{ $entry['type'] }}">{{ \App\Admin\Words::job($entry['type']) }}<small>Phiên bản {{ $entry['version'] }}{{ $entry['has_error'] ? ', có ghi lỗi' : '' }}</small></td><td data-l="Đã thử">{{ $entry['attempts'] ? $entry['attempts'].' lần' : 'Không rõ' }}</td>
                    <td class="ad-acts"><form method="POST" action="{{ route('admin.processing.retry') }}">@csrf<input type="hidden" name="section" value="{{ $name }}"><input type="hidden" name="id" value="{{ $entry['id'] }}"><button class="ad-btn">Thử lại</button></form></td></tr>
            @endforeach</tbody>
        </table>
        @endif
    </section>
    @endforeach

    <section class="mb-5" id="moderation-audit">
        <h2>{{ $says['moderation'] }}</h2>
        @if($moderation === null)
            <p role="alert">Tạm thời không thể tải tình trạng nhật ký kiểm duyệt.</p>
        @else
            @php $section = $moderation; @endphp
            <p class="ad-mut">{{ $section['lengths']['pending'] ? $section['lengths']['pending'].' việc đang làm' : 'Không có việc nào đang làm' }}, {{ $section['lengths']['dead_letters'] ? $section['lengths']['dead_letters'].' việc bị kẹt' : 'không có việc nào bị kẹt' }}. Các quyết định vẫn được giữ đủ dù nhật ký ghi chậm.</p>
            @if($section['pending'])
        <details class="mb-3"><summary class="ad-txt">Xem các việc đang làm</summary>
            <ul class="ad-lines">@foreach($section['pending'] as $entry)@php [$id, $worker, $idle, $tries] = array_values($entry); @endphp<li>{{ $id }}<small>{{ $worker }}, chờ {{ number_format($idle / 1000, 1, ',', '.') }} giây, giao {{ $tries }} lần</small></li>@endforeach</ul>
        </details>
        @endif
        @if($section['dead'])
        <table class="ad-list">
            <thead><tr><th>Vụ việc</th><th>Việc</th><th>Đã thử</th><th><span class="visually-hidden">Hành động</span></th></tr></thead>
            <tbody>@foreach($section['dead'] as $entry)
                <tr><td class="ad-main-cell">{{ $entry['case'] ?? 'Không xác định' }}</td><td data-l="Việc" title="{{ $entry['type'] }}">{{ \App\Admin\Words::job($entry['type']) }}<small>Phiên bản {{ $entry['version'] }}{{ $entry['has_error'] ? ', có ghi lỗi' : '' }}</small></td><td data-l="Đã thử">{{ $entry['attempts'] ? $entry['attempts'].' lần' : 'Không rõ' }}</td>
                    <td class="ad-acts"><form method="POST" action="{{ route('admin.processing.retry') }}">@csrf<input type="hidden" name="section" value="moderation"><input type="hidden" name="id" value="{{ $entry['id'] }}"><button class="ad-btn">Thử lại</button></form></td></tr>
            @endforeach</tbody>
        </table>
            @endif
        @endif
    </section>

    <section>
        <h2>{{ $overview['story_limit'] ?? 50 }} Story mới nhất</h2>
        <table class="ad-list">
            <thead><tr><th>Story</th><th>Dòng thời gian</th><th>Liên kết</th></tr></thead>
            <tbody>@forelse($overview['stories'] as $story)
                <tr><td class="ad-main-cell"><a href="{{ route('stories.show', $story['id']) }}">{{ $story['title'] }}</a><small>Phiên bản {{ $story['version'] }}</small></td>
                    @foreach(['timeline' => 'Dòng thời gian', 'graph' => 'Liên kết'] as $part => $label)<td data-l="{{ $label }}"><span class="ad-st is-{{ ['ready' => 'ok', 'failed' => 'bad'][$story[$part]] ?? 'off' }}">{{ $states[$story[$part]] ?? $story[$part] }}</span></td>@endforeach</tr>
            @empty<tr><td colspan="3" class="ad-none">Chưa có Story.</td></tr>@endforelse</tbody>
        </table>
    </section>
</x-admin-layout>
