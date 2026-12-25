<?php

return [
    // How long a technician has to answer an offer.
    'offer_minutes' => (int) env('OFFER_MINUTES', 30),

    // Who is told when nobody is left to ask.
    'office_email' => env('OFFICE_EMAIL', 'office@example.test'),
];
