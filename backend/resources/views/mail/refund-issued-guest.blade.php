<x-mail::message :reason="$reason">
# {{ __('mail.refund_issued.title') }}

{{ __('mail.refund_issued.intro', ['name' => $guestName, 'reference' => $reference, 'amount' => $amount]) }}

<x-mail::panel>
**{{ $apartment }}**<br>
{{ $dates }}
</x-mail::panel>

{{ $byCard ? __('mail.refund_issued.card') : __('mail.refund_issued.offline') }}

@if ($hostMessage)
**{{ __('mail.refund_issued.message') }}**

{{ $hostMessage }}
@endif

{{ __('mail.refund_issued.questions') }}
</x-mail::message>
