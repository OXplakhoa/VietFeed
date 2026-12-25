<x-admin-layout>
    <x-slot name="title">Hôm nay — Quản trị VietFeed</x-slot>
    @php
        $waiting = array_sum($counts);
        $weekday = ['Chủ nhật', 'Thứ hai', 'Thứ ba', 'Thứ tư', 'Thứ năm', 'Thứ sáu', 'Thứ bảy'][now('Asia/Ho_Chi_Minh')->dayOfWeek];
        $ago = fn ($at) => $at ? \Carbon\Carbon::parse($at)->locale('vi')->diffForHumans(['short' => false, 'parts' => 1]) : 'Chưa từng';
    @endphp

    <header class="ad-head">
        <h1>Hôm nay</h1>
        <p>{{ $weekday }}, {{ now('Asia/Ho_Chi_Minh')->format('d/m/Y') }}. @if($duty)<span data-waiting>{{ $waiting ? $waiting.' việc đang chờ.' : 'Không có việc nào chờ.' }}</span>@endif</p>
        <p class="ad-hint" @if(! $waiting) hidden @endif><kbd>J</kbd> <kbd>K</kbd> chuyển việc, <kbd>Z</kbd> hoàn tác</p>
    </header>

    <div class="ad-desk">
        <div class="ad-queue">
            @if($queue['reports']->isNotEmpty())
            <section data-group="reports">
                <h2>Bình luận bị báo cáo <span class="ad-n" data-count="reports">{{ $counts['reports'] }}</span></h2>
                <ul>
                @foreach($queue['reports'] as $case)
                    @php $report = $case->latest_report; $author = $case->author?->name ?? 'Người dùng đã xóa'; @endphp
                    <li><details name="task">
                        <summary class="ad-item {{ $case->pending_count > 1 ? 'is-hot' : '' }}">
                            <x-admin-icon name="reports" /><b>{{ $case->body ?? 'Bình luận không còn nội dung' }}</b><time>{{ $ago($case->latest_at) }}</time>
                            <small>{{ $author }}, {{ $case->pending_count }} người báo cáo, {{ Str::lcfirst($report->reasonLabel()) }}</small>
                        </summary>
                        <div class="ad-detail">
                            <p class="ad-ctx">Trong bài @if($case->article)<a href="{{ route('articles.show', $case->article->slug) }}" target="_blank">{{ $case->article->title }}</a>@else đã bị xóa @endif
                                @if($case->comment_state !== 'visible')<br>{{ $case->comment_state === 'hidden' ? 'Bình luận này đang bị ẩn.' : 'Bình luận này đã bị xóa.' }}@endif</p>
                            <div class="ad-cols">
                                <div><h3>Ai báo cáo</h3><ul>@foreach($case->pending as $who)<li>{{ $who->name }} <span class="ad-mut">{{ Str::lcfirst($who->why) }}@if($who->said)<br>“{{ $who->said }}”@endif</span></li>@endforeach</ul></div>
                                <div><h3>Người viết</h3><ul>
                                    <li>{{ $author }}@if($case->author), tham gia {{ $case->author->created_at?->format('m/Y') }}@endif</li>
                                    @forelse($case->past->take(3) as $past)<li>{{ $past->typeLabel() }}, {{ $past->created_at->format('d/m/Y') }}: {{ $past->reason }}</li>@empty<li class="ad-mut">Chưa từng bị phạt</li>@endforelse
                                </ul></div>
                            </div>
                            @include('admin.partials.decide', ['report' => $report, 'gone' => $case->comment_state === 'deleted', 'article' => $case->article])
                            <a class="ad-more" href="{{ route('admin.reports.show', $report) }}">Xem cả lịch sử của vụ này</a>
                        </div>
                    </details></li>
                @endforeach
                </ul>
                @if($counts['reports'] > $queue['reports']->count())<a class="ad-more" href="{{ route('admin.reports.index', ['view' => 'queue']) }}">Xem tất cả <span data-count="reports">{{ $counts['reports'] }}</span> báo cáo</a>@endif
            </section>
            @endif

            @if($queue['sanctions']->isNotEmpty())
            <section data-group="sanctions">
                <h2>Kháng cáo <span class="ad-n" data-count="sanctions">{{ $counts['sanctions'] }}</span></h2>
                <ul>
                @foreach($queue['sanctions'] as $sanction)
                    <li><details name="task">
                        <summary class="ad-item"><x-admin-icon name="sanctions" /><b>{{ $sanction->appeal_message }}</b><time>{{ $ago($sanction->appealed_at) }}</time>
                            <small>{{ $sanction->user?->name ?? 'Người dùng đã xóa' }}, {{ Str::lcfirst($sanction->typeLabel()) }}</small></summary>
                        <div class="ad-detail">
                            <p class="ad-ctx">Mức phạt: {{ Str::lcfirst($sanction->typeLabel()) }}, từ {{ $sanction->created_at->format('d/m/Y') }}@if($sanction->expires_at) đến {{ $sanction->expires_at->format('d/m/Y') }}@endif. Lý do: {{ $sanction->reason }}</p>
                            @if($sanction->report?->comment_body)<div><h3>Bình luận bị phạt</h3><p>{{ $sanction->report->comment_body }}</p></div>@endif
                            <form class="ad-form" method="POST" action="{{ route('admin.sanctions.update', $sanction) }}" data-decide>
                                @csrf @method('PUT')
                                <fieldset class="ad-opts"><legend>Quyết định</legend>
                                    <label><input type="radio" name="appeal_status" value="approved" data-press="Gỡ mức phạt" data-sure="Bấm lần nữa để gỡ mức phạt" required><span>Gỡ mức phạt</span><kbd>1</kbd></label>
                                    <label><input type="radio" name="appeal_status" value="denied" data-press="Giữ mức phạt" data-sure="Bấm lần nữa để giữ mức phạt"><span>Giữ mức phạt</span><kbd>2</kbd></label>
                                </fieldset>
                                <label class="ad-field">Lời nhắn (không bắt buộc)<textarea class="ad-input" name="note" rows="2" maxlength="2000" placeholder="Giải thích ngắn cho người kháng cáo"></textarea></label>
                                <p class="ad-mut">Người dùng nhận kết quả ngay, nên quyết định này không hoàn tác được.</p>
                                <div class="ad-row"><button class="ad-btn ad-go" data-main>Xác nhận</button><kbd>Ctrl Enter</kbd></div>
                            </form>
                        </div>
                    </details></li>
                @endforeach
                </ul>
                @if($counts['sanctions'] > $queue['sanctions']->count())<a class="ad-more" href="{{ route('admin.sanctions.index', ['status' => 'pending_appeal']) }}">Xem tất cả <span data-count="sanctions">{{ $counts['sanctions'] }}</span> kháng cáo</a>@endif
            </section>
            @endif

            @if($queue['stories']->isNotEmpty())
            <section data-group="stories">
                <h2>Tóm tắt chờ duyệt <span class="ad-n" data-count="stories">{{ $counts['stories'] }}</span></h2>
                <ul>
                @foreach($queue['stories'] as $draft)
                    <li><details name="task">
                        <summary class="ad-item"><x-admin-icon name="stories" /><b>{{ $draft->story->title }}</b><time>{{ $ago($draft->candidate['created_at']?->toDateTimeImmutable()) }}</time>
                            <small>Từ {{ count($draft->story->article_ids ?? []) }} bài báo, đọc lại rồi đăng</small></summary>
                        <div class="ad-detail">
                            <ol class="ad-points">@foreach($draft->points as $point)<li>{{ $point['text'] }}<small>{{ collect($point['evidence'])->pluck('title')->join('; ') }}</small></li>@endforeach</ol>
                            <form class="ad-row" method="POST" action="{{ route('admin.stories.accept', $draft->story->id) }}" data-decide>
                                @csrf
                                <input type="hidden" name="candidate_id" value="{{ $draft->candidate['_id'] }}"><input type="hidden" name="story_version" value="{{ $draft->candidate['story_version'] }}">
                                <button class="ad-btn ad-go" data-main>Đăng tóm tắt</button>
                                <button class="ad-btn" formaction="{{ route('admin.stories.retry', $draft->story->id) }}">Viết lại</button>
                                <button class="ad-txt ad-bad" formaction="{{ route('admin.stories.reject', $draft->story->id) }}" data-sure="Bấm lần nữa để từ chối">Từ chối</button>
                            </form>
                        </div>
                    </details></li>
                @endforeach
                </ul>
                @if($counts['stories'] > $queue['stories']->count())<a class="ad-more" href="{{ route('admin.stories.index') }}">Xem tất cả <span data-count="stories">{{ $counts['stories'] }}</span> tóm tắt</a>@endif
            </section>
            @endif

            @if($queue['sources']->isNotEmpty())
            <section data-group="sources">
                <h2>Nguồn tin gặp lỗi <span class="ad-n" data-count="sources">{{ $counts['sources'] }}</span></h2>
                <ul>
                @foreach($queue['sources'] as $source)
                    <li><details name="task">
                        <summary class="ad-item {{ $source->health_status === 'critical' ? 'is-hot' : '' }}"><x-admin-icon name="sources" />
                            <b>{{ $source->name }} {{ $source->health_status === 'stale' ? 'lâu rồi không có tin mới' : 'không lấy được tin' }}</b><time>{{ $ago($source->last_failed_fetch_at ?? $source->last_successful_fetch_at) }}</time>
                            <small>Lần cuối lấy được tin: {{ Str::lcfirst($ago($source->last_successful_fetch_at)) }}</small></summary>
                        <div class="ad-detail">
                            <p class="ad-ctx">@if($source->consecutive_failures) Đã lỗi {{ $source->consecutive_failures }} lần liên tiếp. @endif Người đọc vẫn thấy các bài đã có.</p>
                            <form class="ad-row" method="POST" action="{{ route('admin.sources.retry', $source) }}" data-decide>
                                @csrf <input type="hidden" name="active" value="0">
                                <button class="ad-btn ad-go" data-main>Lấy tin ngay</button>
                                @can(\App\Authorization\Permissions::CONTENT)<button class="ad-btn" formaction="{{ route('admin.sources.toggle-active', $source) }}" name="_method" value="PATCH">Tạm tắt nguồn này</button>@endcan
                                <a class="ad-more" href="{{ route('admin.sources.health', ['q' => $source->name]) }}">Xem các lần lấy tin</a>
                            </form>
                        </div>
                    </details></li>
                @endforeach
                </ul>
                @if($counts['sources'] > $queue['sources']->count())<a class="ad-more" href="{{ route('admin.sources.health') }}">Xem tất cả <span data-count="sources">{{ $counts['sources'] }}</span> nguồn tin lỗi</a>@endif
            </section>
            @endif

            @if($queue['processing'])
            <section data-group="processing">
                <h2>Tiến trình gặp lỗi <span class="ad-n" data-count="processing">{{ $counts['processing'] }}</span></h2>
                <ul>
                @foreach($queue['processing'] as $stream => $stuck)
                    <li><a class="ad-item" href="{{ route('admin.processing.index') }}"><x-admin-icon name="processing" /><b>{{ \App\Admin\Desk::streams()[$stream] }}</b><span></span><small>{{ $stuck }} việc đã thử nhiều lần mà chưa xong</small></a></li>
                @endforeach
                </ul>
            </section>
            @endif

            @if($duty)<div class="ad-none" data-empty @if($waiting) hidden @endif><b>Xong hết việc rồi</b>Khi có {{ collect($duty)->join(', ', ' hoặc ') }}, việc sẽ hiện ở đây.</div>
            @elseif($askWhom === null)<div class="ad-none"><b>Phần của bạn không có việc chờ duyệt</b>Mở các trang bạn phụ trách ở menu.</div>
            @else<div class="ad-none"><b>Bạn chưa được giao phần nào</b>Nhờ {{ $askWhom->join(', ', ' hoặc ') ?: 'quản trị viên toàn quyền' }} giao việc cho bạn ở trang Tài khoản.</div>@endif
        </div>

        <aside class="ad-side" aria-label="Số liệu hôm nay">
            <section>
                <h2>So với cùng giờ hôm qua</h2>
                <dl class="ad-facts">
                    @foreach($facts as $fact)
                        @php $gap = $fact['before'] === null ? null : $fact['now'] - $fact['before']; @endphp
                        <div><dt>{{ $fact['label'] }}</dt><dd>{{ number_format($fact['now'], 0, ',', '.') }}</dd><small>{{ $gap === null ? '' : ($gap > 0 ? '+'.$gap : $gap) }}</small></div>
                    @endforeach
                </dl>
            </section>
            <section>
                <h2>Bài mới trong 14 ngày</h2>
                @php $top = max(1, $articlesPerDay->max()); @endphp
                <div class="ad-bars" role="img" aria-label="Bài mới mỗi ngày trong 14 ngày, hôm nay {{ $articlesPerDay->last() }} bài">
                    @foreach($articlesPerDay as $day => $n)<i style="height:{{ max(1, round($n / $top * 100)) }}%" title="{{ \Carbon\Carbon::parse($day)->format('d/m') }}: {{ $n }} bài"></i>@endforeach
                </div>
                <p class="ad-axis"><span>{{ \Carbon\Carbon::parse($articlesPerDay->keys()->first())->format('d/m') }}</span><span>Hôm nay: {{ $articlesPerDay->last() }}</span></p>
            </section>
            @if($sources !== null)
            <section>
                <h2>{{ $sources->count() }} nguồn tin</h2>
                @php
                    $tone = fn ($source) => match ($source->health_status) { 'critical', 'failed' => 'bad', 'stale', 'warning' => 'slow', 'disabled', 'never_fetched' => 'off', default => 'ok' };
                    $tones = $sources->countBy($tone); $say = ['ok' => 'ổn định', 'bad' => 'lỗi', 'slow' => 'cần để ý', 'off' => 'đang tắt'];
                    $open = \App\Authorization\AdminRoutes::allows('admin.sources.health');
                @endphp
                <div class="ad-cells">
                    @foreach($sources as $source)
                        @if($open)<a href="{{ route('admin.sources.health', ['q' => $source->name]) }}" class="is-{{ $tone($source) }}" title="{{ $source->name }}: {{ $say[$tone($source)] }}"><span class="visually-hidden">{{ $source->name }}: {{ $say[$tone($source)] }}</span></a>
                        @else<span class="is-{{ $tone($source) }}" title="{{ $source->name }}: {{ $say[$tone($source)] }}"></span>@endif
                    @endforeach
                </div>
                <p class="ad-key">@foreach($say as $key => $word)@if($tones->get($key))<span class="is-{{ $key }}">{{ $tones[$key] }} {{ $word }}</span>@endif @endforeach</p>
            </section>
            @endif
        </aside>
    </div>
</x-admin-layout>
