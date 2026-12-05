<x-mail::message>
# {{ __('mail.password_reset.title') }}

{{ __('mail.password_reset.intro', ['code' => $code]) }}

<x-mail::code :code="$code" />

{{ __('mail.password_reset.instructions') }}

{{ __('mail.password_reset.expiry', ['minutes' => $minutes]) }}

{{ __('mail.password_reset.ignore') }}

Trân trọng,<br>
{{ config('app.name') }}
</x-mail::message>
