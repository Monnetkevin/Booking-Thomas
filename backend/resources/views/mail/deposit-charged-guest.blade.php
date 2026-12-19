<x-mail::message :reason="$reason">
# {{ __('deposit.mail.title') }}

{{ __('deposit.mail.intro', ['name' => $guestName, 'reference' => $reference, 'amount' => $charged, 'deposit' => $deposit]) }}

<x-mail::panel>
**{{ $apartment }}**<br>
{{ $dates }}
</x-mail::panel>

@if ($chargeReason)
**{{ __('deposit.mail.reason') }}**

{{ $chargeReason }}
@endif

{{ __('deposit.mail.dispute') }}
</x-mail::message>
