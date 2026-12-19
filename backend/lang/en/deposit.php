<?php

return [
    'title' => 'Security deposit',
    'notice' => 'Security deposit of :amount: nothing is charged or held. Your card, saved by Stripe, is only charged in case of damage, for this amount at most and up to :days days after your departure.',
    'errors' => [
        'not_accepted' => 'Please accept the security deposit to book.',
        'changed' => 'The security deposit has just changed (:amount): please accept it again to book.',
    ],
];
