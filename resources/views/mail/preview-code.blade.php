<x-mail::message>
# Mã xác nhận mẫu

Dùng mã dưới đây để xem trước khối mã một lần của VietFeed.

<x-mail::code :code="$code" />

Mã có hiệu lực trong 10 phút. Không chia sẻ mã này với bất kỳ ai.

Trân trọng,<br>
{{ config('app.name') }}
</x-mail::message>
