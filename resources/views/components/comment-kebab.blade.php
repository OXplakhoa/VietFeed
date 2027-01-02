@props(['comment', 'article', 'viewerCanReport' => false])
@php
    $isOwn = $comment->user_id !== null && auth()->id() === $comment->user_id;
    $canReport = ! $isOwn && ! $comment->is_hidden && ! $comment->account_deleted && $viewerCanReport;
@endphp

@if($isOwn || $canReport)
<div class="dropdown">
    <button class="btn btn-sm dropdown-toggle"
            type="button"
            data-bs-toggle="dropdown" aria-expanded="false" aria-label="{{ __('Tùy chọn bình luận') }}"
            style="background:none;border:none;color:var(--text-muted);font-size:.8rem;padding:0"
            onmouseover="this.style.color='var(--text)'"
            onmouseout="this.style.color='var(--text-muted)'">
        <i class="bi bi-three-dots-vertical" aria-hidden="true"></i>
    </button>
    <ul class="dropdown-menu dropdown-menu-end" style="background:var(--surface);border:1px solid var(--border);border-radius:10px;min-width:160px">
        @if($isOwn)
            <li>
                <button type="button"
                        class="dropdown-item"
                        style="font-size:.82rem;color:var(--text);background:none"
                        data-toggle-form="edit-comment-{{ $comment->id }}">
                    <i class="bi bi-pencil me-2" style="color:var(--text-muted)"></i>{{ __('Sửa') }}
                </button>
            </li>
            <li>
                <form action="{{ route('comments.destroy', $comment) }}" method="POST" class="m-0"
                      data-confirm="{{ __('Xóa bình luận này?') }}"
                      onsubmit="return confirm(this.dataset.confirm)">
                    @csrf @method('DELETE')
                    <button type="submit" class="dropdown-item" style="font-size:.82rem;color:#ef4444;background:none">
                        <i class="bi bi-trash me-2"></i>{{ __('Xóa') }}
                    </button>
                </form>
            </li>
        @elseif($canReport)
            <li>
                <button type="button"
                        class="dropdown-item"
                        style="font-size:.82rem;color:var(--text);background:none"
                        data-bs-toggle="modal"
                        data-bs-target="#report-modal-{{ $comment->id }}">
                    <i class="bi bi-flag me-2" style="color:var(--accent)"></i>{{ __('Báo cáo') }}
                </button>
            </li>
        @endif
    </ul>
</div>

@endif

{{-- Report Modal --}}
@if($canReport)
<div class="modal fade" id="report-modal-{{ $comment->id }}" tabindex="-1" aria-labelledby="report-title-{{ $comment->id }}">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="background:var(--surface);border:1px solid var(--border);border-radius:14px">
            <div class="modal-header" style="border-bottom:1px solid var(--border)">
                <h5 class="modal-title serif" id="report-title-{{ $comment->id }}" style="color:var(--text)">{{ __('Báo cáo bình luận') }}</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="{{ __('Đóng') }}"></button>
            </div>
            <form action="{{ route('reports.store', $comment) }}" method="POST">
                @csrf
                <div class="modal-body">
                    <p style="font-size:.85rem;color:var(--text-muted);margin-bottom:1rem">
                        {{ __('Báo cáo của bạn sẽ được gửi đến đội ngũ kiểm duyệt. Danh tính của bạn được giữ bí mật.') }}
                    </p>

                    <div class="mb-3">
                        <label class="vf-label">{{ __('Lý do báo cáo') }}</label>
                        <div class="d-flex flex-column gap-2">
                            @foreach([
                                'hate_speech' => __('Phát ngôn thù địch, phân biệt chủng tộc'),
                                'harassment' => __('Quấy rối, bắt nạt, đe dọa'),
                                'spam' => __('Spam, quảng cáo, nội dung không liên quan'),
                                'misinformation' => __('Thông tin sai lệch, giả mạo'),
                                'sexual_content' => __('Nội dung tình dục, không phù hợp'),
                                'other' => __('Khác'),
                            ] as $value => $label)
                            <div class="form-check">
                                <input class="form-check-input" type="radio"
                                       name="reason" id="reason-{{ $comment->id }}-{{ $value }}"
                                       value="{{ $value }}"
                                       {{ $loop->first ? 'required' : '' }}>
                                <label class="form-check-label" for="reason-{{ $comment->id }}-{{ $value }}"
                                       style="font-size:.85rem;color:var(--text)">
                                    {{ $label }}
                                </label>
                            </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="mb-1">
                        <label for="report-desc-{{ $comment->id }}" class="vf-label">{{ __('Mô tả thêm (không bắt buộc)') }}</label>
                        <textarea id="report-desc-{{ $comment->id }}" name="description"
                                  class="vf-textarea" rows="3" maxlength="2000"
                                  placeholder="{{ __('Cung cấp thêm ngữ cảnh để giúp đội ngũ kiểm duyệt...') }}"></textarea>
                    </div>
                </div>
                <div class="modal-footer" style="border-top:1px solid var(--border)">
                    <button type="button" class="btn-outline-accent" data-bs-dismiss="modal" style="text-decoration:none">{{ __('Hủy') }}</button>
                    <button type="submit" style="background:var(--accent);color:#fff;border:none;border-radius:8px;padding:.5rem 1.2rem;font-size:.875rem">
                        <i class="bi bi-flag me-1"></i>{{ __('Gửi báo cáo') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif
