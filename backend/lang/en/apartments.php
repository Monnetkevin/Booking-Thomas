<?php

return [
    'errors' => [
        'upcoming_stays' => 'This apartment has upcoming stays and cannot be deleted.',
        'upcoming_stays_unpublish' => 'This apartment has upcoming stays: it cannot go back to draft until they are over or cancelled.',
        'not_found' => 'This apartment does not exist or has been deleted.',
        'not_publishable' => 'This apartment cannot be published yet.',
        'too_many_photos' => 'An apartment can have at most :max photos.',
        'invalid_photo_order' => 'The order must list every photo of this apartment exactly once.',
        'amenity_in_use' => '{1} This amenity is ticked on one apartment: untick it before deleting it.|[2,*] This amenity is ticked on :count apartments: untick it before deleting it.',
    ],
    'missing' => [
        'description' => 'Add a French description.',
        'photos' => 'Add at least one photo.',
        'rates' => 'Add at least one upcoming rate period.',
    ],
];
