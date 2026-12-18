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
| is assigned the "app" middleware group. Enjoy building your API!
|
*/

// PWA (Ph3): the service worker and manifest live under /dashboard so their scope covers the whole app
Route::get('/sw.js', 'PwaController@worker');
Route::get('/manifest.webmanifest', 'PwaController@manifest');

Route::get('/', 'AppController@index')->name('App_Home');
// Route::get('/app', 'AppController@index')->name('App_Main'); //middleware('auth')->
// Route::get('/signin', 'AppController@index')->name('App_Login');
// Route::get('/register', 'AppController@index')->name('App_Register');;



Route::get('/{any?}', 'AppController@index')->where('any', '.*$'); //middleware('auth')-> ^(?!api\/)[\/\w\.\,-]*
// Route::middleware('auth:sanctum')->get('/{any?}/{anya?}', 'AppController@index'); //middleware('auth')->
// Route::middleware('auth:sanctum')->get('/{any?}/{anya?}/{anyb?}', 'AppController@index'); //middleware('auth')->



Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

// Route::post('/register',['App\\Http\\Controllers\\Api\\Auth\\RegisterController','register']);
Route::post('/login',   ['App\\Http\\Controllers\\Api\\Auth\\LoginController', 'login']);
Route::post('/forgot',   ['App\\Http\\Controllers\\Api\\PasswordController', 'forgot']);
Route::post('/reset',   ['App\\Http\\Controllers\\Api\\PasswordController', 'reset']);
// Route::post('/user',   ['App\\Http\\Controllers\\Api\\Auth\\LoginController','user']); // this not work without middleware
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user',   ['App\\Http\\Controllers\\Api\\Auth\\LoginController', 'user']); // this not work without middleware
    Route::post('/logout',   ['App\\Http\\Controllers\\Api\\Auth\\LoginController', 'logout']);
    Route::get('/get-users', 'Api\\UserController@getUsers');
    Route::apiResources([

        'notifications' => 'Api\\NotificationsController',
        'messages' => 'Api\\MessagesController',
        'doctors' => 'Api\\DoctorsController',

        'patient' => 'Api\\PatientController',
        'categ' => 'Api\\CategController',
        'scans' => 'Api\\ScanController',
        'results' => 'Api\\ScanResultsController',
        'requests' => 'Api\\ScanRequestsController',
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
