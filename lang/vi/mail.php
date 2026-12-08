<?php

return [
    'tagline' => 'Tin tức Việt Nam, gọn và đáng tin.',
    'why_received' => 'Bạn nhận được email này vì có hoạt động liên quan đến tài khoản VietFeed của bạn. Nếu không phải bạn, hãy bỏ qua email này.',

    'verify' => [
        'subject' => 'Xác minh email VietFeed của bạn',
        'greeting' => 'Xin chào :name!',
        'intro' => 'Cảm ơn bạn đã tham gia VietFeed. Hãy xác minh địa chỉ email để hoàn tất việc tạo tài khoản.',
        'action' => 'Xác minh email',
        'outro' => 'Nếu bạn không tạo tài khoản VietFeed, bạn không cần làm gì thêm.',
    ],

    'email_changed' => [
        'subject' => 'Email tài khoản VietFeed đã thay đổi',
        'intro' => 'Email đăng nhập của tài khoản VietFeed vừa được đổi sang địa chỉ khác.',
        'outro' => 'Nếu bạn không yêu cầu thay đổi này, hãy liên hệ bộ phận hỗ trợ VietFeed.',
    ],

    'email_change_new' => [
        'subject' => ':code là mã xác nhận đổi email VietFeed',
        'title' => 'Mã xác nhận email mới',
        'intro' => 'Mã xác nhận gồm 6 số cho địa chỉ email mới của bạn là :code',
        'instructions' => 'Nhập mã này trên trang tài khoản VietFeed để hoàn tất việc đổi email.',
        'expiry' => 'Mã có hiệu lực trong :minutes phút và chỉ dùng được một lần.',
        'ignore' => 'Nếu bạn không yêu cầu đổi email, hãy bỏ qua email này — địa chỉ email hiện tại của bạn vẫn giữ nguyên. Đừng chia sẻ mã với bất kỳ ai.',
    ],

    'email_change_old' => [
        'subject' => ':code là mã xác nhận đổi email VietFeed',
        'title' => 'Xác nhận yêu cầu đổi email',
        'intro' => 'Mã xác nhận gồm 6 số để xác thực yêu cầu đổi email của bạn là :code',
        'instructions' => 'Nhập mã này trên trang tài khoản VietFeed cùng với địa chỉ email mới bạn muốn sử dụng.',
        'expiry' => 'Mã có hiệu lực trong :minutes phút và chỉ dùng được một lần.',
        'ignore' => 'Nếu bạn không yêu cầu đổi email, hãy bỏ qua email này — tài khoản của bạn vẫn an toàn. Đừng chia sẻ mã với bất kỳ ai.',
    ],

    'password_reset' => [
        'subject' => ':code là mã đặt lại mật khẩu VietFeed',
        'title' => 'Mã đặt lại mật khẩu',
        'intro' => 'Mã đặt lại mật khẩu của bạn là :code',
        'instructions' => 'Nhập mã này trên trang đặt lại mật khẩu VietFeed cùng với mật khẩu mới.',
        'expiry' => 'Mã có hiệu lực trong :minutes phút và chỉ dùng được một lần.',
        'ignore' => 'Nếu bạn không yêu cầu đặt lại mật khẩu, hãy bỏ qua email này — mật khẩu của bạn vẫn giữ nguyên. Đừng chia sẻ mã với bất kỳ ai.',
    ],
];
