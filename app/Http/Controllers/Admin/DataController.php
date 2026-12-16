<?php

namespace App\Http\Controllers\Admin;

use App\Authorization\Permissions;
use App\DataExport\ContentBackupService;
use App\DataExport\ContentExporter;
use App\DataExport\DataOperationAudit;
use App\Http\Controllers\Controller;
use App\Jobs\CreateContentBackupJob;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class DataController extends Controller
{
    public function __construct(
        private ContentExporter $exporter,
        private ContentBackupService $backups,
        private DataOperationAudit $audit,
    ) {}

    public function index(Request $request): View
    {
        return $this->renderPage($request);
    }

    public function backups(Request $request): View
    {
        return $this->renderPage($request);
    }

    public function export(Request $request): StreamedResponse
    {
        $data = $request->validate([
            'dataset' => ['required', 'string', Rule::in(ContentExporter::DATASETS)],
            'format' => ['required', 'string', Rule::in(ContentExporter::FORMATS)],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ], [
            'dataset.required' => 'Vui lòng chọn nhóm dữ liệu cần xuất.',
            'dataset.in' => 'Nhóm dữ liệu không được hỗ trợ.',
            'format.required' => 'Vui lòng chọn định dạng tệp.',
            'format.in' => 'Định dạng tệp không được hỗ trợ.',
            'date_from.date' => 'Ngày bắt đầu không hợp lệ.',
            'date_to.date' => 'Ngày kết thúc không hợp lệ.',
            'date_to.after_or_equal' => 'Ngày kết thúc phải lớn hơn hoặc bằng ngày bắt đầu.',
        ]);

        $dateFrom = $data['dataset'] === 'articles' && ! empty($data['date_from'])
            ? CarbonImmutable::parse($data['date_from'])
            : null;
        $dateTo = $data['dataset'] === 'articles' && ! empty($data['date_to'])
            ? CarbonImmutable::parse($data['date_to'])
            : null;

        $details = ['format' => $data['format']];
        if ($dateFrom !== null) {
            $details['date_from'] = $dateFrom->toDateString();
        }
        if ($dateTo !== null) {
            $details['date_to'] = $dateTo->toDateString();
        }

        $this->audit->record(
            (string) $request->user()->id,
            DataOperationAudit::OP_EXPORT,
            $data['dataset'],
            $details,
        );

        return $this->exporter->download($data['dataset'], $data['format'], $dateFrom, $dateTo);
    }

    public function storeBackup(Request $request): RedirectResponse
    {
        $destination = $this->redirectRoute($request);

        if ($this->backups->isLocked()) {
            return redirect()->route($destination)
                ->with('error', 'Hệ thống đang tạo một bản sao lưu khác. Vui lòng đợi hoàn tất rồi thử lại.');
        }

        CreateContentBackupJob::dispatch((string) $request->user()->id);

        return redirect()->route($destination)
            ->with('success', 'Đã ghi nhận yêu cầu sao lưu dữ liệu. Nếu bản mới chưa xuất hiện ngay, hãy tải lại trang sau giây lát.');
    }

    public function downloadBackup(Request $request, string $backup): BinaryFileResponse
    {
        abort_unless(ContentBackupService::isValidId($backup), 404);

        try {
            $zipPath = $this->backups->buildDownloadZip($backup);
        } catch (RuntimeException) {
            abort(404);
        }

        try {
            $this->audit->record(
                (string) $request->user()->id,
                DataOperationAudit::OP_BACKUP_DOWNLOAD,
                $backup,
                ['archive' => 'zip'],
            );

            return response()->download($zipPath, "vietfeed-backup-{$backup}.zip", [
                'Content-Type' => 'application/zip',
                'Cache-Control' => 'no-store',
                'X-Content-Type-Options' => 'nosniff',
            ])->deleteFileAfterSend(true);
        } catch (Throwable $e) {
            @unlink($zipPath);
            throw $e;
        }
    }

    public function destroyBackup(Request $request, string $backup): RedirectResponse
    {
        abort_unless(ContentBackupService::isValidId($backup), 404);

        $destination = $this->redirectRoute($request);
        if (! $this->backups->deleteBackup($backup)) {
            return redirect()->route($destination)->with('error', 'Không tìm thấy bản sao lưu cần xóa.');
        }

        $this->audit->record(
            (string) $request->user()->id,
            DataOperationAudit::OP_BACKUP_DELETE,
            $backup,
        );

        return redirect()->route($destination)->with('success', 'Đã xóa bản sao lưu.');
    }

    private function renderPage(Request $request): View
    {
        $user = $request->user();
        $canExport = $user->hasPermission(Permissions::DATA_EXPORT);
        $canBackup = $user->hasPermission(Permissions::DATA_BACKUP);

        $backupItems = $canBackup ? $this->backups->listBackups() : [];
        $backupRunning = $canBackup ? $this->backups->isLocked() : false;
        $maxRetained = $this->backups->maxRetained();

        $rawEvents = $this->audit->recent(20);
        $events = $rawEvents === null ? null : array_values(array_filter(
            $rawEvents,
            function (array $event) use ($canExport, $canBackup): bool {
                $op = (string) ($event['operation'] ?? '');
                if ($op === DataOperationAudit::OP_EXPORT) {
                    return $canExport;
                }

                return $canBackup;
            },
        ));

        $actors = [];
        if (is_array($events) && $events !== []) {
            $actorIds = array_values(array_unique(array_filter(array_column($events, 'actor_id'))));
            $users = User::whereIn('_id', $actorIds)->get(['_id', 'name'])->keyBy('id');
            foreach ($actorIds as $id) {
                $actor = $users->get($id);
                $actors[$id] = $actor ? ($actor->name ?: 'Quản trị viên') : 'Tài khoản đã xóa';
            }
        }

        return view('admin.data.index', [
            'canExport' => $canExport,
            'canBackup' => $canBackup,
            'backups' => $backupItems,
            'backupRunning' => $backupRunning,
            'maxRetained' => $maxRetained,
            'events' => $events,
            'actors' => $actors,
        ]);
    }

    private function redirectRoute(Request $request): string
    {
        return $request->user()->hasPermission(Permissions::DATA_EXPORT)
            ? 'admin.data.index'
            : 'admin.data.backups.index';
    }
}
