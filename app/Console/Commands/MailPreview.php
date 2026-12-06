<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\AccountEmailChanged;
use App\Notifications\PasswordResetCode;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\File;

#[Signature('mail:preview {name=all : verify | email-changed | password-reset | code | all} {--to=preview@vietfeed.test : Recipient email shown in the mail}')]
#[Description('Render transactional mails to storage/app/mail-previews/*.html (and .txt) for eyeballing')]
class MailPreview extends Command
{
    public function handle(): int
    {
        $mails = $this->mails((string) $this->option('to'));
        $name = (string) $this->argument('name');

        if ($name !== 'all' && ! isset($mails[$name])) {
            $this->error('Unknown mail "'.$name.'". Available: '.implode(', ', array_keys($mails)).', all');

            return self::FAILURE;
        }

        $dir = storage_path('app/mail-previews');
        File::ensureDirectoryExists($dir);

        foreach ($name === 'all' ? $mails : [$name => $mails[$name]] as $key => $factory) {
            /** @var MailMessage $message */
            $message = $factory();
            $view = $message->markdown ?? 'notifications::email';
            $markdown = app(Markdown::class);

            File::put("$dir/$key.html", (string) $markdown->render($view, $message->data()));
            File::put("$dir/$key.txt", (string) $markdown->renderText($view, $message->data()));
            $this->line("[$key] {$message->subject}");
            $this->info("  $dir/$key.html");
            $this->info("  $dir/$key.txt");
        }

        return self::SUCCESS;
    }

    /** @return array<string, \Closure(): MailMessage> */
    private function mails(string $to): array
    {
        $user = new User(['name' => 'Nguyễn Văn A', 'email' => $to]);
        $user->id = 'preview-user';

        return [
            'verify' => fn () => (new VerifyEmail)->toMail($user),
            'email-changed' => fn () => (new AccountEmailChanged)->toMail($user),
            'password-reset' => fn () => (new PasswordResetCode('482913', 10))->toMail($user),
            'code' => fn () => (new MailMessage)
                ->subject('Mã xác nhận mẫu')
                ->markdown('mail.preview-code', ['code' => '482913']),
        ];
    }
}
