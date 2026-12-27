<?php

declare(strict_types=1);

return [
    /*
     | The tenant every request runs as until authentication lands. Server-side
     | only — never influenced by the request payload.
     */
    'default_tenant' => env('CADENCE_DEFAULT_TENANT', 'tenant-thomas'),

    /*
     | Trailfinder — regions the nightly race sync covers (DATAtourisme region
     | codes: bre = Bretagne, idf = Île-de-France…) and when it runs (server time).
     | Searching works everywhere; only the sync is limited to these zones.
     */
    'trailfinder' => [
        'zones' => array_values(array_filter(explode(',', (string) env('TRAILFINDER_ZONES', 'bre,idf')))),
        'sync_at' => env('TRAILFINDER_SYNC_AT', '03:30'),
        // Pause between two requests to a same site (politeness), in milliseconds.
        'pause_ms' => (int) env('TRAILFINDER_PAUSE_MS', 1000),
        // Races found on Finishers then read on their official site, at most this many per night.
        'discoveries_per_night' => (int) env('TRAILFINDER_DISCOVERIES_PER_NIGHT', 40),
        // Who may press "Synchroniser maintenant" (comma-separated e-mails). The catalogue is shared by every account.
        'admins' => array_values(array_filter(array_map(static fn (string $e): string => mb_strtolower(trim($e)), explode(',', (string) env('TRAILFINDER_ADMINS', ''))))),
    ],
];
