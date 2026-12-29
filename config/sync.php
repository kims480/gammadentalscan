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
    // clinic only: the branch this PC serves (its code, e.g. HEL). It receives and may change only that branch's work.
    'branch' => env('SYNC_BRANCH'),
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
        'max_attempts' => (int) env('SYNC_FILES_MAX_ATTEMPTS', 10), // automatic push retries (back-off 1, 2, 4... up to 30 min) before the file waits for a manual retry
    ],
    // Which branch a row belongs to, for a clinic that serves one branch: 'self' = its own branch_id, [fk, parent table] =
    // follows its request, 'transfer' = branch_transfers. Tables not listed are shared by every branch.
    'branch_scope' => [
        'scan_requests' => 'self',
        'queue_tokens' => 'self',
        'request_notes' => ['scan_request_id', 'scan_requests'],
        'scan_results' => ['request_id', 'scan_requests'],
        'scan_status' => ['scan_request_id', 'scan_requests'],
        'bills' => ['scan_request_id', 'scan_requests'],
        'payments' => ['scan_request_id', 'scan_requests'],
        'ratings' => ['request_id', 'scan_requests'],
        'points' => ['request_id', 'scan_requests'],
        'dicom_instances' => ['request_id', 'scan_requests'],
        'upload_jobs' => 'self',
        'branch_transfers' => 'transfer',
    ],
    'tables' => [
        'branches' => ['fks' => []],
        'users' => ['fks' => ['branch_id' => 'branches']],
        // their id is the PNT-/DCTR- ID itself and travels with the row; the online server settles clashes (ChangeApplier)
        'patients' => ['fks' => ['refered_by' => 'users']],
        'doctors' => ['fks' => ['user_id' => 'users']],
        'doctor_clinics' => ['fks' => ['doctor_id' => 'doctors']],
        'scan_categs' => ['fks' => []],
        'scans' => ['fks' => ['Categ_id' => 'scan_categs']],
        'scan_purposes' => ['fks' => []],
        'scan_requests' => ['fks' => ['refered_by' => 'users', 'patient_id' => 'patients', 'branch_id' => 'branches']],
        'request_notes' => ['fks' => ['scan_request_id' => 'scan_requests', 'user_id' => 'users']],
        // local: columns that stay on one side only. cloud_owned: where the file lives online - once a file is pushed
        // the online server decides these, so a later clinic edit of the same row cannot point it back at the clinic.
        'scan_results' => [
            'fks' => ['request_id' => 'scan_requests', 'uploaded_by' => 'users'],
            'local' => ['clinic_key', 'push_to_cloud', 'pushed_at', 'push_error', 'push_target'],
            'cloud_owned' => ['storage', 's3_key', 'size', 'file_id', 'folder_id'],
        ],
        // Upload monitor: one row per transfer, written on state changes only (live progress is in upload_progress, never synced)
        'upload_jobs' => ['fks' => ['scan_request_id' => 'scan_requests', 'scan_result_id' => 'scan_results', 'created_by' => 'users', 'branch_id' => 'branches']],
        'scan_status' => ['fks' => ['scan_request_id' => 'scan_requests', 'Action_by' => 'users']],
        'patient_documents' => ['fks' => ['patient_id' => 'patients', 'uploaded_by' => 'users']],
        'insurers' => ['fks' => []],
        'claims' => ['fks' => ['insurer_id' => 'insurers', 'created_by' => 'users']],
        'claim_payments' => ['fks' => ['claim_id' => 'claims', 'created_by' => 'users']],
        'bills' => ['fks' => ['branch_id' => 'branches', 'scan_request_id' => 'scan_requests', 'discount_by' => 'users', 'insurer_id' => 'insurers', 'claim_id' => 'claims']],
        'payments' => ['fks' => ['branch_id' => 'branches', 'scan_request_id' => 'scan_requests', 'created_by' => 'users', 'voided_by' => 'users']],
        'points' => ['fks' => ['user_id' => 'users', 'patient_id' => 'patients', 'request_id' => 'scan_requests', 'created_by' => 'users']],
        'queue_tokens' => ['fks' => ['patient_id' => 'patients', 'request_id' => 'scan_requests', 'created_by' => 'users', 'branch_id' => 'branches', 'radiologist_id' => 'users']],
        'branch_transfers' => ['fks' => ['scan_request_id' => 'scan_requests', 'queue_token_id' => 'queue_tokens', 'from_branch_id' => 'branches', 'to_branch_id' => 'branches', 'created_by' => 'users']],
        'ratings' => ['fks' => ['request_id' => 'scan_requests', 'user_id' => 'users', 'patient_id' => 'patients']],
        'services' => ['fks' => []],
        'service_packages' => ['fks' => ['created_by' => 'users']],
        'offers' => ['fks' => ['created_by' => 'users']],
        'rewards' => ['fks' => []],
        'dicom_instances' => ['fks' => ['request_id' => 'scan_requests', 'uploaded_by' => 'users']],
        'messages' => ['fks' => ['msg_from' => 'users', 'msg_to' => 'users']],
    ],
];
