<?php

return [
    // How long a technician has to answer an offer.
    'offer_minutes' => (int) env('OFFER_MINUTES', 30),

    // Who is told when nobody is left to ask.
    'office_email' => env('OFFICE_EMAIL', 'office@example.test'),

    // A new skill also needs a drawing in resources/views/components/tools.blade.php.
    'areas' => ['north', 'south'],
    'skills' => ['plumbing', 'electrics', 'painting'],

    // Lets every visitor look around, add made-up requests and answer for a technician.
    // Never switch this on with real data.
    'demo' => (bool) env('FAIRSHARE_DEMO', false),
];
