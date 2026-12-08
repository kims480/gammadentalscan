<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
// use Spatie\Permission\Contracts\Permission;
use Spatie\Permission\Models\Permission;
// use Spatie\Permission\Contracts\Role;
use Spatie\Permission\Models\Role;

// Route::get('/', function () {
//     return view('welcome');
// });

Route::get('/', 'Myweb\\HomeController@index')->name('web_Home');
Route::get('/google', 'Myweb\\HomeController@google')->name('gdrive');
Route::get('/googleDrive', 'Myweb\\HomeController@googleDrive')->name('googleDrive');
// Route::get('/app', 'AppController@index')->name('App_Main'); //middleware('auth')->
// Route::get('/app/signin', 'AppController@index')->name('App_Home');
// Route::get('/app/register', 'AppController@index')->name('App_Register');;
Route::get('/home', 'Myweb\\HomeController@index')->name('web_Home');
Route::get('/new-scan', 'Myweb\\HomeController@newscan')->name('dental.scan');
Route::get('/testmail', 'Myweb\\HomeController@testmail')->name('dental.scan');


//create role and its related permissions
Route::get('/create-role/{name?}/{guard?}', function ($name = null, $guard = 'web') {

    if (!$name) {
        return response()->json(['Error' => '<b>nothing to Create please pass role name after / url</b>'], 401);
    }
    $name = strtoupper($name);
    $role = '';
    if ($name == 'ADMIN' || $name == 'DEVELOPER') {

        if ($name == 'ADMIN' && Role::where([['name', '=', 'ADMIN'], ['guard_name', '=', $guard]])->count() == 0)
            $role = Role::create(['name' => 'ADMIN', 'guard_name' => $guard]);
        if ($name == 'DEVELOPER' && Role::where([['name', '=', 'DEVELOPER'], ['guard_name', '=', $guard]])->count() == 0)
            $role = Role::create(['name' => $name, 'guard_name' => $guard]);

        return response()->json(['Role' => $role], 201);
    };
    if ($name == 'USERS') {
        if (Role::where([['name', '=', 'ADMIN'], ['guard_name', '=', $guard]])->count() == 0)
            $role = Role::create(['name' => 'ADMIN', 'guard_name' => $guard]);
        // return response()->json(['Error'=>'ADMIN ROLE Must be intiated to create Users permissions'],401);
    } else {

        $role = Role::create(['name' => $name, 'guard_name' => $guard]);
    }
    // Permission::whereIn('name',['READ_'.$name,'ADD_'.$name,'DELETE_'.$name,'UPDATE_'.$name])->delete();
    $permissions = [
        'ReadUsers' => Permission::create(['name' => 'READ_' . $name, 'guard_name' => $guard]),
        'AddUsers' => Permission::create(['name' => 'ADD_' . $name, 'guard_name' => $guard]),
        'UpdateUsers' => Permission::create(['name' => 'UPDATE_' . $name, 'guard_name' => $guard]),
        'DeleteUsers' => Permission::create(['name' => 'DELETE_' . $name, 'guard_name' => $guard]),
    ];
    $role->syncPermissions($permissions);
    return response()->json(['Role' => $role, 'Permissions' => $permissions], 201);
});


// Assign Role and permissions to user
Route::get('/assign-role/{role}/{guard?}', function ($role, $guard = 'web') {

    $role = strtoupper($role);
    if ($role == 'ADMIN' || $role == 'SUPER_ADMIN' || $role == 'DEVELOPPER') {
        Auth::user()->assignRole($role);
        return Auth::user();
    };
    Auth::user()->assignRole(($role == 'USERS') ? 'ADMIN' : $role);
    Auth::user()->givePermissionTo('READ_' . $role);
    Auth::user()->givePermissionTo('UPDATE_' . $role);
    Auth::user()->givePermissionTo('ADD_' . $role);
    Auth::user()->givePermissionTo('DELETE_' . $role);

    return Auth::user();
});

Auth::routes();

// Route::middleware('auth:sanctum')->get('/app/{any?}', 'AppController@index')->where('any', '^(?!api\/)[\/\w\.\,-]*'); //middleware('auth')->

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});
//  ->where('any','.*');
//  ->where('any', '^(?!api\/)[\/\w\.\,-]*')

