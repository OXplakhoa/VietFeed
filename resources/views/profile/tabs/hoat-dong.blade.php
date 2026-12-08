{{-- Tab: Hoạt động --}}

{{-- Sanctions & Appeals --}}
@include('profile._sanctions')

@if(!empty($yearInReview))
<section class="vf-p-panel" aria-labelledby="activity-year-review-heading">
    <div class="vf-p-panel__head">
        <div>
            <p class="vf-p-eyebrow">Nhìn lại một năm đọc báo</p>
            <h2 class="vf-p-heading" id="activity-year-review-heading">Năm {{ $yearInReview['year'] }} của bạn</h2>
            @if(!empty($yearInReview['busiest_month']))
                <p class="vf-p-lead">Tháng {{ $yearInReview['busiest_month'] }} là tháng bạn đọc nhiều nhất.</p>
            @endif
        </div>
    </div>

    <div class="vf-p-metrics vf-p-metrics--two">
        <div class="vf-p-metric">
            <span class="vf-p-metric__val">{{ number_format($yearInReview['total_reads']) }}</span>
            <span class="vf-p-metric__label">Bài đã đọc</span>
        </div>
        <div class="vf-p-metric">
            <span class="vf-p-metric__val">{{ number_format($yearInReview['distinct_days']) }}</span>
            <span class="vf-p-metric__label">Ngày đọc báo</span>
        </div>
    </div>

    @if(!empty($yearInReview['top_categories']) || !empty($yearInReview['top_publishers']))
        <div class="vf-p-yir-grid">
            @if(!empty($yearInReview['top_categories']))
                @php
                    $topCats = collect($yearInReview['top_categories'])->take(3);
                    $maxCatCount = max(1, (int) $topCats->max('count'));
                @endphp
                <div class="vf-p-yir-col">
                    <h3 class="vf-p-subheading">Chuyên mục đọc nhiều</h3>
                    <div class="vf-p-cats-taste">
                        @foreach($topCats as $cat)
                            @php
                                $catPct = $cat['pct'] ?? (int) round(((int) $cat['count'] / $maxCatCount) * 100);
                            @endphp
                            <div>
                                <div class="vf-p-taste-row__head">
                                    @if(!empty($cat['slug']))
                                        <a href="{{ route('categories.show', $cat['slug']) }}" class="vf-p-taste-row__name">{{ $cat['name'] }}</a>
                                    @else
                                        <span class="vf-p-taste-row__name">{{ $cat['name'] }}</span>
                                    @endif
                                    <span class="vf-p-taste-row__count">{{ number_format($cat['count']) }} bài</span>
                                </div>
                                <div class="vf-p-taste-bar" aria-hidden="true">
                                    <div class="vf-p-taste-bar__fill" style="width: {{ max(12, min(100, (int) $catPct)) }}%"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if(!empty($yearInReview['top_publishers']))
                @php
                    $topPubs = collect($yearInReview['top_publishers'])->take(3);
                    $maxPubCount = max(1, (int) $topPubs->max('count'));
                @endphp
                <div class="vf-p-yir-col">
                    <h3 class="vf-p-subheading">Tờ báo đọc nhiều</h3>
                    <div class="vf-p-cats-taste">
                        @foreach($topPubs as $pub)
                            @php
                                $pubPct = $pub['pct'] ?? (int) round(((int) $pub['count'] / $maxPubCount) * 100);
                            @endphp
                            <div>
                                <div class="vf-p-taste-row__head">
                                    <span class="vf-p-taste-row__name">{{ $pub['name'] }}</span>
                                    <span class="vf-p-taste-row__count">{{ number_format($pub['count']) }} bài</span>
                                </div>
                                <div class="vf-p-taste-bar" aria-hidden="true">
                                    <div class="vf-p-taste-bar__fill" style="width: {{ max(12, min(100, (int) $pubPct)) }}%"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    @endif
</section>
@endif

