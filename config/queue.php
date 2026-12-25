<?php

// What is not here comes from Laravel's defaults.
return [
    'default' => env('QUEUE_CONNECTION', 'database'),

    'connections' => [
        'database' => [
            'driver' => 'database',
            // The queue must stay in the same database as the offers, and jobs must not wait for
            // the commit: an offer and its jobs are then saved together, or not at all.
            'connection' => null,
            'table' => 'jobs',
            'queue' => 'default',
            'retry_after' => 90,
            'after_commit' => false,
        ],
    ],
];
