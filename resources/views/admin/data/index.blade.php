<x-admin-layout>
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
                ? number_format($bytes, 0, ',', '.').' B'
                : number_format($value, $value >= 10 ? 1 : 2).' '.$units[$power];
        };

        $formatTime = static function (?string $iso): string {
            if (! $iso) {
                return 'Không rõ';
            }
            try {
                return \Carbon\CarbonImmutable::parse($iso)
                    ->setTimezone('Asia/Ho_Chi_Minh')
                    ->format('H:i, d/m/Y');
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

    <header class="ad-head"><h1>Dữ liệu</h1><p>Tải nội dung về máy và giữ bản sao lưu. Tài khoản, email và thanh toán không bao giờ nằm trong tệp.</p></header>

    <div class="ad-figures">
        @if($canExport)
        <section><h2>Xuất tệp dữ liệu</h2>
            <form method="GET" action="{{ route('admin.data.export') }}" id="vf-export-form" class="ad-form ad-plain">
                <label class="ad-field">Lấy gì<select id="export-dataset" name="dataset" class="form-select">@foreach($datasetLabels as $value => $label)<option value="{{ $value }}" @selected(old('dataset', request('dataset', 'articles')) === $value)>{{ $label }}</option>@endforeach</select></label>
                <div id="vf-export-date-range" class="ad-cols">
                    <label class="ad-field">Đăng từ ngày<input type="date" name="date_from" value="{{ old('date_from', request('date_from')) }}" class="ad-input"></label>
                    <label class="ad-field">Đến ngày<input type="date" name="date_to" value="{{ old('date_to', request('date_to')) }}" class="ad-input"></label>
                </div>
                <fieldset><legend>Loại tệp</legend>
                    <label class="ad-check"><input type="radio" name="format" value="csv" @checked(old('format', request('format', 'csv')) === 'csv')>Bảng tính CSV, mở được bằng Excel</label>
                    <label class="ad-check"><input type="radio" name="format" value="jsonl" @checked(old('format', request('format')) === 'jsonl')>JSON theo dòng, cho lập trình</label>
                </fieldset>
                <div><button class="ad-btn ad-go">Tải tệp xuống</button></div>
            </form>
        </section>
        @endif

        @if($canBackup)
        <section><h2>Bản sao lưu</h2>
            <p class="ad-mut">Gồm chủ đề, nguồn tin, bài viết và Story. Giữ {{ $maxRetained }} bản gần nhất.</p>
            <form method="POST" action="{{ route('admin.data.backups.store') }}" class="mb-3">@csrf<button class="ad-btn {{ $canExport ? '' : 'ad-go' }}" @disabled($backupRunning)>{{ $backupRunning ? 'Đang tạo bản sao lưu...' : 'Tạo bản sao lưu' }}</button></form>
            @if($backupRunning)<p role="status">Bản mới đang được tạo. Tải lại trang sau ít phút để xem.</p>@endif
            <ul class="ad-lines">
            @forelse($backups as $item)
                <li><b>{{ $formatTime($item['created_at']) }}</b>, {{ $item['status'] === 'completed' ? 'Hoàn tất' : 'Chưa hoàn tất' }}
                    <small>{{ $formatBytes($item['total_size_bytes']) }}@if(! empty($item['collections'])), {{ number_format((int) ($item['collections']['articles']['documents'] ?? 0), 0, ',', '.') }} bài, {{ (int) ($item['collections']['sources']['documents'] ?? 0) }} nguồn tin, {{ (int) ($item['collections']['stories']['documents'] ?? 0) }} Story @endif</small>
                    <small>Mã {{ $item['id'] }}</small>
                    <div class="ad-row">
                        @if($item['downloadable'])<a class="ad-txt" href="{{ route('admin.data.backups.download', $item['id']) }}">Tải về</a>@endif
                        <form method="POST" action="{{ route('admin.data.backups.destroy', $item['id']) }}" onsubmit="vfConfirmForm(event, this, 'Xóa bản sao lưu này? Việc này không hoàn tác được.')">@csrf @method('DELETE')<button class="ad-txt ad-bad" aria-label="Xóa bản sao lưu {{ $item['id'] }}">Xóa</button></form>
                    </div></li>
            @empty<li class="ad-mut">Chưa có bản sao lưu nào.</li>@endforelse
            </ul>
        </section>
        @endif
    </div>

    <section class="mt-5"><h2 class="mb-2">Đã làm trong 30 ngày qua</h2>
        @if($events === null)
            <p class="ad-alert" role="status">Lịch sử thao tác tạm thời chưa khả dụng.</p>
        @else
        <table class="ad-list">
            <thead><tr><th>Việc</th><th>Chi tiết</th><th>Người thực hiện</th><th>Lúc</th></tr></thead>
            <tbody>
            @forelse($events as $event)
                @php
                                    $op = (string) ($event['operation'] ?? '');
                                    $target = (string) ($event['target'] ?? '');
                                    $details = (array) ($event['details_decoded'] ?? []);
                                    $summaryParts = [];
                                    if (! empty($details['format'])) {
                                        $summaryParts[] = strtoupper((string) $details['format']);
                                    }
                                    if (! empty($details['date_from']) || ! empty($details['date_to'])) {
                                        $summaryParts[] = 'ngày '.($details['date_from'] ?? '…').' đến '.($details['date_to'] ?? '…');
                                    }
                                    if (isset($details['documents'])) {
                                        $summaryParts[] = number_format((int) $details['documents'], 0, ',', '.').' bản ghi';
                                    }
                                    if (isset($details['size_bytes'])) {
                                        $summaryParts[] = $formatBytes((int) $details['size_bytes']);
                                    }
                                    if (! empty($details['archive'])) {
                                        $summaryParts[] = 'Tệp nén '.strtoupper((string) $details['archive']);
                                    }
                                @endphp
                <tr>
                    <td class="ad-main-cell">{{ $operationLabels[$op] ?? $op }}@if(isset($datasetLabels[$target])): {{ Str::lcfirst($datasetLabels[$target]) }}@endif</td>
                    <td data-l="Chi tiết">{{ $summaryParts !== [] ? implode(', ', $summaryParts) : 'Không có' }}</td>
                    <td data-l="Người làm">{{ $actors[$event['actor_id'] ?? ''] ?? 'Quản trị viên' }}</td>
                    <td data-l="Lúc">{{ $formatTime(isset($event['occurred_at']) ? (string) $event['occurred_at'] : null) }}</td>
                </tr>
            @empty<tr><td colspan="4" class="ad-none">Chưa xuất hay sao lưu lần nào.</td></tr>@endforelse
            </tbody>
        </table>
        @endif
    </section>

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
</x-admin-layout>
