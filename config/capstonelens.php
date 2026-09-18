<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Private proposal file storage
    |--------------------------------------------------------------------------
    |
    | Supporting documents and pitches are never served from the public disk.
    | Keep this as "local" until a private S3-compatible disk is configured.
    |
    */
    'private_disk' => env('CAPSTONELENS_PRIVATE_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Staged upload retention
    |--------------------------------------------------------------------------
    |
    | Similarity uploads are staged locally only long enough for a student to
    | complete the proposal form. The cleanup command uses this value by
    | default and is dry-run unless --force is passed.
    |
    */
    'staged_upload_retention_hours' => (int) env('CAPSTONELENS_STAGED_UPLOAD_RETENTION_HOURS', 24),

    /*
    |--------------------------------------------------------------------------
    | Protected manuscript viewer
    |--------------------------------------------------------------------------
    */
    'viewer_signed_url_minutes' => (int) env('CAPSTONELENS_VIEWER_SIGNED_URL_MINUTES', 10),
    'viewer_page_rate_limit' => (int) env('CAPSTONELENS_VIEWER_PAGE_RATE_LIMIT', 120),

    'integration_tests' => env('CAPSTONELENS_INTEGRATION_TESTS', false),
];
