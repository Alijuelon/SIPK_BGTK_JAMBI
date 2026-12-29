<?php

return [
    'attendance' => [
        'qr_interval_seconds' => (int) env('LEARNING_QR_INTERVAL_SECONDS', 30),
        'open_before_minutes' => (int) env('LEARNING_QR_OPEN_BEFORE_MINUTES', 15),
        'open_after_minutes' => (int) env('LEARNING_QR_OPEN_AFTER_MINUTES', 15),
        'rate_limit_user_per_minute' => 10,
        'rate_limit_ip_per_minute' => 30,
    ],
    'materials' => [
        'allowed_mimes' => ['pdf', 'ppt', 'pptx', 'doc', 'docx'],
        'max_size_kb' => (int) env('LEARNING_MATERIAL_MAX_KB', 20480),
    ],
    'tasks' => [
        'allowed_mimes' => ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'zip'],
        'max_size_kb' => (int) env('LEARNING_TASK_MAX_KB', 20480),
    ],
    'rtl' => [
        'allowed_mimes' => ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx', 'xlsx'],
        'max_size_kb' => (int) env('LEARNING_RTL_MAX_KB', 10240),
        'max_files' => (int) env('LEARNING_RTL_MAX_FILES', 5),
    ],
    // Assumption: default configurable certificate number format (overridable via system_settings key 'certificate_number_format').
    'certificate_number_format' => env('CERTIFICATE_NUMBER_FORMAT', 'BGTK/{DOC_CODE}/{YEAR}/{ACTIVITY_ID}/{SEQ}'),
];