{{-- Comments --}}
<section class="vf-p-panel" aria-labelledby="activity-comments-heading">
    <div class="vf-p-panel__head">
        <div>
            <p class="vf-p-eyebrow">Thảo luận</p>
            <h2 class="vf-p-heading" id="activity-comments-heading">Bình luận của bạn</h2>
            <p class="vf-p-lead">20 bình luận gần nhất bạn đã gửi dưới các bài viết trên VietFeed.</p>
        </div>
        <span class="vf-p-badge">{{ $comments->count() }} bình luận</span>
    </div>

    @if($comments->isEmpty())
        <div class="vf-p-empty">
            <p class="mb-2">Bạn chưa gửi bình luận nào.</p>
            <a href="{{ route('home') }}" class="vf-p-link">Đọc báo và tham gia thảo luận <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
        </div>
    @else
        <div class="vf-p-list">
            @foreach($comments as $comment)
                @php
                    $article = $commentArticles->get((string) $comment->article_id);
                    $editId = 'comment-edit-' . $comment->getKey();
                    $canManageComment = $user->hasVerifiedEmail();
                    $canEditComment = $canManageComment && !$comment->is_hidden && $user->canComment();
                @endphp
                <article class="vf-p-list-item">
                    <div class="vf-p-item-head">
                        <div>
                            @if($article && $article->slug)
                                <a href="{{ route('articles.show', $article->slug) }}" class="vf-p-item-title">
                                    {{ $article->title }}
                                </a>
                            @else
                                <span class="vf-p-item-title">Bài viết không còn khả dụng</span>
                            @endif
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            @if($comment->is_hidden)
                                <span class="vf-p-badge vf-p-badge--warn">Đã ẩn</span>
                            @endif
                            <span class="vf-p-item-meta">
                                {{ $comment->created_at?->locale('vi')->diffForHumans() }}
                            </span>
                        </div>
                    </div>

                    <p class="vf-p-item-body">{{ $comment->body }}</p>

                    @if($canManageComment)
                        <div class="vf-p-actions mt-2">
                            @if($canEditComment)
                                <button type="button"
                                        class="vf-p-btn vf-p-btn--outline vf-p-btn--sm"
                                        onclick="const f = document.getElementById('{{ $editId }}'); f.hidden = !f.hidden;">
                                    <i class="bi bi-pencil" aria-hidden="true"></i>Sửa
                                </button>
                            @endif

                            <form method="POST"
                                  action="{{ route('comments.destroy', $comment) }}"
                                  class="m-0"
                                  onsubmit="return confirm('Bạn có chắc muốn xóa bình luận này?')">
                                @csrf @method('DELETE')
                                <button type="submit" class="vf-p-btn vf-p-btn--ghost vf-p-btn--sm">
                                    <i class="bi bi-trash" aria-hidden="true"></i>Xóa
                                </button>
                            </form>
                        </div>

                        @if($canEditComment)
                            <form id="{{ $editId }}"
                                  method="POST"
                                  action="{{ route('comments.update', $comment) }}"
                                  class="vf-p-form-grid mt-3"
                                  hidden>
                                @csrf @method('PUT')
                                <div class="vf-p-field">
                                    <label for="body-{{ $comment->getKey() }}" class="vf-p-label">Chỉnh sửa bình luận</label>
                                    <textarea id="body-{{ $comment->getKey() }}"
                                              name="body"
                                              class="vf-p-textarea"
                                              rows="3"
                                              required>{{ $comment->body }}</textarea>
                                </div>
                                <div class="vf-p-actions">
                                    <button type="submit" class="vf-p-btn vf-p-btn--primary vf-p-btn--sm">Lưu bình luận</button>
                                    <button type="button"
                                            class="vf-p-btn vf-p-btn--ghost vf-p-btn--sm"
                                            onclick="document.getElementById('{{ $editId }}').hidden = true;">
                                        Hủy
                                    </button>
                                </div>
                            </form>
                        @endif
                    @endif
                </article>
            @endforeach
        </div>
    @endif
</section>

{{-- Reports --}}
<section class="vf-p-panel" aria-labelledby="activity-reports-heading">
    <div class="vf-p-panel__head">
        <div>
            <p class="vf-p-eyebrow">Góp ý cộng đồng</p>
            <h2 class="vf-p-heading" id="activity-reports-heading">Báo cáo bạn đã gửi</h2>
            <p class="vf-p-lead">Theo dõi trạng thái xử lý các bình luận bạn đã báo cáo vi phạm.</p>
        </div>
        <span class="vf-p-badge">{{ $reports->count() }} báo cáo</span>
    </div>

    @if($reports->isEmpty())
        <div class="vf-p-empty">
            Bạn chưa gửi báo cáo bình luận nào.
        </div>
    @else
        <div class="vf-p-list">
            @foreach($reports as $report)
                @php
                    $rArticle = $reportArticles->get((string) ($report->comment_article_id ?? ''));
                    $statusBadgeClass = match ($report->status) {
                        'actioned' => 'vf-p-badge--ok',
                        'pending' => 'vf-p-badge--warn',
                        'false_report' => 'vf-p-badge--danger',
                        default => '',
                    };
                @endphp
                <article class="vf-p-list-item">
                    <div class="vf-p-item-head">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="vf-p-badge">{{ $report->reasonLabel() }}</span>
                            <span class="vf-p-badge {{ $statusBadgeClass }}">{{ $report->statusLabel() }}</span>
                        </div>
                        <span class="vf-p-item-meta">{{ $report->created_at?->format('d/m/Y H:i') }}</span>
                    </div>

                    @if($rArticle && $rArticle->slug)
                        <div class="mb-1">
                            <a href="{{ route('articles.show', $rArticle->slug) }}" class="vf-p-item-title">
                                {{ $rArticle->title }}
                            </a>
                        </div>
                    @endif

                    @if($report->comment_body)
                        <blockquote class="vf-p-quote">
                            {{ \Illuminate\Support\Str::limit($report->comment_body, 180) }}
                        </blockquote>
                    @endif
                </article>
            @endforeach
        </div>
    @endif
</section>
