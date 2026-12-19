<?php

return [
    'title' => 'Security deposit',
    'notice' => 'Security deposit of :amount: nothing is charged or held. Your card, saved by Stripe, is only charged in case of damage, for this amount at most and up to :days days after your departure.',
    'refund_message' => 'This is the refund of a charge on your security deposit.',
    'mail' => [
        'subject' => 'Charge on your security deposit (:reference)',
        'title' => 'Your security deposit has been charged',
        'intro' => 'Hello :name, the host has charged :amount to the card saved for the security deposit of your booking :reference (deposit of :deposit at most).',
        'reason' => 'Reason:',
        'dispute' => 'Do you disagree, or have a question? Simply reply to this email: any amount wrongly charged is refunded to you.',
    ],
    'errors' => [
        'not_accepted' => 'Please accept the security deposit to book.',
        'changed' => 'The security deposit has just changed (:amount): please accept it again to book.',
    ],
];
