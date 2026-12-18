<?php

return [
    'checkout' => [
        'stay' => '{1} :apartment · 1 night|[2,*] :apartment · :count nights',
        'free' => 'Free (:label)',
        'discounted' => ':label: − :amount',
        'description' => ':dates · booking :reference',
        'notice' => 'Your card is only authorised: the host confirms your booking within 24 hours at most, before your arrival, and the amount is charged only once accepted. Without confirmation, the authorisation is cancelled at no cost.',
    ],
    'errors' => [
        'unavailable' => 'Payment is temporarily unavailable. Please try again in a few minutes.',
    ],
];
