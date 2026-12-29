<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/
// Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
//     return $request->user();
// });

Route::post('/register', ['App\\Http\\Controllers\\Api\\Auth\\RegisterController', 'register']);
Route::post('/login',   ['App\\Http\\Controllers\\Api\\Auth\\LoginController', 'login']);
Route::post('/forgot',   ['App\\Http\\Controllers\\Api\\PasswordController', 'forgot'])->middleware('throttle:password-reset');
Route::post('/reset',   ['App\\Http\\Controllers\\Api\\PasswordController', 'reset'])->middleware('throttle:password-reset');
// Route::post('/user',   ['App\\Http\\Controllers\\Api\\Auth\\LoginController','user']); // this not work without middleware
// Offline sync (cloud side): signed machine-to-machine calls from the clinic PC
Route::post('/sync/push', ['App\\Http\\Controllers\\Api\\SyncController', 'push']);
Route::get('/sync/pull', ['App\\Http\\Controllers\\Api\\SyncController', 'pull']);
Route::get('/sync/ping', ['App\\Http\\Controllers\\Api\\SyncController', 'ping']);
Route::post('/sync/files/presign', ['App\\Http\\Controllers\\Api\\SyncController', 'filePresign']);
Route::post('/sync/files/complete', ['App\\Http\\Controllers\\Api\\SyncController', 'fileComplete']);
Route::post('/sync/files/destinations', ['App\\Http\\Controllers\\Api\\SyncController', 'fileDestinations']);
Route::middleware('auth:sanctum')->group(function () {
    // ---- Dashboard (begin) ----
    Route::get('/dashboard', ['App\\Http\\Controllers\\Api\\DashboardController', 'index']);
    Route::get('/dashboard/requests', ['App\\Http\\Controllers\\Api\\DashboardController', 'rows']);
    // ---- Dashboard (end) ----
    Route::get('/user',   ['App\\Http\\Controllers\\Api\\Auth\\LoginController', 'user']); // this not work without middleware
    Route::post('/logout',   ['App\\Http\\Controllers\\Api\\Auth\\LoginController', 'logout']);
    Route::get('/get-users', 'Api\\UserController@getUsers');
    Route::get('/getUserRolesById/{id}', 'Api\\UserController@getUserRolesById');
    Route::get('/getUserPermissionsById/{id}', 'Api\\UserController@getUserPermissionsById');
    Route::get('/getAllPermissions', 'Api\\UserController@getAllPermissions');
    Route::get('/getAllRoles', 'Api\\UserController@getAllRoles');
    Route::get('/getAllRolesPremissions', 'Api\\UserController@getAllRolesPremissions');

    Route::post('/createWithRolesPremissions', 'Api\\UserController@createWithRolesPremissions');

    ///////////////////////////// Ptients ///////////////////////////////
    Route::post('/patient-list', 'Api\\PatientController@getPatientList')->name('patient.list');
    Route::get('/check-patient-mail/{email}', 'Api\\PatientController@checkPatientMail')->name('check.patient.mail');
    Route::get('/check-patient-phone/{phone}', 'Api\\PatientController@checkPatientPhone')->name('check.patient.phone');
    Route::post('/getPatientListOfDoctor', 'Api\\PatientController@getPatientListOfDoctor')->name('patient.list');
    Route::post('/doctors-patients-list', 'Api\\ScanRequestsController@getDoctorsPatientsList')->name('doctors.patients.list');
    Route::post('/dispatch-request', 'Api\\ScanRequestsController@dispatchRequest')->name('dispatch.request');
    Route::get('/scanrequest/{id}', 'Api\\ScanRequestsController@scanRequest')->name('scan.request.id');
    // notes (tied to the Process), payment method, feedback
    Route::get('/scanrequest/{id}/extras', 'Api\\RequestExtrasController@show')->name('request.extras');
    Route::post('/scanrequest/{id}/notes', 'Api\\RequestExtrasController@addNote')->name('request.notes.add');
    Route::delete('/scanrequest/{id}/notes/{noteId}', 'Api\\RequestExtrasController@deleteNote')->name('request.notes.delete');
    Route::put('/scanrequest/{id}/payment', 'Api\\RequestExtrasController@setPayment')->name('request.payment');
    Route::put('/scanrequest/{id}/feedback', 'Api\\RequestExtrasController@setFeedback')->name('request.feedback');
    Route::put('/accept-request/{id}','Api\\ScanRequestsController@updateRequestStatus')->name('accept.request.id');
    Route::post('/scanresult/{id}', 'Api\\ScanRequestsController@scanResult')->name('scan.result.id');

    // ---- Patient documents / profile (begin) ----
    Route::get('/patient/{id}/profile', 'Api\PatientDocumentController@profile')->where('id', '[A-Za-z]+-[0-9]+')->name('patient.profile');
    Route::get('/patient/{id}/documents', 'Api\PatientDocumentController@index')->where('id', '[A-Za-z]+-[0-9]+')->name('patient.documents.index');
    Route::post('/patient/{id}/documents', 'Api\PatientDocumentController@store')->where('id', '[A-Za-z]+-[0-9]+')->name('patient.documents.store');
    Route::delete('/patient-documents/{id}', 'Api\PatientDocumentController@destroy')->whereNumber('id')->name('patient.documents.destroy');
    Route::get('/patient-documents/{id}/file', 'Api\PatientDocumentController@file')->whereNumber('id')->name('patient.documents.file');
    // ---- Patient documents / profile (end) ----

    // ---- Profile + notifications (begin) ----
    Route::get('/profile', 'Api\\ProfileController@show')->name('profile.show');
    Route::put('/profile', 'Api\\ProfileController@update')->name('profile.update');
    Route::put('/profile/theme', 'Api\\ProfileController@theme')->name('profile.theme');
    Route::put('/profile/password', 'Api\\ProfileController@password')->name('profile.password');
    // POST, not DELETE: some hosts drop the body of a DELETE and the password travels in it
    Route::post('/profile/delete', 'Api\\ProfileController@destroy')->middleware('throttle:account-deletion')->name('profile.delete');
    Route::post('/notifications/mark-all-read', 'Api\\NotificationsController@markAllRead');
    Route::post('/notifications/bulk', 'Api\\NotificationsController@bulk');
    Route::post('/notifications/delete-read', 'Api\\NotificationsController@deleteRead');
    Route::get('/notifications/all', 'Api\\NotificationsController@all');
    // ---- Profile + notifications (end) ----

    // ---- Doctor profile (begin) ----
    Route::get('/doctors/{id}/profile', 'Api\\DoctorsController@profile')->where('id', '[A-Za-z]+-[0-9]+')->name('doctors.profile');
    // ---- Doctor profile (end) ----

    // ---- Scan file storage: Google Drive / S3 / hosting server / clinic file server (begin) ----
    Route::get('/storage-settings', 'Api\StorageSettingsController@show');
    Route::put('/storage-settings', 'Api\StorageSettingsController@update');
    Route::post('/storage-settings/test', 'Api\StorageSettingsController@test');
    // Amazon S3 keys typed in the dashboard (owners only)
    Route::get('/storage-settings/s3', 'Api\S3SettingsController@show');
    Route::put('/storage-settings/s3', 'Api\S3SettingsController@update');
    Route::delete('/storage-settings/s3', 'Api\S3SettingsController@destroy');
    Route::post('/storage-settings/s3/test', 'Api\S3SettingsController@test');
    Route::get('/sync/status', 'Api\\SyncStatusController@status');
    Route::post('/sync/run-now', 'Api\\SyncStatusController@run');
    Route::get('/clinic-files/mode', 'Api\\ClinicFilesController@mode');
    Route::put('/clinic-files/default', 'Api\\ClinicFilesController@setDefault');
    Route::put('/clinic-files/{id}/push', 'Api\\ClinicFilesController@toggle')->whereNumber('id');
    Route::get('/results/{id}/source', 'Api\\ScanResultsController@source')->where('id', '[0-9]+');
    Route::post('/results/{id}/copies', 'Api\\ScanResultsController@addCopy')->where('id', '[0-9]+');
    Route::post('/results/{id}/delete', 'Api\ScanResultsController@deleteFile')->where('id', '[0-9]+');
    Route::post('/results/upload/presign', 'Api\ScanResultsController@uploadPresign');
    Route::post('/results/upload/save', 'Api\ScanResultsController@uploadSave');
    // ---- Upload destinations + monitor ----
    Route::get('/uploads/destinations', 'Api\UploadsController@destinations');
    Route::get('/uploads/summary', 'Api\UploadsController@summary');
    Route::get('/uploads', 'Api\UploadsController@index');
    Route::post('/uploads', 'Api\UploadsController@store');
    Route::put('/uploads/{id}', 'Api\UploadsController@update')->whereNumber('id');
    Route::put('/uploads/{id}/progress', 'Api\UploadsController@progress')->whereNumber('id');
    Route::post('/uploads/{id}/retry', 'Api\UploadsController@retry')->whereNumber('id');
    Route::post('/uploads/{id}/cancel', 'Api\UploadsController@cancel')->whereNumber('id');
    Route::post('/uploads/{id}/push-now', 'Api\UploadsController@pushNow')->whereNumber('id');
    // file activity log and the Storage files page (what is kept where, and a check of the real storage)
    Route::get('/file-log', 'Api\FileLogController@index');
    Route::get('/file-log/events', 'Api\FileLogController@events');
    Route::get('/file-manager/tree', 'Api\FileManagerController@tree');
    Route::get('/file-manager/contents', 'Api\FileManagerController@contents');
    Route::get('/storage-files/summary', 'Api\StorageFilesController@summary');
    Route::get('/storage-files', 'Api\StorageFilesController@files');
    Route::post('/storage-files/check', 'Api\StorageFilesController@check');
    Route::post('/storage-files/clean-partials', 'Api\StorageFilesController@cleanPartials');
    Route::post('/storage-files/reorganize', 'Api\StorageFilesController@reorganize');
    // ---- Scan file storage (end) ----

    Route::get('/admin/users/{id}/insights', 'Api\UserInsightsController@show')->whereNumber('id');

    // ---- Billing ----
    Route::get('/billing/invoice-profile', 'Api\BillingController@profile');
    Route::put('/billing/invoice-profile', 'Api\BillingController@saveProfile');
    Route::put('/billing/{id}/terms', 'Api\BillingController@terms')->whereNumber('id');
    Route::get('/insurance', 'Api\InsuranceController@index');
    Route::post('/insurance', 'Api\InsuranceController@save');
    Route::put('/insurance/{id}', 'Api\InsuranceController@save')->whereNumber('id');
    Route::get('/insurance/{id}', 'Api\InsuranceController@show')->whereNumber('id');
    Route::post('/insurance/{id}/claims', 'Api\InsuranceController@createClaim')->whereNumber('id');
    Route::get('/claims/{id}', 'Api\InsuranceController@claim')->whereNumber('id');
    Route::put('/claims/{id}', 'Api\InsuranceController@updateClaim')->whereNumber('id');
    Route::delete('/claims/{id}', 'Api\InsuranceController@deleteClaim')->whereNumber('id');
    Route::post('/claims/{id}/payments', 'Api\InsuranceController@receive')->whereNumber('id');
    Route::delete('/claim-payments/{id}', 'Api\InsuranceController@voidReceipt')->whereNumber('id');
    Route::get('/billing', 'Api\BillingController@index');
    Route::get('/billing/{id}', 'Api\BillingController@show')->whereNumber('id');
    Route::post('/billing/{id}/payments', 'Api\BillingController@pay')->whereNumber('id');
    Route::delete('/billing/payments/{payment}', 'Api\BillingController@void')->whereNumber('payment');

    // ---- Admin > Settings ----
    Route::get('/app-settings', 'Api\AppSettingsController@show');
    Route::put('/app-settings', 'Api\AppSettingsController@update');

    // ---- Admin > Integrations and roles ----
    Route::get('/integrations', 'Api\IntegrationsController@show');
    Route::put('/integrations/{group}', 'Api\IntegrationsController@update');
    Route::post('/integrations/{group}/test', 'Api\IntegrationsController@test');
    Route::get('/admin/deleted-users', 'Api\DeletedUsersController@index');
    Route::post('/admin/deleted-users/{id}/restore', 'Api\DeletedUsersController@restore')->whereNumber('id');
    Route::get('/admin/roles', 'Api\RolesController@index');
    Route::put('/admin/roles/{role}/members', 'Api\RolesController@member');

    // ---- Content & growth: services, offers, points, ratings ----
    Route::get('/content/services', 'Api\ContentController@services');
    Route::post('/content/services', 'Api\ContentController@saveService');
    Route::put('/content/services/{id}', 'Api\ContentController@saveService');
    Route::delete('/content/services/{id}', 'Api\ContentController@deleteService');
    Route::put('/content/service-prices', 'Api\ContentController@savePrices');
    Route::put('/content/currency', 'Api\ContentController@saveCurrency');
    Route::get('/content/packages', 'Api\ContentController@packages');
    Route::post('/content/packages', 'Api\ContentController@savePackage');
    Route::put('/content/packages/{id}', 'Api\ContentController@savePackage')->whereNumber('id');
    Route::delete('/content/packages/{id}', 'Api\ContentController@deletePackage')->whereNumber('id');
    Route::get('/content/offers', 'Api\ContentController@offers');
    Route::post('/content/offers', 'Api\ContentController@saveOffer');
    Route::put('/content/offers/{id}', 'Api\ContentController@saveOffer');
    Route::delete('/content/offers/{id}', 'Api\ContentController@deleteOffer');
    Route::post('/content/offers/{id}/announce', 'Api\ContentController@announceOffer');
    Route::get('/loyalty', 'Api\LoyaltyController@overview');
    Route::get('/loyalty/mine', 'Api\LoyaltyController@mine');
    Route::put('/loyalty/rules', 'Api\LoyaltyController@saveRules');
    Route::post('/loyalty/points', 'Api\LoyaltyController@adjust');
    Route::post('/loyalty/rewards', 'Api\LoyaltyController@saveReward');
    Route::put('/loyalty/rewards/{id}', 'Api\LoyaltyController@saveReward');
    Route::delete('/loyalty/rewards/{id}', 'Api\LoyaltyController@deleteReward');
    Route::post('/loyalty/rewards/{id}/redeem', 'Api\LoyaltyController@redeem');
    Route::put('/loyalty/ratings/{id}', 'Api\LoyaltyController@publishRating');
    Route::match(['get', 'post'], '/loyalty/requests/{requestId}/rating', 'Api\LoyaltyController@rateRequest');

    // ---- Branches ----
    Route::get('/branches', 'Api\\BranchController@index');
    Route::post('/branches', 'Api\\BranchController@store');
    Route::get('/branches/staff', 'Api\\BranchController@staff');
    Route::put('/branches/staff/{id}', 'Api\\BranchController@setStaffBranch');
    Route::post('/branches/transfer', 'Api\\BranchController@transfer');
    Route::get('/branches/transfers/{requestId}', 'Api\\BranchController@transfers');
    Route::put('/branches/{id}', 'Api\\BranchController@update');

    // ---- Radiologist screen (room queue) ----
    Route::get('/radiologist/rooms', 'Api\\RadiologistController@rooms');
    Route::put('/radiologist/rooms', 'Api\\RadiologistController@setRooms');
    Route::get('/radiologist/board', 'Api\\RadiologistController@board');
    Route::get('/radiologist/tokens/{id}', 'Api\\RadiologistController@show')->whereNumber('id');
    Route::post('/radiologist/next', 'Api\\RadiologistController@next');
    Route::post('/radiologist/tokens/{id}/call', 'Api\\RadiologistController@callToken')->whereNumber('id');
    Route::post('/radiologist/tokens/{id}/start', 'Api\\RadiologistController@start')->whereNumber('id');
    Route::post('/radiologist/tokens/{id}/complete', 'Api\\RadiologistController@complete')->whereNumber('id');
    Route::post('/radiologist/tokens/{id}/skip', 'Api\\RadiologistController@skip')->whereNumber('id');
    Route::post('/radiologist/tokens/{id}/release', 'Api\\RadiologistController@release')->whereNumber('id');
    // ---- Reception queue (tokens) ----
    Route::get('/queue', 'Api\QueueController@index');
    Route::post('/queue', 'Api\QueueController@store');
    Route::post('/queue/next', 'Api\QueueController@next');
    Route::put('/queue/{id}', 'Api\QueueController@update');
    Route::put('/queue/{id}/status', 'Api\QueueController@status');
    Route::post('/queue/{id}/notify', 'Api\QueueController@notify');
    Route::delete('/queue/{id}', 'Api\QueueController@destroy');

    // ---- Request prices (permission "view prices") ----
    Route::get('/pricing/access', 'Api\PricingController@access');
    Route::post('/pricing/quote', 'Api\PricingController@quote');
    Route::get('/pricing/requests/{id}', 'Api\PricingController@show');
    Route::post('/pricing/requests/{id}', 'Api\PricingController@store');
    Route::delete('/pricing/requests/{id}', 'Api\PricingController@destroy');
    Route::put('/admin/roles/{role}/prices', 'Api\RolesController@prices');

    // ---- Share result files ----
    Route::get('/results/share-info', 'Api\ResultShareController@info');
    Route::post('/results/share', 'Api\ResultShareController@share');

    // ---- DICOM viewer (OHIF) (begin) ----
    Route::post('/dicom/presign', 'Api\DicomController@presign');
    Route::post('/dicom/register', 'Api\DicomController@register');
    Route::get('/dicom/studies', 'Api\DicomController@studies');
    Route::get('/dicom/viewer-url', 'Api\DicomController@viewerUrl');
    Route::delete('/dicom/studies', 'Api\DicomController@destroyStudy');
    // ---- DICOM viewer (OHIF) (end) ----
    // Doctors directory: these must be registered before the doctors resource ("me" would match {doctor}).
    Route::get('/doctors/me', 'Api\\DoctorsController@me')->name('doctors.me');
    Route::post('/doctors/import', 'Api\\DoctorsController@import')->name('doctors.import');

    Route::apiResources([

        'notifications' => 'Api\\NotificationsController',
        'messages' => 'Api\\MessagesController',
        'doctors' => 'Api\\DoctorsController',

        'patient' => 'Api\\PatientController',
        'categ' => 'Api\\CategController',
        'scans' => 'Api\\ScanController',
        'results' => 'Api\\ScanResultsController',
        'scanrequests' => 'Api\\ScanRequestsController',
        'services' => 'Api\\ServicesController',
        'softwares' => 'Api\\SoftwaresController',
        'webcontent' => 'Api\\WebContentController',
        'websetting' => 'Api\\WebSettingController',
        'purpose' => 'Api\\PurposeController',
        'users' => 'Api\\UserController',
    ]);
});
// Route::middleware('auth:api')->get('/user', function (Request $request) {
//     return $request->user();
// });
// Route::group([
//     //s'middleware' => 'auth:client',
//     'prefix' => 'auth'
// ], function ($router) {
//     // Route::post('login', 'AuthController@login');
//     Route::post('logout', 'AuthController@logout');
//     Route::post('refresh', 'AuthController@refresh');
//     Route::post('me', 'AuthController@me');
//     Route::post('register', 'Auth\RegisterController@register');
// });
// Route::group([
//     'middleware' => 'auth:api',
//     // 'prefix' => 'child'
// ], function ($router) {
//     Route::post('patients/{id}', 'DoctorsController@patients');
//     Route::post('doctors/{id}', 'UserController@doctors');
//     Route::post('getDoctorsForUser/{id}', 'UserController@getDoctorsForUser');
//     Route::post('getUsersWithDoctorRole', 'UserController@getUsersWithDoctorRole');
//     Route::post('getActiveUsersWithDoctorRole', 'UserController@getActiveUsersWithDoctorRole');
//     Route::post('getUserRoles', 'UserController@getUserRoles');
//     Route::post('getActiveusers', 'UserController@getActiveusers');
// });

