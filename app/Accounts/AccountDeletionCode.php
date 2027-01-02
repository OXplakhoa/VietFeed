<?php

namespace App\Accounts;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

/**
 * Six-digit account deletion code. Sent synchronously on purpose: a queued notification would store the plaintext
 * code in the queue payload, and the code must exist only in the mail.
 */
class AccountDeletionCode extends Notification
{
    public function __construct(#[SensitiveParameter] public readonly string $code, public readonly int $minutes) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__(':code là mã xác nhận xóa tài khoản VietFeed', ['code' => $this->code]))
            ->line(__('Mã xác nhận xóa tài khoản của bạn là :code', ['code' => $this->code]))
            ->line(__('Mã có hiệu lực trong :minutes phút và chỉ dùng được một lần.', ['minutes' => $this->minutes]))
            ->line(__('Nếu bạn không yêu cầu xóa tài khoản, hãy bỏ qua email này. Đừng chia sẻ mã với bất kỳ ai.'));
    }
}
