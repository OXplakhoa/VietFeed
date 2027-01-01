<?php

namespace App\View\Components;

use App\Admin\Desk;
use App\Authorization\AdminRoutes;
use Illuminate\View\Component;
use Illuminate\View\View;

/** The admin desk: menu on the left, the page beside it. The menu lists only what the admin may open. */
class AdminLayout extends Component
{
    /** Group => list of [icon, label, routes in order of preference, pattern, count, Alt shortcut]. */
    private const MENU = [
        '' => [
            ['today', 'Hôm nay', ['admin.dashboard'], 'admin.dashboard', null, 1],
            ['figures', 'Số liệu', ['admin.figures'], 'admin.figures', null, null],
        ],
        'Kiểm duyệt' => [
            ['reports', 'Báo cáo', ['admin.reports.index'], 'admin.reports.*', 'reports', 2],
            ['sanctions', 'Xử phạt', ['admin.sanctions.index'], 'admin.sanctions.*', 'sanctions', null],
            ['comments', 'Bình luận', ['admin.comments.index'], 'admin.comments.*', null, null],
        ],
        'Nội dung' => [
            ['articles', 'Bài viết', ['admin.articles.index'], 'admin.articles.*', null, null],
            ['stories', 'Tóm tắt Story', ['admin.stories.index'], 'admin.stories.*', 'stories', null],
            ['sources', 'Nguồn tin', ['admin.sources.index', 'admin.sources.health'], 'admin.sources.*', 'sources', 3],
            ['topics', 'Chủ đề', ['admin.categories.index'], 'admin.categories.*', null, null],
        ],
        'Hệ thống' => [
            ['users', 'Tài khoản', ['admin.users.index'], 'admin.users.*', null, 4],
            ['processing', 'Tiến trình', ['admin.processing.index'], 'admin.processing.*', 'processing', null],
            ['data', 'Dữ liệu', ['admin.data.index', 'admin.data.backups.index'], 'admin.data.*', null, null],
            ['season', 'Giao diện mùa', ['admin.season.index'], 'admin.season.*', null, null],
            ['log', 'Nhật ký phân quyền', ['admin.authorization.audit'], 'admin.authorization.*', null, null],
        ],
    ];

    public function render(): View
    {
        $counts = app(Desk::class)->counts();
        $menu = [];
        foreach (self::MENU as $group => $items) {
            foreach ($items as [$icon, $label, $routes, $pattern, $count, $key]) {
                $route = collect($routes)->first(fn ($route) => AdminRoutes::allows($route));
                if ($route !== null) {
                    $menu[$group][] = [
                        'icon' => $icon, 'label' => $label, 'url' => route($route), 'current' => request()->routeIs($pattern),
                        'count' => $icon === 'today' ? array_sum($counts) : ($counts[$count] ?? 0), 'of' => $count ?? $icon, 'key' => $key,
                    ];
                }
            }
        }

        return view('layouts.admin', compact('menu'));
    }
}
