<x-mail::message :reason="$reason">
# {{ __('mail.booking_request.title') }}

{{ __('mail.booking_request.intro', ['name' => $guestName, 'hours' => $hours]) }}

<x-mail::stay
    :title="$summary['apartment']"
    :subtitle="__('mail.booking.reference', ['reference' => $summary['reference']])"
    :rows="[
        [__('mail.booking.arrival'), $summary['arrival']],
        [__('mail.booking.departure'), $summary['departure']],
        [__('mail.booking.guests'), $summary['guests']],
        ...$summary['lines'],
    ]"
    :total="[__('mail.booking_request.total_authorized'), $summary['total']]"
/>

{{ __('mail.booking_request.next', ['hours' => $hours]) }}

<x-mail::button :url="$summary['tracking_url']">
{{ __('mail.booking.track') }}
</x-mail::button>

{{ __('mail.booking.questions') }}
</x-mail::message>
