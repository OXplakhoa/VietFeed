{{-- The two views of the feeds; each needs its own permission. --}}
@if(\App\Authorization\AdminRoutes::allows('admin.sources.index') && \App\Authorization\AdminRoutes::allows('admin.sources.health'))
<nav class="ad-tabs mb-3" aria-label="Nguồn tin">
    <a href="{{ route('admin.sources.index') }}" @if(request()->routeIs('admin.sources.index')) aria-current="page" @endif>Danh sách</a>
    <a href="{{ route('admin.sources.health') }}" @if(request()->routeIs('admin.sources.health')) aria-current="page" @endif>Tình trạng lấy tin</a>
</nav>
@endif
