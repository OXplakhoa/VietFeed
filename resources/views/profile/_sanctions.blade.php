@inject('moderationQueries', 'App\Moderation\ModerationQueries')
@php
    $sanctions = $moderationQueries->sanctionHistoryFor((string) $user->id);
    $activeSanction = $user->activeSanction();
@endphp

@if($activeSanction)
<section class="vf-p-banner" aria-label="Biện pháp xử lý đang áp dụng">
    <div class="vf-p-banner__icon" aria-hidden="true">
        <i class="bi bi-shield-exclamation"></i>
    </div>
    <div class="vf-p-banner__body">
        <h2 class="vf-p-banner__title">{{ $activeSanction->typeLabel() }}</h2>
        <p class="vf-p-banner__desc mb-2">{{ $activeSanction->reason }}</p>
        @if($activeSanction->expires_at)
            <div class="vf-p-item-meta">
                <i class="bi bi-clock me-1" aria-hidden="true"></i>
                Hết hạn: {{ $activeSanction->expires_at->format('d/m/Y H:i') }}
                ({{ $activeSanction->expires_at->diffForHumans() }})
            </div>
        @elseif($activeSanction->type === 'permanent_ban')
            <div class="vf-p-error">
                <i class="bi bi-infinity me-1" aria-hidden="true"></i>Vĩnh viễn
            </div>
        @endif
    </div>
</section>
@endif

@if($sanctions->isNotEmpty())
<section class="vf-p-panel" aria-labelledby="sanctions-history-heading">
    <div class="vf-p-panel__head">
        <div>
            <p class="vf-p-eyebrow">Điều hành cộng đồng</p>
            <h2 class="vf-p-heading" id="sanctions-history-heading">Lịch sử xử lý</h2>
        </div>
        <span class="vf-p-badge">{{ $sanctions->count() }} mục</span>
    </div>

    <div class="d-flex flex-column gap-3">
        @foreach($sanctions as $sanction)
        <article class="vf-p-sanction-item" style="border-left-color: {{ $sanction->typeColor() }}">
            <div class="vf-p-item-head">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="vf-p-badge" style="color: {{ $sanction->typeColor() }}; border-color: {{ $sanction->typeColor() }}40; background: {{ $sanction->typeColor() }}18">
                        {{ $sanction->typeLabel() }}
                    </span>
                    @if($sanction->isCurrentlyActive())
                        <span class="vf-p-badge vf-p-badge--ok">Đang hiệu lực</span>
                    @else
                        <span class="vf-p-badge">{{ $sanction->statusLabel() }}</span>
                    @endif
                </div>
                <span class="vf-p-item-meta">{{ $sanction->created_at->format('d/m/Y') }}</span>
            </div>

            <p class="vf-p-item-body mb-2">{{ $sanction->reason }}</p>

            @if($sanction->expires_at)
                <div class="vf-p-item-meta mb-1">
                    <i class="bi bi-clock me-1" aria-hidden="true"></i>Hết hạn: {{ $sanction->expires_at->format('d/m/Y H:i') }}
                </div>
            @endif

            @if($sanction->revoked_at)
                <div class="vf-p-item-meta mb-1">
                    <i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Đã thu hồi {{ $sanction->revoked_at->format('d/m/Y H:i') }}
                </div>
            @endif

            @if($sanction->isCurrentlyActive() || $sanction->appeal_status !== 'none')
                @if($sanction->appeal_status === 'none')
                    <div class="mt-3 pt-3" style="border-top: 1px solid var(--border)">
                        <button type="button"
                                class="vf-p-btn vf-p-btn--danger vf-p-btn--sm"
                                onclick="document.getElementById('appeal-form-{{ $sanction->id }}').classList.toggle('d-none')">
                            <i class="bi bi-file-earmark-text" aria-hidden="true"></i>Kháng cáo
                        </button>
                        <div id="appeal-form-{{ $sanction->id }}" class="d-none mt-3">
                            <form action="{{ route('sanctions.appeal', $sanction) }}" method="POST" class="vf-p-form-grid">
                                @csrf
                                <div class="vf-p-field">
                                    <label for="appeal-msg-{{ $sanction->id }}" class="vf-p-label">Lý do kháng cáo</label>
                                    <textarea id="appeal-msg-{{ $sanction->id }}"
                                              name="appeal_message"
                                              class="vf-p-textarea"
                                              rows="3"
                                              required
                                              minlength="10"
                                              maxlength="2000"
                                              placeholder="Giải thích lý do bạn cho rằng biện pháp xử lý này không phù hợp..."></textarea>
                                </div>
                                <div class="vf-p-actions">
                                    <button type="submit" class="vf-p-btn vf-p-btn--primary vf-p-btn--sm">Gửi kháng cáo</button>
                                    <button type="button"
                                            class="vf-p-btn vf-p-btn--ghost vf-p-btn--sm"
                                            onclick="document.getElementById('appeal-form-{{ $sanction->id }}').classList.add('d-none')">
                                        Hủy
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                @else
                    <div class="mt-3 pt-3" style="border-top: 1px solid var(--border)">
                        @php
                            $appealClass = match ($sanction->appeal_status) {
                                'pending' => 'vf-p-badge--warn',
                                'approved' => 'vf-p-badge--ok',
                                'denied' => 'vf-p-badge--danger',
                                default => '',
                            };
                        @endphp
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="vf-p-item-meta">Trạng thái kháng cáo:</span>
                            <span class="vf-p-badge {{ $appealClass }}">{{ $sanction->appealStatusLabel() }}</span>
                        </div>
                        @if($sanction->appeal_message)
                            <blockquote class="vf-p-quote">
                                <strong style="color: var(--text)">Nội dung kháng cáo:</strong><br>
                                {{ $sanction->appeal_message }}
                            </blockquote>
                        @endif
                    </div>
                @endif
            @endif
        </article>
        @endforeach
    </div>
</section>
@endif
