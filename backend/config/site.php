<?php

return [
    // The addresses of the real site.
    'hosts' => ['aquatechservice.nl', 'www.aquatechservice.nl'],

    // Folder that the server shares with the app for updates (ops/compose.update.yaml). Empty: no updates from the admin.
    'update_path' => env('SITE_UPDATE_PATH', ''),
];
