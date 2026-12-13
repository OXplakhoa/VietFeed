<x-app-layout>
    <x-slot name="title">Dữ liệu — Quản trị VietFeed</x-slot>

    @php
        $formatBytes = static function (?int $bytes): string {
            if ($bytes === null || $bytes <= 0) {
                return '0 B';
            }
            $units = ['B', 'KB', 'MB', 'GB'];
            $power = min((int) floor(log($bytes, 1024)), count($units) - 1);
            $value = $bytes / (1024 ** $power);

            return $power === 0
                ? number_format($bytes).' B'
                : number_format($value, $value >= 10 ? 1 : 2).' '.$units[$power];
        };

        $formatTime = static function (?string $iso): string {
            if (! $iso) {
                return '—';
            }
            try {
                return \Carbon\CarbonImmutable::parse($iso)
                    ->setTimezone('Asia/Ho_Chi_Minh')
                    ->format('d/m/Y H:i:s');
            } catch (\Throwable) {
                return $iso;
            }
        };

        $datasetLabels = [
            'articles' => 'Bài viết',
            'sources' => 'Nguồn tin',
            'categories' => 'Chủ đề',
            'stories' => 'Nhóm tin (Story)',
        ];

        $operationLabels = [
            \App\DataExport\DataOperationAudit::OP_EXPORT => 'Xuất dữ liệu',
            \App\DataExport\DataOperationAudit::OP_BACKUP_CREATED => 'Tạo bản sao lưu',
            \App\DataExport\DataOperationAudit::OP_BACKUP_DOWNLOAD => 'Tải bản sao lưu',
            \App\DataExport\DataOperationAudit::OP_BACKUP_DELETE => 'Xóa bản sao lưu',
        ];
    @endphp

    <div class="container-xl py-4">
        @include('admin.partials.nav')

        <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
            <div>
                <h2 class="mb-1" style="font-family:'Playfair Display',serif;font-size:1.55rem">
                    <i class="bi bi-database-down me-2" style="color:var(--accent)"></i>Xuất dữ liệu &amp; Sao lưu
                </h2>
                <p class="mb-0" style="color:var(--text-muted);font-size:.9rem">
                    Tải danh sách nội dung công khai về máy hoặc tạo bản sao lưu định kỳ. Dữ liệu tài khoản, mật khẩu và thanh toán luôn được tách riêng và không bao giờ đưa vào tệp tải về.
                </p>
            </div>
        </div>

        <div class="row g-4 mb-4">
            @if($canExport)
                <div class="{{ $canBackup ? 'col-lg-5' : 'col-lg-7' }}">
                    <section class="p-4 h-100" style="background:var(--surface);border:1px solid var(--border);border-radius:12px">
                        <div class="d-flex align-items-center gap-2 mb-3">
                            <div style="background:rgba(96,165,250,.12);border-radius:10px;width:38px;height:38px;display:flex;align-items:center;justify-content:center;flex-shrink:0">
                                <i class="bi bi-filetype-csv" style="font-size:1.15rem;color:#60a5fa"></i>
                            </div>
                            <div>
                                <h3 class="h5 mb-0" style="font-family:'Playfair Display',serif">Xuất tệp dữ liệu</h3>
                                <div style="font-size:.8rem;color:var(--text-muted)">Tải trực tiếp theo nhóm nội dung công khai</div>
                            </div>
                        </div>

                        <form method="GET" action="{{ route('admin.data.export') }}" id="vf-export-form">
                            <div class="mb-3">
                                <label for="export-dataset" class="form-label" style="font-size:.85rem;color:var(--text-muted);font-weight:500">
                                    Nhóm dữ liệu
                                </label>
                                <select id="export-dataset" name="dataset" class="form-select"
                                        style="background:var(--surface-alt);border-color:var(--border);color:var(--text)">
                                    <option value="articles" @selected(old('dataset', request('dataset', 'articles')) === 'articles')>Bài viết (tiêu đề, nguồn, chủ đề, ngày đăng, liên kết, thời lượng đọc)</option>
                                    <option value="sources" @selected(old('dataset', request('dataset')) === 'sources')>Nguồn tin (kèm tình trạng hoạt động)</option>
                                    <option value="categories" @selected(old('dataset', request('dataset')) === 'categories')>Chủ đề</option>
                                    <option value="stories" @selected(old('dataset', request('dataset')) === 'stories')>Nhóm tin (Story: tiêu đề, trạng thái, số bài)</option>
                                </select>
                            </div>

                            <div class="mb-3" id="vf-export-date-range">
                                <div class="row g-2">
                                    <div class="col-sm-6">
                                        <label for="export-date-from" class="form-label" style="font-size:.82rem;color:var(--text-muted)">
                                            Từ ngày (tùy chọn)
                                        </label>
                                        <input id="export-date-from" type="date" name="date_from" value="{{ old('date_from', request('date_from')) }}"
                                               class="form-control"
                                               style="background:var(--surface-alt);border-color:var(--border);color:var(--text)">
                                    </div>
                                    <div class="col-sm-6">
                                        <label for="export-date-to" class="form-label" style="font-size:.82rem;color:var(--text-muted)">
                                            Đến ngày (tùy chọn)
                                        </label>
                                        <input id="export-date-to" type="date" name="date_to" value="{{ old('date_to', request('date_to')) }}"
                                               class="form-control"
                                               style="background:var(--surface-alt);border-color:var(--border);color:var(--text)">
                                    </div>
                                </div>
                                <div class="mt-1" style="font-size:.76rem;color:var(--text-muted)">
                                    Bộ lọc khoảng ngày áp dụng cho ngày đăng của bài viết.
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label d-block" style="font-size:.85rem;color:var(--text-muted);font-weight:500">
                                    Định dạng tệp
                                </label>
                                <div class="d-flex flex-column gap-2">
                                    <label class="form-check p-2 px-3 rounded mb-0" style="background:var(--surface-alt);border:1px solid var(--border);cursor:pointer">
                                        <input class="form-check-input me-2" type="radio" name="format" value="csv"
                                               @checked(old('format', request('format', 'csv')) === 'csv')>
                                        <span class="fw-medium">Bảng tính CSV</span>
                                        <span class="d-block" style="font-size:.78rem;color:var(--text-muted)">Hiển thị đúng tiếng Việt khi mở trực tiếp bằng Excel</span>
                                    </label>
                                    <label class="form-check p-2 px-3 rounded mb-0" style="background:var(--surface-alt);border:1px solid var(--border);cursor:pointer">
                                        <input class="form-check-input me-2" type="radio" name="format" value="jsonl"
                                               @checked(old('format', request('format')) === 'jsonl')>
                                        <span class="fw-medium">Tệp JSON theo dòng</span>
                                        <span class="d-block" style="font-size:.78rem;color:var(--text-muted)">Mỗi dòng là một bản ghi đầy đủ trường công khai</span>
                                    </label>
                                </div>
                            </div>

                            <button type="submit" class="btn-accent w-100"
                                    style="padding:.55rem 1.25rem;border-radius:8px;font-size:.9rem;border:none;cursor:pointer">
                                <i class="bi bi-download me-1"></i>Tải tệp xuống
                            </button>
                        </form>

                        <div class="mt-3 p-2 px-3" style="background:var(--surface-alt);border:1px solid var(--border);border-radius:8px;font-size:.78rem;color:var(--text-muted)">
                            <i class="bi bi-shield-check me-1"></i>Chỉ xuất thông tin nội dung công khai. Không chứa dữ liệu người dùng, email hay thanh toán.
                        </div>
                    </section>
                </div>
            @endif

            @if($canBackup)
                <div class="{{ $canExport ? 'col-lg-7' : 'col-12' }}">
                    <section class="p-4 h-100" style="background:var(--surface);border:1px solid var(--border);border-radius:12px">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
                            <div class="d-flex align-items-center gap-2">
                                <div style="background:rgba(52,211,153,.12);border-radius:10px;width:38px;height:38px;display:flex;align-items:center;justify-content:center;flex-shrink:0">
                                    <i class="bi bi-archive" style="font-size:1.15rem;color:#34d399"></i>
                                </div>
                                <div>
                                    <h3 class="h5 mb-0" style="font-family:'Playfair Display',serif">Bản sao lưu dữ liệu nội dung</h3>
                                    <div style="font-size:.8rem;color:var(--text-muted)">
                                        Tự động giữ tối đa {{ number_format($maxRetained) }} bản gần nhất · Gồm Chủ đề, Nguồn tin, Bài viết và Nhóm tin
                                    </div>
                                </div>
                            </div>

                            <form method="POST" action="{{ route('admin.data.backups.store') }}">
                                @csrf
                                <button type="submit" class="btn-accent" @disabled($backupRunning)
                                        style="padding:.5rem 1.1rem;border-radius:8px;font-size:.86rem;border:none;cursor:pointer;{{ $backupRunning ? 'opacity:.6;cursor:not-allowed' : '' }}">
                                    <i class="bi bi-plus-circle me-1"></i>{{ $backupRunning ? 'Đang tạo bản sao lưu...' : 'Tạo bản sao lưu' }}
                                </button>
                            </form>
                        </div>

                        @if($backupRunning)
                            <div class="alert d-flex align-items-center gap-2 py-2 px-3 mb-3"
                                 style="background:rgba(251,191,36,.1);border:1px solid rgba(251,191,36,.35);color:var(--text);border-radius:8px;font-size:.84rem"
                                 role="status">
                                <i class="bi bi-hourglass-split" style="color:#f59e0b"></i>
                                <span>Hệ thống đang tạo bản sao lưu mới ở nền. Hãy tải lại trang sau giây lát để xem bản hoàn chỉnh.</span>
                            </div>
                        @endif

                        <div class="table-responsive">
                            <table class="table align-middle mb-0" style="color:var(--text);font-size:.86rem">
                                <thead>
                                    <tr style="color:var(--text-muted);font-size:.78rem">
                                        <th scope="col">Thời điểm tạo</th>
                                        <th scope="col" class="text-end">Số bản ghi</th>
                                        <th scope="col" class="text-end">Dung lượng</th>
                                        <th scope="col">Trạng thái</th>
                                        <th scope="col" class="text-end">Thao tác</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($backups as $item)
                                        <tr>
                                            <td>
                                                <div class="fw-medium">{{ $formatTime($item['created_at']) }}</div>
                                                <div style="font-size:.75rem;color:var(--text-muted)">Mã bản: {{ $item['id'] }}</div>
                                            </td>
                                            <td class="text-end">
                                                @if($item['total_documents'] !== null)
                                                    <div class="fw-medium">{{ number_format($item['total_documents']) }}</div>
                                                    @if(! empty($item['collections']))
                                                        <div style="font-size:.73rem;color:var(--text-muted)">
                                                            {{ number_format((int) ($item['collections']['articles']['documents'] ?? 0)) }} bài ·
                                                            {{ number_format((int) ($item['collections']['sources']['documents'] ?? 0)) }} nguồn ·
                                                            {{ number_format((int) ($item['collections']['categories']['documents'] ?? 0)) }} chủ đề ·
                                                            {{ number_format((int) ($item['collections']['stories']['documents'] ?? 0)) }} nhóm tin
                                                        </div>
                                                    @endif
                                                @else
                                                    —
                                                @endif
                                            </td>
                                            <td class="text-end">{{ $formatBytes($item['total_size_bytes']) }}</td>
                                            <td>
                                                @if($item['status'] === 'completed')
                                                    <span class="badge" style="background:rgba(34,197,94,.14);color:#22c55e;font-weight:500">Hoàn tất</span>
                                                @else
                                                    <span class="badge" style="background:rgba(245,158,11,.14);color:#f59e0b;font-weight:500">Chưa hoàn tất</span>
                                                @endif
                                            </td>
                                            <td class="text-end">
                                                <div class="d-inline-flex gap-1">
                                                    @if($item['downloadable'])
                                                        <a href="{{ route('admin.data.backups.download', $item['id']) }}"
                                                           class="btn btn-sm"
                                                           style="background:var(--surface-alt);color:var(--text);border:1px solid var(--border);border-radius:6px;font-size:.78rem">
                                                            <i class="bi bi-download me-1"></i>Tải về
                                                        </a>
                                                    @endif
                                                    <form method="POST" action="{{ route('admin.data.backups.destroy', $item['id']) }}"
                                                          onsubmit="vfConfirmForm(event, this, 'Xóa bản sao lưu {{ $item['id'] }}? Hành động này không thể hoàn tác.')">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="btn btn-sm"
                                                                aria-label="Xóa bản sao lưu {{ $item['id'] }}"
                                                                title="Xóa bản sao lưu"
                                                                style="background:rgba(239,68,68,.1);color:#ef4444;border:1px solid rgba(239,68,68,.28);border-radius:6px;font-size:.78rem">
                                                            <i class="bi bi-trash"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="5" class="text-center py-4" style="color:var(--text-muted)">
                                                Chưa có bản sao lưu nào. Nhấn <strong>Tạo bản sao lưu</strong> để lưu một bản mới.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        <div class="mt-3 p-2 px-3" style="background:var(--surface-alt);border:1px solid var(--border);border-radius:8px;font-size:.78rem;color:var(--text-muted)">
                            <i class="bi bi-info-circle me-1"></i>Vì lý do an toàn, việc khôi phục dữ liệu từ bản sao lưu không thực hiện trực tiếp trên trang quản trị mà do bộ phận kỹ thuật vận hành theo quy trình riêng.
                        </div>
                    </section>
                </div>
            @endif
        </div>

        {{-- Recent activity log --}}
        <section class="p-4" style="background:var(--surface);border:1px solid var(--border);border-radius:12px">
            <h3 class="h5 mb-3" style="font-family:'Playfair Display',serif">
                <i class="bi bi-clock-history me-2" style="color:var(--accent)"></i>Lịch sử xuất &amp; sao lưu gần đây
            </h3>

            @if($events === null)
                <p class="mb-0" role="status" style="color:var(--text-muted);font-size:.88rem">
                    Lịch sử thao tác tạm thời chưa khả dụng.
                </p>
            @elseif($events === [])
                <p class="mb-0" style="color:var(--text-muted);font-size:.88rem">
                    Chưa có hoạt động xuất dữ liệu hoặc sao lưu nào trong 30 ngày qua.
                </p>
            @else
                <div class="table-responsive">
                    <table class="table align-middle mb-0" style="color:var(--text);font-size:.85rem">
                        <thead>
                            <tr style="color:var(--text-muted);font-size:.78rem">
                                <th scope="col">Thời điểm</th>
                                <th scope="col">Người thực hiện</th>
                                <th scope="col">Thao tác</th>
                                <th scope="col">Mục</th>
                                <th scope="col">Chi tiết</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($events as $event)
                                @php
                                    $op = (string) ($event['operation'] ?? '');
                                    $target = (string) ($event['target'] ?? '');
                                    $details = (array) ($event['details_decoded'] ?? []);
                                    $summaryParts = [];
                                    if (! empty($details['format'])) {
                                        $summaryParts[] = strtoupper((string) $details['format']);
                                    }
                                    if (! empty($details['date_from']) || ! empty($details['date_to'])) {
                                        $summaryParts[] = 'Ngày: '.($details['date_from'] ?? '…').' → '.($details['date_to'] ?? '…');
                                    }
                                    if (isset($details['documents'])) {
                                        $summaryParts[] = number_format((int) $details['documents']).' bản ghi';
                                    }
                                    if (isset($details['size_bytes'])) {
                                        $summaryParts[] = $formatBytes((int) $details['size_bytes']);
                                    }
                                    if (! empty($details['archive'])) {
                                        $summaryParts[] = 'Tệp nén '.strtoupper((string) $details['archive']);
                                    }
                                @endphp
                                <tr>
                                    <td>{{ $formatTime(isset($event['occurred_at']) ? (string) $event['occurred_at'] : null) }}</td>
                                    <td>{{ $actors[$event['actor_id'] ?? ''] ?? 'Quản trị viên' }}</td>
                                    <td>{{ $operationLabels[$op] ?? $op }}</td>
                                    <td>{{ $datasetLabels[$target] ?? $target }}</td>
                                    <td style="color:var(--text-muted)">{{ $summaryParts !== [] ? implode(' · ', $summaryParts) : '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>

    @if($canExport)
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const datasetSelect = document.getElementById('export-dataset');
                const dateRange = document.getElementById('vf-export-date-range');
                if (!datasetSelect || !dateRange) return;

                const syncDateRange = () => {
                    const isArticles = datasetSelect.value === 'articles';
                    dateRange.style.display = isArticles ? '' : 'none';
                    dateRange.querySelectorAll('input').forEach((input) => {
                        input.disabled = !isArticles;
                    });
                };

                datasetSelect.addEventListener('change', syncDateRange);
                syncDateRange();
            });
        </script>
    @endif
</x-app-layout>
