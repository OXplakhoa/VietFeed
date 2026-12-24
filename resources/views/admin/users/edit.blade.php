<x-admin-layout>
    <x-slot name="title">Sửa tài khoản — Quản trị VietFeed</x-slot>

    <a class="ad-back" href="{{ route('admin.users.index') }}">‹ Tài khoản</a>
    <header class="ad-head"><h1>{{ $user->name }}</h1><p>{{ $user->email }}</p></header>

    <div class="ad-case">
        <form action="{{ route('admin.users.update', $user) }}" method="POST" class="ad-form ad-plain">
            @csrf @method('PUT')
            <label class="ad-field">Tên<input name="name" value="{{ old('name', $user->name) }}" class="ad-input" required>@error('name')<small class="ad-err">{{ $message }}</small>@enderror</label>
            <label class="ad-field">Email<input type="email" name="email" value="{{ old('email', $user->email) }}" class="ad-input" required>@error('email')<small class="ad-err">{{ $message }}</small>@enderror</label>
            @can('super-admin')
            <input type="hidden" name="permissions_form" value="1">
            <label class="ad-field">Vai trò<select id="user-role" name="role" class="form-select">@foreach(['user' => 'Người đọc', 'admin' => 'Quản trị', 'super_admin' => 'Quản trị toàn quyền'] as $value => $label)<option value="{{ $value }}" @selected(old('role', $user->role) === $value)>{{ $label }}</option>@endforeach</select>@error('role')<small class="ad-err">{{ $message }}</small>@enderror</label>
            <fieldset id="admin-permissions">
                <legend>Được làm gì</legend>
                @foreach(\App\Authorization\Permissions::LABELS as $permission => $label)
                    <label class="ad-check"><input type="checkbox" name="permissions[]" value="{{ $permission }}" @checked(in_array($permission, (array) old('permissions', old('permissions_form') ? [] : $user->permissions), true))>{{ $label }}</label>
                @endforeach
            </fieldset>
            @if($errors->has('permissions') || $errors->has('permissions.*'))<p class="ad-err">{{ $errors->first('permissions') ?: $errors->first('permissions.*') }}</p>@endif
            @push('scripts')
            <script>
            (() => {
                const role = document.getElementById('user-role'), permissions = document.getElementById('admin-permissions');
                const sync = () => { permissions.disabled = permissions.hidden = role.value !== 'admin'; };
                role.addEventListener('change', sync); sync();
            })();
            </script>
            @endpush
            @endcan
            <div class="ad-row"><button class="ad-btn ad-go">Lưu thay đổi</button><a class="ad-more" href="{{ route('admin.users.index') }}">Hủy</a></div>
        </form>

        <aside>
            <section><h2>Hoạt động</h2>
                <dl class="ad-facts">
                    @foreach(['Gói đọc' => $user->isPro() ? 'Pro' : 'Miễn phí', 'Tham gia' => $user->created_at->format('d/m/Y'), 'Xác minh email' => $user->email_verified_at?->format('d/m/Y') ?? 'Chưa xác minh', 'Bình luận' => $user->comments()->count(), 'Bài đã lưu' => $user->bookmarks()->count()] as $label => $value)
                        <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                    @endforeach
                </dl>
                @if($user->stripeCustomerUrl())<a class="ad-more" href="{{ $user->stripeCustomerUrl() }}" target="_blank" rel="noopener">Xem thanh toán trên Stripe</a>@endif
            </section>

            @can(\App\Authorization\Permissions::MODERATION)
            <section><h2>Xử phạt</h2>
                <form action="{{ route('admin.sanctions.store') }}" method="POST" class="ad-form">
                    @csrf <input type="hidden" name="user_id" value="{{ $user->id }}">
                    <label class="ad-field">Mức phạt<select name="type" class="form-select" required>@foreach(['warning' => 'Cảnh cáo', 'mute' => 'Cấm bình luận', 'temporary_ban' => 'Cấm tạm thời', 'permanent_ban' => 'Cấm vĩnh viễn'] as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></label>
                    <label class="ad-field" id="sanction-days">Trong bao lâu<select name="duration_days" class="form-select">@foreach([3, 7, 14, 30] as $days)<option value="{{ $days }}" @selected($days === 7)>{{ $days }} ngày</option>@endforeach</select></label>
                    <label class="ad-field">Lý do gửi cho người này<textarea name="reason" class="ad-input" rows="2" required maxlength="2000"></textarea></label>
                    <div><button class="ad-btn">Áp dụng</button></div>
                </form>
                @push('scripts')
                <script>
                (() => {
                    const type = document.querySelector('select[name="type"]'), days = document.getElementById('sanction-days');
                    const sync = () => { days.hidden = ! ['mute', 'temporary_ban'].includes(type.value); };
                    type.addEventListener('change', sync); sync();
                })();
                </script>
                @endpush
            </section>
            @endcan

            @can(\App\Authorization\Permissions::MANAGE_USER, $user)
            @php $deletion = app(\App\Accounts\AccountLifecycle::class)->stateOf($user); @endphp
            <section><h2>Xóa tài khoản</h2>
                @if($deletion)
                    <p>{{ $deletion['state'] === 'purging' ? 'Tài khoản đang được xóa vĩnh viễn, không thể khôi phục.' : 'Đã lên lịch xóa ('.($deletion['origin'] === 'admin' ? 'quản trị viên yêu cầu' : 'chủ tài khoản yêu cầu').'). Xóa vĩnh viễn sau '.$deletion['purge_after']->timezone('Asia/Ho_Chi_Minh')->format('H:i, d/m/Y').'.' }}</p>
                    @if($deletion['state'] === 'pending' && $deletion['origin'] === 'admin')
                    <form action="{{ route('admin.users.recover', $user) }}" method="POST">@csrf<button class="ad-btn">Khôi phục</button></form>
                    @endif
                @else
                    <p class="ad-mut">Khóa ngay, xóa vĩnh viễn sau {{ \App\Accounts\AccountLifecycle::recoveryDays() }} ngày.</p>
                    <form action="{{ route('admin.users.destroy', $user) }}" method="POST" onsubmit="vfConfirmForm(event, this, @js('Tài khoản '.$user->name.' sẽ bị khóa ngay và xóa vĩnh viễn sau '.\App\Accounts\AccountLifecycle::recoveryDays().' ngày. Trong thời gian đó chỉ quản trị viên khôi phục được.'))">@csrf @method('DELETE')<button class="ad-btn">Lên lịch xóa</button></form>
                @endif
            </section>
            @endcan
        </aside>
    </div>
</x-admin-layout>
