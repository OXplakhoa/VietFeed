<x-app-layout>
    <x-slot name="title">{{ __('Dán bài để học') }} — VietFeed</x-slot>

    <div class="container-xl py-4">
        <div class="mx-auto" style="max-width:46rem">
            <div class="mb-3">
                <a href="{{ route('study.index') }}" class="text-decoration-none" style="color:var(--text-muted);font-size:.9rem">
                    &larr; {{ __('Bài đang học') }}
                </a>
            </div>

            <div class="section-header">
                <h2>{{ __('Dán bài để học') }}</h2>
            </div>

            <form method="POST" action="{{ route('study.paste.store') }}" class="vf-study-card p-4">
                @csrf

                <div class="mb-3">
                    <label for="study-title" class="form-label fw-medium">{{ __('Tiêu đề') }}</label>
                    <input id="study-title"
                           type="text"
                           name="title"
                           class="form-control @error('title') is-invalid @enderror"
                           value="{{ old('title', $prefillTitle) }}"
                           maxlength="300"
                           required>
                    @error('title')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="mb-3">
                    <label for="study-url" class="form-label fw-medium">{{ __('Liên kết gốc (không bắt buộc)') }}</label>
                    <input id="study-url"
                           type="url"
                           name="source_url"
                           class="form-control @error('source_url') is-invalid @enderror"
                           value="{{ old('source_url', $prefillUrl) }}"
                           placeholder="https://…">
                    <div class="form-text">{{ __('Nếu trùng liên kết đã lưu, nội dung mới sẽ cập nhật vào bài học cũ.') }}</div>
                    @error('source_url')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="mb-4">
                    <label for="study-text" class="form-label fw-medium">{{ __('Nội dung bài viết') }}</label>
                    <textarea id="study-text"
                              name="text"
                              rows="12"
                              class="form-control @error('text') is-invalid @enderror"
                              placeholder="{{ __('Dán nội dung tiếng Nhật hoặc tiếng Anh vào đây…') }}"
                              required>{{ old('text') }}</textarea>
                    @error('text')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="d-flex align-items-center gap-2">
                    <button type="submit" class="btn-accent vf-press">
                        {{ __('Lưu để học') }}
                    </button>
                    <a href="{{ route('study.index') }}" class="btn-outline-accent vf-press" style="text-decoration:none">
                        {{ __('Hủy') }}
                    </a>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
