<?php

namespace App\Admin;

/** Plain words for the codes the system keeps. The code itself is kept for a hover (title), for whoever has to look it up. */
final class Words
{
    public const EVENTS = [
        'REPORTED' => 'Báo cáo mới', 'CASE_DISMISSED' => 'Bác bỏ', 'CASE_FALSE_REPORT' => 'Báo cáo sai',
        'CASE_ACTIONED' => 'Xử lý báo cáo', 'CASE_REOPENED' => 'Hoàn tác, mở lại báo cáo',
        'SANCTION_ISSUED' => 'Áp dụng mức phạt', 'COMMENT_HIDDEN' => 'Ẩn bình luận', 'COMMENT_UNHIDDEN' => 'Hiện lại bình luận',
        'APPEAL_SUBMITTED' => 'Gửi kháng cáo', 'APPEAL_APPROVED' => 'Chấp nhận kháng cáo', 'APPEAL_DENIED' => 'Từ chối kháng cáo',
        'SANCTION_REVOKED' => 'Thu hồi mức phạt',
    ];

    /** One background job, by the event it carries. */
    public static function job(?string $type): string
    {
        return self::EVENTS[$type] ?? (stripos((string) $type, 'story') === 0 ? 'Cập nhật Story' : 'Chưa rõ việc gì');
    }

    /** Why a feed could not be read. */
    public static function feedError(?string $type, ?string $message = null, ?int $status = null): string
    {
        $status ??= preg_match('/HTTP (\d{3})/', (string) $message, $found) ? (int) $found[1] : null;

        return match (true) {
            $type === 'connection_error' => 'Không kết nối được tới trang báo',
            $type === 'invalid_xml' => 'Trang báo gửi về nội dung không đọc được',
            $type === 'empty_feed', $type === 'no_valid_items' => 'Trang báo không gửi bài nào đọc được',
            $type === 'missing_feed_url' => 'Chưa có địa chỉ lấy tin',
            $status === 429 => 'Trang báo yêu cầu lấy tin chậm lại',
            in_array($status, [401, 403], true) => 'Trang báo từ chối cho lấy tin',
            in_array($status, [404, 410], true) => 'Địa chỉ lấy tin không còn nữa',
            $status >= 500 => 'Máy chủ của trang báo đang lỗi',
            $type === 'http_error' => 'Trang báo trả lời không bình thường',
            default => 'Chưa rõ nguyên nhân',
        };
    }

    /** Why the AI could not write a summary. */
    public static function briefError(?string $category): string
    {
        return match ($category) {
            'disabled' => 'AI đang tắt',
            'invalid_output' => 'Bản AI viết không đạt yêu cầu',
            'queue_unavailable', 'worker_failed', null => 'Việc viết bị ngắt giữa chừng',
            default => 'Dịch vụ AI gặp lỗi',
        };
    }
}
