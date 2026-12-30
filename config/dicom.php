<?php

return [
    /*
    |--------------------------------------------------------------------------
    | PACS FreedomNano (dcm4chee) - Q/R SCP untuk C-MOVE
    |--------------------------------------------------------------------------
    */
    'host' => env('DICOM_PACS_HOST', '192.168.10.61'),
    'port' => (int) env('DICOM_PACS_PORT', 11112),
    'called_aet' => env('DICOM_PACS_AET', 'FREEDOM'),
    'calling_aet' => env('DICOM_CALLING_AET', 'FREEDOM'),
    'move_destination_aet' => env('DICOM_MOVE_DESTINATION_AET', 'DCMROUTER'),
    'timeout' => (int) env('DICOM_MOVE_TIMEOUT', 120),

    /*
    |--------------------------------------------------------------------------
    | API FreedomNano untuk mencari StudyInstanceUID berdasarkan Accession No
    |--------------------------------------------------------------------------
    */
    'api_url' => env('URL_APIPACS', 'http://192.168.10.62:8000'),
    'api_timeout' => (int) env('DICOM_API_TIMEOUT', 15),

    /*
    |--------------------------------------------------------------------------
    | Mode pengiriman
    | false = proses langsung saat request (hasil tampil segera)
    | true  = kirim lewat queue worker (php artisan queue:work)
    |--------------------------------------------------------------------------
    */
    'queue' => (bool) env('DICOM_FORWARD_QUEUE', true),

    // Queue khusus DICOM agar tidak bercampur dengan job lain (hanya dipakai jika 'queue' = true)
    'queue_name' => env('DICOM_QUEUE_NAME', 'dicom'),

    /*
    |--------------------------------------------------------------------------
    | Pengiriman otomatis
    | Aktif saat log radiologi (response_radiologi_satu_sehats) sudah memiliki
    | service_request_id dan studi ditemukan di PACS.
    |--------------------------------------------------------------------------
    */
    'auto_forward' => (bool) env('DICOM_AUTO_FORWARD', true),
    'auto_retry_minutes' => (int) env('DICOM_AUTO_RETRY_MINUTES', 10),
    'auto_lookback_days' => (int) env('DICOM_AUTO_LOOKBACK_DAYS', 7),
    'auto_batch_limit' => (int) env('DICOM_AUTO_BATCH_LIMIT', 100),
];
