<?php

namespace App\Authorization;

use App\Models\User;
use Illuminate\Support\Facades\Gate;

final class Permissions
{
    public const SUPER_ADMIN = 'super_admin';

    public const ADMIN = 'admin';

    public const USER = 'user';

    public const ROLES = [self::USER, self::ADMIN, self::SUPER_ADMIN];

    public const STAFF = 'admin-dashboard';

    public const SUPER = 'super-admin';

    public const CONTENT = 'content.manage';

    public const COMMENTS = 'comments.manage';

    public const MODERATION = 'moderation.manage';

    public const OPERATIONS = 'operations.manage';

    public const STORIES = 'stories.review';

    public const USERS = 'users.manage';

    public const DATA_EXPORT = 'data.export';

    public const DATA_BACKUP = 'data.backup';

    public const ALL = [
        self::CONTENT,
        self::COMMENTS,
        self::MODERATION,
        self::OPERATIONS,
        self::STORIES,
        self::USERS,
        self::DATA_EXPORT,
        self::DATA_BACKUP,
    ];

    /** What each permission lets an admin do, in the words of the account page. */
    public const LABELS = [
        self::CONTENT => 'Sửa bài viết, nguồn tin, chủ đề',
        self::COMMENTS => 'Ẩn và xóa bình luận',
        self::MODERATION => 'Xử lý báo cáo, xử phạt, kháng cáo',
        self::OPERATIONS => 'Theo dõi nguồn tin và tiến trình',
        self::STORIES => 'Duyệt tóm tắt Story',
        self::USERS => 'Quản lý tài khoản độc giả',
        self::DATA_EXPORT => 'Xuất dữ liệu',
        self::DATA_BACKUP => 'Tạo và tải bản sao lưu',
    ];

    public const MANAGE_USER = 'manage-user-account';

    public static function register(): void
    {
        Gate::define(self::STAFF, fn (User $user) => $user->isAdmin());
        Gate::define(self::SUPER, fn (User $user) => $user->isSuperAdmin());
        foreach (self::ALL as $permission) {
            Gate::define($permission, fn (User $user) => $user->hasPermission($permission));
        }
        Gate::define('review-story-brief', fn (User $user) => $user->hasPermission(self::STORIES));
        Gate::define(self::MANAGE_USER, fn (User $actor, User $target) => $actor->isSuperAdmin()
            || ($actor->hasPermission(self::USERS) && $target->isUser()));
    }
}
