<?php

use App\Models\Activity;

/*
|--------------------------------------------------------------------------
| Archive Config (grafite/archive)
|--------------------------------------------------------------------------
*/

return [
    'disk' => env('ARCHIVE_DISK', env('FILESYSTEM_DISK', 'local')),

    'path' => env('ARCHIVE_PATH', 'archives'),

    /*
    | What `archive:run` exports by default, and the only models Admin > Archives
    | will show or restore. Each needs the Archiveable trait and an index on
    | (created_at, id).
    */
    'models' => [
        Activity::class,
    ],

    // Encrypted with APP_KEY: keep old keys in APP_PREVIOUS_KEYS or old archives can't be read.
    'encryption' => [
        'enabled' => true,
        'driver' => 'crypt',
    ],

    'query' => [
        'chunk_size' => 500,
        'date_column' => 'created_at',
        'scopes' => [],
        'allowed_scopes' => [],
        'relationships' => [],
    ],

    'fixtures' => [
        'path' => 'fixtures',
        'seeders' => false,
    ],
];
