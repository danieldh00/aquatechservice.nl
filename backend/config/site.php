<?php

return [

    // The captured copy of the old site, the content source until the database takes over.
    'captured_path' => env('SITE_CAPTURED_PATH', dirname(base_path())),

    // Tracking of the old site. Empty means off, so only production measures visitors.
    'google_analytics_id' => env('GOOGLE_ANALYTICS_ID'),
    'leadinfo_id' => env('LEADINFO_ID'),

];
