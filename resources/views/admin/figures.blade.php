<x-admin-layout>
    <x-slot name="title">Số liệu — Quản trị VietFeed</x-slot>
    @php
        $n = fn ($value) => number_format($value, 0, ',', '.');
        $rows = [
            ['Bài viết', $stats['articles'], 'admin.articles.index', []], ['Tài khoản', $stats['users'], 'admin.users.index', []],
            ['Đang dùng Pro', $stats['pro_users'], 'admin.users.index', ['plan' => 'pro']], ['Bình luận', $stats['comments'], 'admin.comments.index', []],
            ['Nguồn tin đang bật', $stats['sources'], 'admin.sources.index', []], ['Bài được lưu', $stats['bookmarks'], 'admin.articles.index', ['sort' => 'bookmarks']],
            ['Lượt Boost', $stats['boosts'], 'admin.articles.index', ['sort' => 'boosts']], ['Lượt mở bài hôm nay', $stats['unlocks_today'], null, []], ['Lượt mở bài trong 5 giờ', $stats['unlocks_5h'], null, []],
        ];
    @endphp

    <header class="ad-head"><h1>Số liệu</h1><p>Tính tới {{ now('Asia/Ho_Chi_Minh')->format('H:i, d/m/Y') }}</p></header>

    <div class="ad-figures">
        <section>
            <h2>Toàn trang</h2>
            <dl class="ad-facts">
                @foreach($rows as [$label, $value, $route, $parameters])
                    @continue($value === null)
                    <div><dt>@if($route && \App\Authorization\AdminRoutes::allows($route))<a href="{{ route($route, $parameters) }}">{{ $label }}</a>@else{{ $label }}@endif</dt><dd>{{ $n($value) }}</dd></div>
                @endforeach
            </dl>
        </section>
        <section><h2>Bài mới trong 30 ngày</h2><div class="ad-chart"><canvas id="chartArticles" role="img" aria-label="Bài mới mỗi ngày trong 30 ngày"></canvas></div></section>
        @if($chartUsers !== null)<section><h2>Tài khoản mới trong 30 ngày</h2><div class="ad-chart"><canvas id="chartUsers" role="img" aria-label="Tài khoản mới mỗi ngày trong 30 ngày"></canvas></div></section>@endif
        @foreach(array_filter(['Bài viết theo chủ đề' => $perCategory->sortByDesc('articles_count'), 'Mười nguồn tin nhiều bài nhất' => $perSource], fn ($list) => $list !== null) as $title => $list)
        <section>
            <h2>{{ $title }}</h2>
            @php $top = max(1, $list->max('articles_count')); @endphp
            <ul class="ad-rank">@foreach($list as $row)<li><span>{{ $row->name }}</span><b>{{ $n($row->articles_count) }}</b><i style="width:{{ round($row->articles_count / $top * 100, 1) }}%"></i></li>@endforeach</ul>
        </section>
        @endforeach
        @foreach(['Được lưu nhiều nhất' => [$mostBookmarked, 'bookmarks_count', 'lượt lưu'], 'Được Boost nhiều nhất trong 72 giờ' => [$mostBoosted, 'boosts_count', 'Boost']] as $title => [$list, $field, $unit])
        <section>
            <h2>{{ $title }}</h2>
            <ol class="ad-top">@forelse($list as $a)<li><a href="{{ route('articles.show', $a->slug) }}" target="_blank">{{ $a->title }}</a><small>{{ $n($a->$field) }} {{ $unit }}</small></li>@empty<li class="ad-mut">Chưa có bài nào.</li>@endforelse</ol>
        </section>
        @endforeach
    </div>

    @push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
    <script>
    (() => {
        const days = @json($chartDates);
        const drawn = [];
        const draw = () => {
            const css = getComputedStyle(document.body), at = (name) => css.getPropertyValue(name).trim();
            Object.assign(Chart.defaults, { color: at('--mut'), borderColor: at('--line'), animation: false });
            Chart.defaults.font.family = "'Be Vietnam Pro', sans-serif";
            drawn.splice(0).forEach((chart) => chart.destroy());
            for (const [id, label, data] of [['chartArticles', 'bài', @json($chartArticles)], ['chartUsers', 'tài khoản', @json($chartUsers)]]) {
                if (!data) continue;
                drawn.push(new Chart(document.getElementById(id), {
                    type: 'bar',
                    data: { labels: days, datasets: [{ label, data, backgroundColor: data.map((_, i) => at(i === data.length - 1 ? '--red' : '--mut') + (i === data.length - 1 ? '' : '80')), borderRadius: 2 }] },
                    options: { maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { x: { grid: { display: false }, ticks: { maxTicksLimit: 6, maxRotation: 0 } }, y: { beginAtZero: true, border: { display: false }, ticks: { precision: 0, maxTicksLimit: 5 } } } },
                }));
            }
        };
        draw();
        new MutationObserver(draw).observe(document.documentElement, { attributeFilter: ['data-theme'] });
    })();
    </script>
    @endpush
</x-admin-layout>
