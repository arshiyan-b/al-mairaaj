<?php

return [
    // Class dates and times are entered in this time zone.
    'timezone' => env('CLASS_TIMEZONE', 'Asia/Karachi'),

    // Largest recording, in bytes (4 GB).
    'max_bytes' => 4 * 1024 ** 3,

    // Always leave this much disk space free on the server (3 GB).
    'keep_free_bytes' => 3 * 1024 ** 3,

    // Files are sent in pieces of at most this size. It is lowered
    // automatically if PHP or the web server accepts less.
    'chunk_bytes' => 4 * 1024 ** 2,
];
