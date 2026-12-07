<x-mail::message>
@php($key = $purpose === 'old' ? 'mail.email_change_old' : 'mail.email_change_new')
# {{ __($key.'.title') }}

{{ __($key.'.intro', ['code' => $code]) }}

<x-mail::code :code="$code" />

{{ __($key.'.instructions') }}

{{ __($key.'.expiry', ['minutes' => $minutes]) }}

{{ __($key.'.ignore') }}

Trân trọng,<br>
{{ config('app.name') }}
</x-mail::message>
