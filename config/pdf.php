<?php

return [
    /*
    |--------------------------------------------------------------------------
    | PDF Upload Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for PDF file uploads and processing.
    |
    */

    // Maximum file size for PDF uploads in bytes (default 10MB)
    'max_upload_size' => env('PDF_MAX_UPLOAD_SIZE', 10485760),

    // Temporary storage path for uploaded PDFs
    'temp_storage_path' => env('PDF_TEMP_STORAGE_PATH', 'storage/app/public/uploads'),

    // Session expiry time in hours
    'session_expiry_hours' => env('PDF_SESSION_EXPIRY_HOURS', 24),

    // Allowed MIME types
    'allowed_mime_types' => [
        'application/pdf',
    ],

    // Page size for PDF rendering
    'default_page_size' => [
        'width' => 612,  // Letter size in points
        'height' => 792,
    ],

    // Canvas settings
    'canvas' => [
        'background_color' => '#ffffff',
        'border_color' => '#e5e7eb',
        'border_width' => 1,
    ],

    // Tool settings
    'tools' => [
        'text' => [
            'default_font' => 'Helvetica',
            'default_size' => 16,
            'default_color' => '#000000',
        ],
        'highlight' => [
            'default_color' => 'rgba(255, 255, 0, 0.3)',
            'default_stroke_width' => 20,
        ],
        'whiteout' => [
            'default_color' => '#ffffff',
        ],
        'signature' => [
            'default_color' => '#000000',
            'default_stroke_width' => 2,
            'smoothing' => true,
        ],
    ],
];