<?php

return [
    'attempt_retention_days' => (int) env('STUDIO_ATTEMPT_RETENTION_DAYS', 7),
    'outbox_retention_days' => (int) env('STUDIO_OUTBOX_RETENTION_DAYS', 7),
    'disk_warning_bytes' => (int) env('STUDIO_DISK_WARNING_BYTES', 2147483648),
    'profiles_root' => env('STUDIO_PROFILES_ROOT', '/studio-profiles'),
    'storage_root' => env('STUDIO_STORAGE_ROOT', storage_path('app/studio')),
    'comfy_studio_input' => env('STUDIO_COMFY_INPUT'),
    'comfy_studio_output' => env('STUDIO_COMFY_OUTPUT'),
    'owner_id' => '00000000-0000-4000-8000-000000000001',
    'worker_token' => env('INTERNAL_API_TOKEN'),
    'ticket_secret' => env('REALTIME_TICKET_SECRET'),
    'event_token' => env('REALTIME_EVENT_TOKEN'),
    'realtime_url' => env('REALTIME_URL', 'http://pcl-realtime:3001'),
];
