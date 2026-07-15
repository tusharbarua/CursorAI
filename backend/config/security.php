<?php

return [
    'document_signed_url_minutes' => (int) env('DOCUMENT_SIGNED_URL_MINUTES', 15),
    'bundle_signed_url_hours' => (int) env('DOCUMENT_BUNDLE_URL_HOURS', 24),
    'default_storage_quota_bytes' => (int) env('ORG_STORAGE_QUOTA_BYTES', 10737418240),
    'failed_login_alert_threshold' => (int) env('FAILED_LOGIN_ALERT_THRESHOLD', 5),
    'failed_login_window_minutes' => (int) env('FAILED_LOGIN_WINDOW_MINUTES', 15),
    'dashboard_cache_ttl' => (int) env('DASHBOARD_CACHE_TTL', 300),
    'coa_cache_ttl' => (int) env('COA_CACHE_TTL', 3600),
    'inventory_summary_cache_ttl' => (int) env('INVENTORY_SUMMARY_CACHE_TTL', 300),
    'pdf_cache_ttl' => (int) env('PDF_CACHE_TTL', 3600),
    'automated_backups_enabled' => (bool) env('AUTOMATED_BACKUPS_ENABLED', false),
];
