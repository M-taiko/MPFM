<?php

return [
    // MPFM office access is deliberately independent of Well Testing / DSL viewer roles.
    'viewer_roles' => ['admin', 'mpfm_supervisor', 'job_officer', 'surveillance_supervisor', 'production_supervisor', 'head_office', 'hq_office', 'hq_supervisor'],

    // true  (default): an uploaded log is parsed immediately, during the upload request — no queue worker needed.
    // false: the parse is queued on the "imports" queue; run `php artisan queue:work --queue=imports,default`.
    'import_sync' => env('LOG_IMPORT_SYNC', true),
];
