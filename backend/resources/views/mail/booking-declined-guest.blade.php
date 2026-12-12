<x-mail::message :reason="$reason">
# {{ __('mail.booking_declined.title') }}

{{ __('mail.booking_declined.intro', ['name' => $guestName]) }}

<x-mail::stay
    :title="$summary['apartment']"
    :subtitle="__('mail.booking.reference', ['reference' => $summary['reference']])"
    :rows="[
        [__('mail.booking.arrival'), $summary['arrival']],
        [__('mail.booking.departure'), $summary['departure']],
    ]"
    :total="[__('mail.booking_declined.total_released'), $summary['total']]"
/>

{{ __('mail.booking_declined.released') }}

{{ __('mail.booking_declined.questions') }}
</x-mail::message>
