<?php

return [
    'url_base' => env('QUOTATION_VERIFICATION_URL_BASE', 'https://erp.alektraepc.com/verify/quotation'),
    'pdf_disk' => env('QUOTATION_PDF_DISK', 'local'),
    'pdf_directory' => env('QUOTATION_PDF_DIRECTORY', 'quotations'),
    'rate_limit_per_minute' => (int) env('QUOTATION_VERIFY_RATE_LIMIT', 30),
    'token_bytes' => (int) env('QUOTATION_VERIFY_TOKEN_BYTES', 32),
    'allow_superseded_pdf_download' => filter_var(
        env('QUOTATION_ALLOW_SUPERSEDED_PDF', true),
        FILTER_VALIDATE_BOOLEAN
    ),
    'orphan_min_age_hours' => (int) env('QUOTATION_ORPHAN_PDF_MIN_AGE_HOURS', 24),
    'log_pdf_timings' => filter_var(env('LOG_PDF_TIMINGS', false), FILTER_VALIDATE_BOOLEAN),
];
