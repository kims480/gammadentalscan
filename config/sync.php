<?php

/*
| Offline mode: the clinic PC runs this same app with its own database ("clinic") and syncs with the
| online server ("cloud"). Every change is recorded by MySQL triggers in sync_changes; rows are matched
| between the two sides by a permanent `uuid` column (auto numbers differ). Foreign keys travel as the
| parent's uuid. On conflict the clinic version wins.
|
| tables: listed in dependency order (parents first). fks: column => parent table.
*/
return [
    'enabled' => env('SYNC_ENABLED', false),
    'role' => env('SYNC_ROLE', 'cloud'),          // cloud | clinic
    'remote_url' => env('SYNC_REMOTE_URL'),       // clinic only: https://gamma-dental-scan.dandywaves.com
    'secret' => env('SYNC_SECRET'),               // shared by both sides, 32+ random characters
    'batch' => 300,
    // clinic only: where pushed files go. cloud = the online server's own storage (S3, hosting server...),
    // gdrive = Google Drive straight from the clinic PC with a service account (SYNC_GDRIVE_* below)
    'files' => [
        'target' => env('SYNC_FILES_TARGET', 'cloud'),
        'push_default' => env('SYNC_PUSH_DEFAULT', false),   // initial state of the toggle on new uploads
        'gdrive_credentials' => env('SYNC_GDRIVE_CREDENTIALS'), // path to the service-account JSON
        'gdrive_folder' => env('SYNC_GDRIVE_FOLDER'),
        'chunk' => 5 * 1024 * 1024,
    ],
    'tables' => [
        'users' => ['fks' => []],
        'patients' => ['fks' => ['refered_by' => 'users']],
        'doctors' => ['fks' => ['user_id' => 'users']],
        'doctor_clinics' => ['fks' => ['doctor_id' => 'doctors']],
        'scan_categs' => ['fks' => []],
        'scans' => ['fks' => ['Categ_id' => 'scan_categs']],
        'scan_purposes' => ['fks' => []],
        'scan_requests' => ['fks' => ['refered_by' => 'users', 'patient_id' => 'patients']],
        'request_notes' => ['fks' => ['scan_request_id' => 'scan_requests', 'user_id' => 'users']],
        // local: columns that stay on one side only. cloud_owned: where the file lives online - once a file is pushed
        // the online server decides these, so a later clinic edit of the same row cannot point it back at the clinic.
        'scan_results' => [
            'fks' => ['request_id' => 'scan_requests', 'uploaded_by' => 'users'],
            'local' => ['clinic_key', 'push_to_cloud', 'pushed_at', 'push_error'],
            'cloud_owned' => ['storage', 's3_key', 'size', 'file_id', 'folder_id'],
        ],
        'scan_status' => ['fks' => ['scan_request_id' => 'scan_requests', 'Action_by' => 'users']],
        'patient_documents' => ['fks' => ['patient_id' => 'patients', 'uploaded_by' => 'users']],
        'insurers' => ['fks' => []],
        'claims' => ['fks' => ['insurer_id' => 'insurers', 'created_by' => 'users']],
        'claim_payments' => ['fks' => ['claim_id' => 'claims', 'created_by' => 'users']],
        'bills' => ['fks' => ['scan_request_id' => 'scan_requests', 'discount_by' => 'users', 'insurer_id' => 'insurers', 'claim_id' => 'claims']],
        'payments' => ['fks' => ['scan_request_id' => 'scan_requests', 'created_by' => 'users', 'voided_by' => 'users']],
        'points' => ['fks' => ['user_id' => 'users', 'patient_id' => 'patients', 'request_id' => 'scan_requests', 'created_by' => 'users']],
        'queue_tokens' => ['fks' => ['patient_id' => 'patients', 'request_id' => 'scan_requests', 'created_by' => 'users']],
        'ratings' => ['fks' => ['request_id' => 'scan_requests', 'user_id' => 'users', 'patient_id' => 'patients']],
        'services' => ['fks' => []],
        'offers' => ['fks' => ['created_by' => 'users']],
        'rewards' => ['fks' => []],
        'dicom_instances' => ['fks' => ['request_id' => 'scan_requests', 'uploaded_by' => 'users']],
        'messages' => ['fks' => ['msg_from' => 'users', 'msg_to' => 'users']],
    ],
];
