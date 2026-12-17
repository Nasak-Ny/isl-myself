<?php

return [
    'uploads_enabled' => (bool) env('PROGRESS_PHOTO_UPLOADS_ENABLED', env('APP_ENV', 'production') === 'local'),
    'max_photos' => (int) env('PROGRESS_PHOTO_MAX_COUNT', 300),
    'max_bytes' => (int) env('PROGRESS_PHOTO_MAX_BYTES', 250 * 1024 * 1024),
];