// ---- SEO / AI discovery files (generated so they always carry the live domain) ----
Route::get('/robots.txt', function () {
    $u = rtrim(url('/'), '/');
    $ai = ['GPTBot', 'ChatGPT-User', 'OAI-SearchBot', 'ClaudeBot', 'Claude-User', 'Claude-SearchBot', 'anthropic-ai', 'PerplexityBot', 'Perplexity-User', 'Google-Extended', 'Applebot-Extended', 'CCBot', 'Bingbot'];
    $body = "User-agent: *\nAllow: /\nDisallow: /dashboard\nDisallow: /api/\nDisallow: /storage/\n\n";
    foreach ($ai as $bot) {
        $body .= "User-agent: {$bot}\nAllow: /\nDisallow: /dashboard\nDisallow: /api/\n\n";
    }
    $body .= "Sitemap: {$u}/sitemap.xml\n";
    return response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
});
Route::get('/sitemap.xml', function () {
    $u = rtrim(url('/'), '/');
    $mod = date('Y-m-d', @filemtime(resource_path('views/home.blade.php')) ?: time());
    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
        . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n"
        . "  <url><loc>{$u}/</loc><lastmod>{$mod}</lastmod><changefreq>monthly</changefreq><priority>1.0</priority></url>\n"
        . '</urlset>' . "\n";
    return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
});
Route::get('/llms.txt', function () {
    $u = rtrim(url('/'), '/');
    $t = <<<TXT
# Gamma Dental Radiology Center (Gamma Dental Scan)

> Dental and maxillofacial radiology center serving dentists in Egypt and the Middle East. Dentists request scans through an online portal, follow each request's status, and receive results online.

## What we do
- Digital 2D imaging: panoramic, lateral/frontal cephalometric, cephalometric analysis, Water's view, hand-wrist
- 3D CBCT (cone-beam CT) imaging for impacted teeth, endodontic and treatment assessment, lesions, orthodontics
- 3D printing of models and surgical guides from scan data
- Implant planning and guided surgery support
- TMJ (temporomandibular joint) imaging
- Clinical photography (intra-oral and extra-oral)

## How it works
1. A dentist registers a doctor account on the portal.
2. They submit a request: patient details, purpose, scans required.
3. The center performs and processes the scan.
4. Results are delivered online as a cloud link, plus soft or hard copy on request. Request status is visible in the dashboard.

## Who it is for
Dentists and doctors with a registered account. Patient data stays inside the doctor's account and is handled only by the center's administration team.

## Links
- Website: {$u}/
- Doctor portal sign-in: {$u}/dashboard/signin
- Doctor registration: {$u}/dashboard/register

Languages: English, Arabic.
TXT;
    return response($t, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
});

// OHIF Viewer (static app installed in public/ohif, see docs/OHIF.md): serve its index for client-side routes.
Route::get('/ohif/{any?}', function () {
    $index = public_path('ohif/index.html');
    abort_unless(is_file($index), 404);
    return response()->file($index, ['Content-Type' => 'text/html; charset=UTF-8']);
})->where('any', '^(?!.*\.[A-Za-z0-9]+$).*');

// Signed, short-lived manifest that OHIF reads (opened from the dashboard's "View in OHIF").
Route::get('/dicom/manifest/{requestId}', 'Api\DicomController@manifest')->middleware('signed')->name('dicom.manifest');

// "Storage on the hosting server": signed, expiring URLs only (no session, CSRF or rate limit - the
// signature is the permission, and a DICOM study is hundreds of requests).
Route::match(['GET', 'HEAD', 'PUT', 'DELETE', 'OPTIONS'], '/files-gateway', function (\Illuminate\Http\Request $request) {
    [$status, $headers, $body] = \App\Services\ScanFileStorage::gateway()
        ->handle($request->getRealMethod(), $request->query(), $request->header('Range'), $request->header('Origin'));
    return $body instanceof \Closure ? response()->stream($body, $status, $headers) : response((string) $body, $status, $headers);
})->withoutMiddleware('web');

// The page a recipient of shared result files opens (signed, expiring).
Route::get('/shared/results/{requestId}', 'Api\ResultShareController@page')->middleware('signed')->name('results.shared');
Route::post('/shared/results/{requestId}', 'Api\\ResultShareController@rate')->middleware('signed')->withoutMiddleware('web')->name('results.rate');
// Waiting-room screen (token numbers only), opened from Patient queue with a signed link.
Route::get('/queue/display', 'Api\\QueueController@display')->middleware('signed')->withoutMiddleware('web')->name('queue.display');
