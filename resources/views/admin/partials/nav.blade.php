<div class="mb-4 p-2" style="background:var(--surface);border:1px solid var(--border);border-radius:12px">
    <div class="d-flex flex-wrap gap-1">
        @php
        $navItems = [
            ['route' => 'admin.dashboard',       'pattern' => 'admin.dashboard',      'icon' => 'bi-speedometer2', 'label' => 'Dashboard'],
            ['route' => 'admin.reports.index',   'pattern' => 'admin.reports.*',      'icon' => 'bi-flag',         'label' => 'Báo cáo'],
            ['route' => 'admin.sanctions.index', 'pattern' => 'admin.sanctions.*',    'icon' => 'bi-shield-exclamation', 'label' => 'Xử lý'],
            ['route' => 'admin.sources.index',   'pattern' => 'admin.sources.index',  'icon' => 'bi-rss',          'label' => 'Nguồn tin'],
            ['route' => 'admin.sources.health',  'pattern' => 'admin.sources.health', 'icon' => 'bi-heart-pulse',  'label' => 'Health'],
            ['route' => 'admin.processing.index', 'pattern' => 'admin.processing.*', 'icon' => 'bi-hourglass-split', 'label' => 'Xử lý Story'],
            ['route' => 'admin.stories.index',    'pattern' => 'admin.stories.*',     'icon' => 'bi-card-text', 'label' => 'Duyệt tóm tắt Story'],
            ['route' => 'admin.categories.index','pattern' => 'admin.categories.*',    'icon' => 'bi-tag',          'label' => 'Chủ đề'],
            ['route' => 'admin.articles.index',  'pattern' => 'admin.articles.*',      'icon' => 'bi-newspaper',    'label' => 'Bài viết'],
            ['route' => 'admin.comments.index',  'pattern' => 'admin.comments.*',      'icon' => 'bi-chat-dots',    'label' => 'Bình luận'],
            ['route' => 'admin.authorization.audit', 'pattern' => 'admin.authorization.audit', 'icon' => 'bi-shield-lock', 'label' => 'Nhật ký phân quyền'],
            ['route' => 'admin.users.index',     'pattern' => 'admin.users.*',         'icon' => 'bi-people',       'label' => 'Người dùng'],
        ];
        if (\App\Authorization\AdminRoutes::allows('admin.data.index')) {
            $navItems[] = ['route' => 'admin.data.index', 'pattern' => 'admin.data.*', 'icon' => 'bi-database-down', 'label' => 'Dữ liệu'];
        } elseif (\App\Authorization\AdminRoutes::allows('admin.data.backups.index')) {
            $navItems[] = ['route' => 'admin.data.backups.index', 'pattern' => 'admin.data.*', 'icon' => 'bi-database-down', 'label' => 'Dữ liệu'];
        }
        @endphp
        @foreach($navItems as $item)
            @continue(! \App\Authorization\AdminRoutes::allows($item['route']))
            @php $active = request()->routeIs($item['pattern']); @endphp
            <a href="{{ route($item['route']) }}"
               class="btn btn-sm {{ $active ? '' : '' }}"
               style="{{ $active
                   ? 'background:var(--accent);color:#fff;border:1px solid var(--accent)'
                   : 'background:var(--surface-alt);color:var(--text-muted);border:1px solid var(--border)' }};border-radius:8px;text-decoration:none;padding:.35rem .75rem;font-size:.82rem;font-weight:500;transition:all .2s">
                <i class="bi {{ $item['icon'] }} me-1"></i>{{ $item['label'] }}
            </a>
        @endforeach
    </div>
</div>
