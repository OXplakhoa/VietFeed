<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

/**
 * Six-digit email change code. Sent synchronously on purpose: a queued notification would store the plaintext
 * code in the queue payload, and the code must exist only in the mail.
 */
class EmailChangeCode extends Notification
{
    public function __construct(
        #[SensitiveParameter] public readonly string $code,
        public readonly int $minutes,
        public readonly string $purpose = 'new',
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $key = $this->purpose === 'old' ? 'mail.email_change_old' : 'mail.email_change_new';

        // Code and the word "mã" in the subject and first line help mail clients (Gmail) offer "copy code".
        return (new MailMessage)
            ->subject(__($key.'.subject', ['code' => $this->code]))
            ->markdown('mail.email-change-code', [
                'code' => $this->code,
                'minutes' => $this->minutes,
                'purpose' => $this->purpose,
            ]);
    }
}
