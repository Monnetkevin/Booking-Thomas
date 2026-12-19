<x-mail::message :reason="$reason">
# {{ __('deposit.link.title') }}

{{ __('deposit.link.intro', ['name' => $guestName, 'reference' => $reference, 'amount' => $requested]) }}

<x-mail::panel>
**{{ $apartment }}**<br>
{{ $dates }}
</x-mail::panel>

**{{ __('deposit.mail.reason') }}**

{{ $chargeReason }}

<x-mail::button :url="$url">
{{ __('deposit.link.button', ['amount' => $requested]) }}
</x-mail::button>

{{ __('deposit.link.expiry', ['until' => $until]) }}

{{ __('deposit.link.dispute') }}
</x-mail::message>
