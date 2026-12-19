<x-mail::message :reason="$reason">
# {{ $messageSubject }}

{{ $text }}

<x-mail::panel>
**{{ $apartment }}**<br>
{{ $dates }}
</x-mail::panel>

{{ __('mail.guest_message.reply') }}
</x-mail::message>