// Route::post('signin', 'UserController@signin');
// Route::post('register', 'UserController@signup');
// Route::post('logout', 'UserController@logout');
// // Route::post('login', 'UserController@login');
// Route::post('user', 'UserController@user');
// Route::post('getusers', 'UserController@getusers');
// Route::apiResources([

//     'notifications' => 'NotificationsController',
//     'messages' => 'MessagesController',
//     'doctors' => 'DoctorsController',

//     'patient' => 'PatientController',
//     'categ' => 'CategController',
//     'scans' => 'ScanController',
//     'results' => 'ScanResultsController',
//     'requests' => 'ScanRequestsController',
//     'services' => 'ServicesController',
//     'softwares' => 'SoftwaresController',
//     'webcontent' => 'WebContentController',
//     'websetting' => 'WebSettingController',
//     'purpose' => 'PurposeController',
//     'users' => 'UserController',
// ]);
// Route::post('/sanctum/token', function (Request $request) {
//     $request->validate([
//         'email' => 'required|email',
//         'password' => 'required',
//         // 'device_name' => 'required',
//     ]);

//     $user = User::where('email', $request->email)->first();

//     if (! $user || ! Hash::check($request->password, $user->password)) {
//         throw ValidationException::withMessages([
//             'email' => ['The provided credentials are incorrect.'],
//         ]);
//     }

//     return $user->createToken($request->device_name)->plainTextToken;
// });
