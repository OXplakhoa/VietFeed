<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

/**
 * Six-digit password reset code. Sent synchronously on purpose: a queued notification would store the plaintext
 * code in the queue payload, and the code must exist only in the mail.
 */
class PasswordResetCode extends Notification
{
    public function __construct(#[SensitiveParameter] public readonly string $code, public readonly int $minutes) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        // Code and the word "mã" in the subject and first line help mail clients (Gmail) offer "copy code".
        return (new MailMessage)
            ->subject(__('mail.password_reset.subject', ['code' => $this->code]))
            ->markdown('mail.password-reset-code', ['code' => $this->code, 'minutes' => $this->minutes]);
    }
}
