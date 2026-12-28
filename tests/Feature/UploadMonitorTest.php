<?php

namespace Tests\Feature;

use App\Models\ScanResults;
use App\Models\UploadJob;
use App\Models\User;
use App\Services\UploadJobs;
use App\Sync\FilePusher;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Upload destinations + the Upload monitor, on an in-memory SQLite database with only the tables these paths use
 * (the repo's MySQL migrations use triggers and cannot run on SQLite). The sync triggers themselves are covered by
 * the two-database scripts, not here. Nothing talks to Google Drive or S3: HTTP is faked.
 */
class UploadMonitorTest extends TestCase
{
    private $root;

    protected function setUp(): void
    {
        parent::setUp();
        config(['permission.testing' => true, 'permission.column_names.team_foreign_key' => 'team_id']);
        $this->schema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Cache::flush();
        $this->root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gds_files_' . uniqid();
        mkdir($this->root, 0777, true);
        config(['services.scan_files.root' => $this->root, 'app.key' => 'base64:' . base64_encode(str_repeat('k', 32))]);
        // main branch must be id 1 (BranchContext caches it for the process)
        DB::table('branches')->insert([
            ['id' => 1, 'name' => 'Main', 'code' => 'MAIN', 'is_main' => 1, 'active' => 1],
            ['id' => 2, 'name' => 'Second', 'code' => 'SEC', 'is_main' => 0, 'active' => 1],
        ]);
        foreach (['SUPER_ADMIN', 'DEVELOPER', 'ADMIN', 'RADIOLOGIST', 'DOCTOR'] as $r) {
            Role::create(['name' => $r, 'guard_name' => 'web']);
        }
    }

    protected function tearDown(): void
    {
        $this->rm($this->root);
        parent::tearDown();
    }

    private function rm($dir)
    {
        if (!is_dir($dir)) return;
        foreach (scandir($dir) as $f) {
            if ($f === '.' || $f === '..') continue;
            is_dir("$dir/$f") ? $this->rm("$dir/$f") : unlink("$dir/$f");
        }
        rmdir($dir);
    }

    private function schema(): void
    {
        $stub = base_path('vendor/spatie/laravel-permission/database/migrations/create_permission_tables.php.stub');
        (include $stub)->up();
        Schema::create('users', function ($t) {
            $t->bigIncrements('id');
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('password')->nullable();
            $t->string('phone')->nullable();
            $t->boolean('active')->default(1);
            $t->unsignedBigInteger('branch_id')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('branches', function ($t) {
            $t->bigIncrements('id');
            $t->string('name');
            $t->string('name_ar')->nullable();
            $t->string('code');
            $t->boolean('is_main')->default(0);
            $t->boolean('active')->default(1);
            $t->timestamps();
        });
        Schema::create('patients', function ($t) {
            $t->bigIncrements('id');
            $t->string('code', 16)->nullable();
            $t->string('name_ar')->nullable();
            $t->string('name_en')->nullable();
        });
        Schema::create('scan_requests', function ($t) {
            $t->bigIncrements('id');
            $t->unsignedBigInteger('patient_id')->nullable();
            $t->unsignedBigInteger('refered_by')->nullable();
            $t->unsignedBigInteger('branch_id')->nullable();
            $t->string('rq_num')->default('RQ-0');
            $t->integer('status')->default(0);
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('scan_results', function ($t) {
            $t->bigIncrements('id');
            $t->unsignedBigInteger('request_id')->nullable();
            $t->string('file_categ')->nullable();
            $t->string('folder_id')->nullable();
            $t->string('file_id')->nullable();
            $t->string('storage')->default('gdrive');
            $t->string('s3_key', 500)->nullable();
            $t->unsignedBigInteger('size')->nullable();
            $t->string('file_name')->nullable();
            $t->string('file_downloadLink')->nullable();
            $t->string('file_ext')->nullable();
            $t->integer('downloadtimes')->default(0);
            $t->boolean('delivered')->default(0);
            $t->unsignedBigInteger('uploaded_by')->nullable();
            $t->string('comment')->nullable();
            $t->string('uuid', 36)->nullable();
            $t->string('clinic_key', 500)->nullable();
            $t->boolean('push_to_cloud')->default(0);
            $t->timestamp('pushed_at')->nullable();
            $t->string('push_error')->nullable();
            $t->string('push_target', 10)->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('scan_status', function ($t) {
            $t->bigIncrements('id');
            $t->unsignedBigInteger('scan_request_id');
            $t->integer('Action_id')->nullable();
            $t->unsignedBigInteger('Action_by')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('app_settings', function ($t) {
            $t->string('key')->primary();
            $t->text('value')->nullable();
            $t->timestamps();
        });
        Schema::create('sync_state', function ($t) {
            $t->string('k')->primary();
            $t->text('v')->nullable();
        });
        // the migration under test, on SQLite (it skips the MySQL-only triggers)
        (include database_path('migrations/2026_12_23_000001_create_upload_jobs.php'))->up();
        (include database_path('migrations/2026_12_24_000001_create_file_events.php'))->up();
        (include database_path('migrations/2026_12_25_000001_create_file_copies.php'))->up();
    }

    /* ------------------------------------------------------------ helpers */

    private function user(string $role, ?int $branch = null): User
    {
        $u = User::create(['name' => $role . uniqid(), 'email' => uniqid() . '@t.test', 'password' => 'x']);
        DB::table('users')->where('id', $u->id)->update(['branch_id' => $branch]);
        $u->assignRole($role);
        return $u->refresh();
    }

    private function request(int $branch = 1, string $num = 'RQ-1'): int
    {
        return DB::table('scan_requests')->insertGetId(['branch_id' => $branch, 'rq_num' => $num, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function job(array $a = []): UploadJob
    {
        return UploadJobs::create($a + ['file_name' => 'a.dcm', 'size' => 1000, 'kind' => 'upload', 'destination' => 'server', 'branch_id' => 1]);
    }

    private function asClinic(): void
    {
        config(['sync.enabled' => true, 'sync.role' => 'clinic', 'sync.branch' => 'MAIN', 'sync.secret' => str_repeat('s', 40), 'sync.remote_url' => 'http://cloud.test']);
    }

    /** A file saved on the clinic file server, wanting a copy online. */
    private function clinicFile(array $attrs = []): ScanResults
    {
        $this->asClinic();
        $req = $this->request();
        $key = 'scan-results/' . $req . '/f-' . uniqid() . '.dcm';
        $path = \App\Services\ScanFileStorage::gateway()->path($key);
        @mkdir(dirname($path), 0777, true);
        file_put_contents($path, str_repeat('x', 4096));
        return ScanResults::create($attrs + [
            'request_id' => $req, 'file_name' => 'f.dcm', 'file_ext' => 'dcm', 'size' => 4096, 'storage' => 'clinic',
            'clinic_key' => $key, 'push_to_cloud' => 1, 'push_target' => 'server', 'file_id' => 'f:' . uniqid(),
        ]);
    }

    /* ------------------------------------------------------------ roles */

    public function test_role_matrix()
    {
        $job = $this->job();
        $cases = [
            // role => [read ok, manage ok]
            'SUPER_ADMIN' => [true, true], 'DEVELOPER' => [true, true], 'ADMIN' => [true, true],
            'RADIOLOGIST' => [true, false], 'DOCTOR' => [false, false],
        ];
        foreach ($cases as $role => [$read, $manage]) {
            Sanctum::actingAs($this->user($role, $role === 'RADIOLOGIST' ? 1 : null));
            $this->getJson('/api/uploads')->assertStatus($read ? 200 : 403);
            $this->getJson('/api/uploads/summary')->assertStatus($read ? 200 : 403);
            $this->getJson('/api/uploads/destinations')->assertStatus($manage ? 200 : 403);
            $this->postJson('/api/uploads/' . $job->id . '/cancel')->assertStatus($manage ? 200 : 403);
            $this->postJson('/api/uploads/' . $job->id . '/retry')->assertStatus($manage ? 200 : 403);
            $this->postJson('/api/uploads/' . $job->id . '/push-now')->assertStatus($manage ? 422 : 403); // not a push job
            $this->putJson('/api/uploads/' . $job->id . '/progress', ['bytes_done' => 1])->assertStatus($manage ? 200 : 403);
        }
    }

    public function test_guests_are_rejected()
    {
        $this->getJson('/api/uploads')->assertStatus(401);
        $this->getJson('/api/uploads/summary')->assertStatus(401);
        $this->postJson('/api/uploads')->assertStatus(401);
    }

    /* ------------------------------------------------------------ branch scope */

    public function test_branch_scoping_and_x_branch()
    {
        $this->job(['branch_id' => 1, 'file_name' => 'main.dcm']);
        $this->job(['branch_id' => 2, 'file_name' => 'second.dcm']);

        Sanctum::actingAs($this->user('SUPER_ADMIN'));
        $this->getJson('/api/uploads')->assertJsonPath('meta.total', 2);
        $this->getJson('/api/uploads', ['X-Branch' => '2'])->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.file_name', 'second.dcm');
        $this->getJson('/api/uploads?branch=1')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.file_name', 'main.dcm');

        Sanctum::actingAs($this->user('ADMIN', 2)); // an admin of a non-main branch
        $r = $this->getJson('/api/uploads?branch=1')->assertJsonPath('meta.total', 1); // the filter cannot widen the scope
        $this->assertSame('second.dcm', $r->json('data.0.file_name'));
        $this->getJson('/api/uploads/summary')->assertJsonPath('by_status.queued', 1);

        Sanctum::actingAs($this->user('RADIOLOGIST', 1));
        $this->getJson('/api/uploads')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.file_name', 'main.dcm');

        Sanctum::actingAs($this->user('ADMIN')); // admin without a branch = main branch admin = sees all
        $this->getJson('/api/uploads')->assertJsonPath('meta.total', 2);
    }

    public function test_other_branch_job_cannot_be_touched()
    {
        $mainJob = $this->job(['branch_id' => 1]);
        Sanctum::actingAs($this->user('ADMIN', 2)); // an admin of the second branch
        $this->putJson('/api/uploads/' . $mainJob->id, ['status' => 'completed'])->assertStatus(404);
        $this->postJson('/api/uploads/' . $mainJob->id . '/cancel')->assertStatus(404);
        $this->postJson('/api/uploads/' . $mainJob->id . '/retry')->assertStatus(404);
        $this->assertSame('queued', UploadJob::withoutGlobalScopes()->find($mainJob->id)->status);
        // staff cannot start an upload for a request of another branch either
        $req = $this->request(1);
        $this->postJson('/api/uploads', ['request_id' => $req, 'destination' => 'server', 'files' => [['name' => 'a.dcm']]])->assertStatus(404);
    }

    /* ------------------------------------------------------------ list filters */

    public function test_list_filters_and_search()
    {
        $r1 = $this->request(1, 'RQ-ALPHA');
        $r2 = $this->request(1, 'RQ-BETA');
        $a = $this->job(['file_name' => 'chest.dcm', 'scan_request_id' => $r1, 'destination' => 'gdrive']);
        $b = $this->job(['file_name' => 'skull.jpg', 'scan_request_id' => $r2, 'destination' => 's3', 'kind' => 'push']);
        UploadJobs::complete($b);
        UploadJobs::fail($a, 'boom');
        Sanctum::actingAs($this->user('ADMIN'));
        $this->getJson('/api/uploads?status=failed')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.file_name', 'chest.dcm');
        $this->getJson('/api/uploads?status=completed')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/uploads?destination=s3')->assertJsonPath('data.0.file_name', 'skull.jpg');
        $this->getJson('/api/uploads?kind=push')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/uploads?q=chest')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/uploads?q=BETA')->assertJsonPath('data.0.file_name', 'skull.jpg')->assertJsonPath('data.0.rq_num', 'RQ-BETA');
        $this->getJson('/api/uploads?request=' . $r1)->assertJsonPath('meta.total', 1);
        $this->getJson('/api/uploads?request=RQ-BETA')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/uploads?from=2999-01-01')->assertJsonPath('meta.total', 0);
        $this->getJson('/api/uploads?from=2000-01-01&to=2999-01-01')->assertJsonPath('meta.total', 2);
        $this->getJson('/api/uploads?per_page=5&page=1')->assertJsonPath('meta.per_page', 5);
        $s = $this->getJson('/api/uploads/summary')->assertOk()->json();
        $this->assertSame(1, $s['failed']);
        $this->assertSame(1, $s['completed_today']);
        $this->assertSame(1, $s['by_destination']['gdrive']['failed']);
    }

    /* ------------------------------------------------------------ state transitions */

    public function test_browser_upload_lifecycle_and_progress_never_touches_the_synced_row()
    {
        Sanctum::actingAs($this->user('ADMIN'));
        $req = $this->request();
        $res = $this->postJson('/api/uploads', ['request_id' => $req, 'destination' => 'server', 'files' => [['name' => 'a.dcm', 'size' => 1000, 'type' => 'application/dicom']]])->assertStatus(201);
        $id = $res->json('jobs.0.id');
        $this->assertSame('queued', $res->json('jobs.0.status'));
        $this->assertSame(1, $res->json('jobs.0.branch_id'));

        $this->putJson("/api/uploads/$id", ['status' => 'uploading'])->assertOk()->assertJsonPath('job.status', 'uploading');
        $updates = 0;
        DB::listen(function ($q) use (&$updates) {
            if (stripos($q->sql, 'update "upload_jobs"') === 0 || stripos($q->sql, 'update `upload_jobs`') === 0) $updates++;
        });
        for ($i = 1; $i <= 10; $i++) {
            $this->putJson("/api/uploads/$id/progress", ['bytes_done' => $i * 50])->assertOk()->assertJsonPath('cancel', false);
        }
        $this->assertSame(0, $updates, 'progress must not write to the synced upload_jobs table');
        $this->assertSame(50, (int) DB::table('upload_progress')->where('job_id', $id)->value('percent'));
        $list = $this->getJson('/api/uploads')->json('data.0');
        $this->assertSame(50, $list['percent']);
        $this->assertTrue($list['live']);

        $this->putJson("/api/uploads/$id", ['status' => 'completed', 'remote_ref' => 'abc'])->assertOk();
        $j = UploadJob::find($id);
        $this->assertSame('completed', $j->status);
        $this->assertSame(100, $j->percent);
        $this->assertNotNull($j->finished_at);
        $this->assertSame(0, DB::table('upload_progress')->count(), 'progress row is dropped when the job ends');
        // terminal stays terminal
        $this->putJson("/api/uploads/$id", ['status' => 'failed', 'error' => 'late'])->assertOk();
        $this->assertSame('completed', UploadJob::find($id)->status);
    }

    public function test_destination_must_be_offered_by_this_server()
    {
        Sanctum::actingAs($this->user('ADMIN'));
        $req = $this->request();
        $body = ['request_id' => $req, 'files' => [['name' => 'a.dcm', 'size' => 1]]];
        $this->postJson('/api/uploads', $body + ['destination' => 'clinic'])->assertStatus(422); // cloud server has no clinic file server
        $this->postJson('/api/uploads', $body + ['destination' => 's3'])->assertStatus(422);     // S3 not configured
        $this->postJson('/api/uploads', $body + ['destination' => 'nonsense'])->assertStatus(422);
        $this->postJson('/api/uploads', ['destination' => 'server'] + ['request_id' => 9999, 'files' => [['name' => 'a']]])->assertStatus(404);
        $this->postJson('/api/uploads', $body + ['destination' => 'gdrive'])->assertStatus(201);
    }

    public function test_browser_upload_attempts_are_counted_once_each_through_a_retry()
    {
        Sanctum::actingAs($this->user('ADMIN'));
        $j = $this->job();
        UploadJobs::start($j);
        $this->putJson("/api/uploads/{$j->id}", ['status' => 'failed', 'error' => 'No connection.'])->assertOk();
        // retry, fail again: two attempts, not three
        $this->postJson("/api/uploads/{$j->id}/retry")->assertOk();
        $this->putJson("/api/uploads/{$j->id}", ['status' => 'uploading'])->assertOk();
        $this->putJson("/api/uploads/{$j->id}", ['status' => 'failed', 'error' => 'No connection.'])->assertOk();
        $this->assertSame(2, UploadJob::find($j->id)->attempts);
        // retry, arrive: the third attempt is the one that worked
        $this->postJson("/api/uploads/{$j->id}/retry")->assertOk();
        $this->putJson("/api/uploads/{$j->id}", ['status' => 'uploading'])->assertOk();
        $this->putJson("/api/uploads/{$j->id}", ['status' => 'completed'])->assertOk();
        $this->assertSame(['completed', 3], [UploadJob::find($j->id)->status, UploadJob::find($j->id)->attempts]);
        // reporting it again does not count it again
        $this->putJson("/api/uploads/{$j->id}", ['status' => 'completed'])->assertOk();
        $this->assertSame(3, UploadJob::find($j->id)->attempts);
        // and a first-try success is one try
        $k = $this->job();
        UploadJobs::start($k);
        $this->putJson("/api/uploads/{$k->id}", ['status' => 'completed'])->assertOk();
        $this->assertSame(1, UploadJob::find($k->id)->attempts);
    }

    public function test_failed_job_retry_cancel_and_cancel_reaches_the_browser()
    {
        Sanctum::actingAs($this->user('ADMIN'));
        $j = $this->job();
        UploadJobs::start($j);
        $this->putJson("/api/uploads/{$j->id}", ['status' => 'failed', 'error' => 'No connection.'])->assertOk();
        $j->refresh();
        $this->assertSame(['failed', 1, 'No connection.'], [$j->status, $j->attempts, $j->last_error]);

        $this->postJson("/api/uploads/{$j->id}/retry")->assertOk()->assertJsonPath('job.status', 'queued')->assertJsonPath('job.attempts', 1);
        $this->putJson("/api/uploads/{$j->id}", ['status' => 'uploading'])->assertOk();
        $this->postJson("/api/uploads/{$j->id}/cancel")->assertOk()->assertJsonPath('job.status', 'canceled');
        // the page still sending is told to stop and cannot bring the job back
        $this->putJson("/api/uploads/{$j->id}/progress", ['bytes_done' => 10])->assertOk()->assertJsonPath('cancel', true);
        $this->putJson("/api/uploads/{$j->id}", ['status' => 'uploading'])->assertOk()->assertJsonPath('canceled', true);
        $this->assertSame('canceled', UploadJob::find($j->id)->status);
        $this->postJson("/api/uploads/{$j->id}/cancel")->assertStatus(409); // already finished
        $this->postJson("/api/uploads/{$j->id}/retry")->assertOk();           // a canceled one can be started again
        $this->postJson("/api/uploads/{$j->id}/retry")->assertOk();           // queued: harmless
        $this->putJson("/api/uploads/{$j->id}", ['status' => 'completed'])->assertOk();
        $this->postJson("/api/uploads/{$j->id}/retry")->assertStatus(409);     // completed cannot be retried
    }

    public function test_stale_browser_upload_is_failed_not_left_running()
    {
        $j = $this->job();
        UploadJobs::start($j);
        DB::table('upload_jobs')->where('id', $j->id)->update(['updated_at' => now()->subMinutes(10)]);
        DB::table('upload_progress')->where('job_id', $j->id)->update(['updated_at' => now()->subMinutes(10)]);
        UploadJobs::reapStale(true);
        $j->refresh();
        $this->assertSame('failed', $j->status);
        $this->assertStringContainsString('interrupted', $j->last_error);
    }

    /* ------------------------------------------------------------ destinations */

    public function test_destinations_on_the_cloud_server()
    {
        Sanctum::actingAs($this->user('ADMIN'));
        config(['filesystems.disks.s3.key' => null, 'services.google_drive.client_id' => null]);
        $r = $this->getJson('/api/uploads/destinations')->assertOk();
        $this->assertSame(['gdrive', 'server'], array_column($r->json('save_to'), 'value')); // default driver is Drive
        $this->assertSame('gdrive', $r->json('default_save_to'));
        $this->assertSame([], $r->json('copy_to'));
        config(['filesystems.disks.s3' => ['key' => 'k', 'secret' => 's', 'region' => 'r', 'bucket' => 'b'] + config('filesystems.disks.s3', [])]);
        \App\Services\ScanFileStorage::setDriver('s3');
        $r = $this->getJson('/api/uploads/destinations')->assertOk();
        $this->assertSame(['s3', 'server'], array_column($r->json('save_to'), 'value')); // Drive only when it is set up or in use
        $this->assertSame('s3', $r->json('default_save_to'));
        config(['services.google_drive.client_id' => 'abc.apps.googleusercontent.com']);
        $this->assertSame(['gdrive', 's3', 'server'], array_column($this->getJson('/api/uploads/destinations')->json('save_to'), 'value'));
    }

    public function test_destinations_on_a_clinic_server()
    {
        $this->asClinic();
        config(['sync.files.gdrive_credentials' => null]);
        Http::fake(['cloud.test/*' => Http::response(['success' => true, 's3' => false, 'server' => true, 'driver' => 'server'])]);
        Sanctum::actingAs($this->user('ADMIN'));
        $r = $this->getJson('/api/uploads/destinations')->assertOk();
        $this->assertSame(['clinic'], array_column($r->json('save_to'), 'value'));
        $this->assertSame(['none', 'server'], array_column($r->json('copy_to'), 'value')); // no Drive account, cloud has no S3
        $this->assertSame('none', $r->json('default_copy_to'));
        // remembered default
        $this->putJson('/api/clinic-files/default', ['target' => 'server'])->assertOk()->assertJsonPath('default_target', 'server');
        $this->assertSame('server', $this->getJson('/api/uploads/destinations')->json('default_copy_to'));
        $this->putJson('/api/clinic-files/default', ['target' => 'none'])->assertOk()->assertJsonPath('default_target', null);
        // internet gone: the last answer is remembered, and the page still gets its choices
        Cache::forget('sync_cloud_dests');
        Http::fake(['cloud.test/*' => function () { throw new ConnectionException('offline'); }]);
        $r = $this->getJson('/api/uploads/destinations')->assertOk();
        $this->assertFalse($r->json('cloud_checked'));
        $this->assertContains('server', array_column($r->json('copy_to'), 'value'));
    }

    public function test_the_on_prem_option_says_whether_the_file_server_can_be_reached()
    {
        config(['services.scan_files.onprem_url' => 'https://files.test', 'services.scan_files.onprem_secret' => str_repeat('k', 40), 'services.google_drive.client_id' => null]);
        Sanctum::actingAs($this->user('ADMIN'));
        $reach = function () {
            Cache::forget('onprem_reachable');
            $opt = collect($this->getJson('/api/uploads/destinations')->assertOk()->json('save_to'))->firstWhere('value', 'onprem');
            return $opt['reachable'];
        };
        Http::fake(['files.test*' => Http::response('nothing here', 404)]); // any answer means the server is there
        $this->assertTrue($reach());
        Http::fake(['files.test*' => function () { throw new ConnectionException('down'); }]);
        $this->assertFalse($reach());
    }

    public function test_a_clinic_with_a_google_account_starts_with_drive_as_the_cloud_copy_until_someone_chooses()
    {
        $this->asClinic();
        $cred = tempnam(sys_get_temp_dir(), 'gd');
        file_put_contents($cred, '{}');
        config(['sync.files.gdrive_credentials' => $cred, 'sync.files.gdrive_folder' => 'folder123']);
        Http::fake(['cloud.test/*' => Http::response(['success' => true, 's3' => false, 'server' => true, 'driver' => 'server'])]);
        Sanctum::actingAs($this->user('ADMIN'));
        $this->assertSame('gdrive', $this->getJson('/api/uploads/destinations')->assertOk()->json('default_copy_to'));
        $this->putJson('/api/clinic-files/default', ['target' => 'none'])->assertOk();
        $this->assertSame('none', $this->getJson('/api/uploads/destinations')->json('default_copy_to')); // a choice is never overridden
        @unlink($cred);
    }

    /* ------------------------------------------------------------ delete: from the request, or for good from the storage */

    private function lastEvent(string $event)
    {
        return \App\Models\FileEvent::withoutGlobalScopes()->where('event', $event)->orderByDesc('id')->first();
    }

    public function test_remove_from_the_request_keeps_the_stored_file()
    {
        $req = $this->request();
        $row = $this->storedResult($req, 'keep.jpg', 'abc');
        $path = \App\Services\ScanFileStorage::gateway()->path($row->s3_key);
        Sanctum::actingAs($this->user('ADMIN'));
        $this->postJson('/api/results/' . $row->id . '/delete', [])->assertOk()->assertJsonPath('purged', false)->assertJsonPath('storage_deleted', false);
        $this->assertFileExists($path);
        $this->assertNotNull(ScanResults::withTrashed()->find($row->id)->deleted_at);
        $this->assertSame('file_deleted', $this->lastEvent('file_deleted')->event);
    }

    public function test_permanent_delete_erases_the_file_from_the_hosting_server_and_logs_it()
    {
        $req = $this->request();
        $row = $this->storedResult($req, 'gone.jpg', 'abc');
        $path = \App\Services\ScanFileStorage::gateway()->path($row->s3_key);
        file_put_contents($path . '.part', 'half'); // an unfinished copy of the same upload goes too
        $admin = $this->user('ADMIN');
        Sanctum::actingAs($admin);
        $this->postJson('/api/results/' . $row->id . '/delete', ['permanent' => true])->assertOk()->assertJsonPath('purged', true)->assertJsonPath('storage_deleted', true);
        $this->assertFileDoesNotExist($path);
        $this->assertFileDoesNotExist($path . '.part');
        $this->assertNull(ScanResults::withTrashed()->find($row->id));
        $e = $this->lastEvent('file_purged');
        $this->assertSame([$admin->id, 'gone.jpg'], [(int) $e->user_id, $e->file_name]);
        $this->assertStringContainsString('Deleted for good from', $e->detail);
    }

    public function test_a_file_that_was_removed_from_the_request_can_still_be_erased_for_good()
    {
        $req = $this->request();
        $row = $this->storedResult($req, 'later.jpg', 'abc');
        $path = \App\Services\ScanFileStorage::gateway()->path($row->s3_key);
        Sanctum::actingAs($this->user('ADMIN'));
        $this->postJson('/api/results/' . $row->id . '/delete', [])->assertOk();
        $this->postJson('/api/results/' . $row->id . '/delete', ['permanent' => true])->assertOk()->assertJsonPath('storage_deleted', true);
        $this->assertFileDoesNotExist($path);
        $this->assertNull(ScanResults::withTrashed()->find($row->id));
    }

    public function test_permanent_delete_on_amazon_s3_and_the_file_server()
    {
        \Illuminate\Support\Facades\Storage::fake('s3');
        $req = $this->request();
        \Illuminate\Support\Facades\Storage::disk('s3')->put('scan-results/' . $req . '/cloud.jpg', 'abc');
        $s3 = $this->storedResult($req, 'cloud.jpg', null, 3, 's3');
        Sanctum::actingAs($this->user('ADMIN'));
        $this->postJson('/api/results/' . $s3->id . '/delete', ['permanent' => true])->assertOk()->assertJsonPath('storage_deleted', true);
        \Illuminate\Support\Facades\Storage::disk('s3')->assertMissing('scan-results/' . $req . '/cloud.jpg');

        config(['services.scan_files.onprem_url' => 'https://files.test', 'services.scan_files.onprem_secret' => str_repeat('k', 40)]);
        $op = $this->storedResult($req, 'lan.jpg', null, 3, 'onprem');
        Http::fake(['files.test*' => Http::sequence()->push('', 204)->push('', 404)]); // the delete, then "is it still there?" -> no
        $this->postJson('/api/results/' . $op->id . '/delete', ['permanent' => true])->assertOk()->assertJsonPath('purged', true);
        $this->assertNull(ScanResults::withTrashed()->find($op->id));
    }

    public function test_a_failed_storage_delete_keeps_the_record_and_says_why()
    {
        config(['services.scan_files.onprem_url' => 'https://files.test', 'services.scan_files.onprem_secret' => str_repeat('k', 40)]);
        $req = $this->request();
        $op = $this->storedResult($req, 'stuck.jpg', null, 3, 'onprem');
        Sanctum::actingAs($this->user('ADMIN'));
        Http::fake(['files.test*' => Http::response('', 500)]);
        $this->postJson('/api/results/' . $op->id . '/delete', ['permanent' => true])->assertStatus(502)->assertJsonPath('success', false);
        $this->assertNotNull(ScanResults::withTrashed()->find($op->id)); // nothing is lost when the storage says no
        $this->assertStringContainsString('500', $this->lastEvent('file_delete_failed')->detail);
        Http::fake(['files.test*' => function () { throw new ConnectionException('down'); }]);
        $this->postJson('/api/results/' . $op->id . '/delete', ['permanent' => true])->assertStatus(502);
        $this->assertNotNull(ScanResults::withTrashed()->find($op->id));
    }

    public function test_a_google_drive_file_is_purged_only_after_the_browser_deleted_it()
    {
        $req = $this->request();
        $row = ScanResults::create(['request_id' => $req, 'file_name' => 'drive.jpg', 'file_ext' => 'jpg', 'file_id' => 'drv123', 'folder_id' => 'f1']);
        Sanctum::actingAs($this->user('ADMIN'));
        $this->postJson('/api/results/' . $row->id . '/delete', ['permanent' => true])->assertStatus(409);
        $this->assertNotNull(ScanResults::withTrashed()->find($row->id));
        $this->postJson('/api/results/' . $row->id . '/delete', ['permanent' => true, 'drive_deleted' => true])->assertOk()->assertJsonPath('purged', true);
        $this->assertNull(ScanResults::withTrashed()->find($row->id));
        $this->assertStringContainsString('Google Drive', $this->lastEvent('file_purged')->detail);
    }

    public function test_only_staff_of_the_right_branch_can_delete_a_file()
    {
        $req = $this->request(1, 'RQ-DEL');
        $row = $this->storedResult($req, 'safe.jpg', 'abc');
        $path = \App\Services\ScanFileStorage::gateway()->path($row->s3_key);
        Sanctum::actingAs($this->user('DOCTOR'));
        $this->postJson('/api/results/' . $row->id . '/delete', ['permanent' => true])->assertStatus(403);
        Sanctum::actingAs($this->user('RADIOLOGIST', 1));
        $this->postJson('/api/results/' . $row->id . '/delete', ['permanent' => true])->assertStatus(403);
        Sanctum::actingAs($this->user('ADMIN', 2)); // another branch cannot even see it
        $this->postJson('/api/results/' . $row->id . '/delete', ['permanent' => true])->assertStatus(404);
        $this->assertFileExists($path);
        $this->assertNotNull(ScanResults::find($row->id));
    }

    /* ------------------------------------------------------------ per-upload storage (presign/save) */

    public function test_presign_accepts_a_storage_that_differs_from_the_global_driver()
    {
        Sanctum::actingAs($this->user('ADMIN'));
        $req = $this->request();
        $files = [['name' => 'a.dcm', 'type' => 'application/dicom']];
        // global driver is Google Drive: the old call still refuses, the explicit one works
        $this->postJson('/api/results/upload/presign', ['request_id' => $req, 'files' => $files])->assertStatus(409);
        $r = $this->postJson('/api/results/upload/presign', ['request_id' => $req, 'storage' => 'server', 'files' => $files])->assertOk();
        $this->assertSame('server', $r->json('storage'));
        $this->assertTrue($r->json('files.0.chunked'));
        $this->postJson('/api/results/upload/presign', ['request_id' => $req, 'storage' => 's3', 'files' => $files])->assertStatus(409); // S3 not configured
        $this->postJson('/api/results/upload/presign', ['request_id' => $req, 'storage' => 'gdrive', 'files' => $files])->assertStatus(422);
    }

    public function test_save_links_the_job_to_the_result_and_finishes_it()
    {
        Sanctum::actingAs($this->user('ADMIN'));
        $req = $this->request();
        $key = 'scan-results/' . $req . '/abc-a.dcm';
        $path = \App\Services\ScanFileStorage::gateway()->path($key);
        mkdir(dirname($path), 0777, true);
        file_put_contents($path, 'DATA');
        $job = $this->job(['scan_request_id' => $req, 'destination' => 'server', 'size' => 4]);
        UploadJobs::start($job);
        $this->postJson('/api/results/upload/save', ['request_id' => $req, 'storage' => 'server', 'files' => [['key' => $key, 'name' => 'a.dcm', 'job_id' => $job->id]]])->assertStatus(201);
        $job->refresh();
        $row = ScanResults::where('request_id', $req)->first();
        $this->assertSame(['completed', 100, $row->id, $key], [$job->status, $job->percent, $job->scan_result_id, $job->remote_ref]);
        $this->assertSame('server', $row->storage);
    }

    public function test_save_on_a_clinic_queues_the_cloud_copy_for_the_chosen_target()
    {
        $this->asClinic();
        Sanctum::actingAs($this->user('ADMIN'));
        $req = $this->request();
        $key = 'scan-results/' . $req . '/abc-a.dcm';
        $path = \App\Services\ScanFileStorage::gateway()->path($key);
        mkdir(dirname($path), 0777, true);
        file_put_contents($path, 'DATA');
        $job = $this->job(['scan_request_id' => $req, 'destination' => 'clinic', 'size' => 4]);
        $this->postJson('/api/results/upload/save', ['request_id' => $req, 'storage' => 'server', 'push_target' => 's3', 'files' => [['key' => $key, 'name' => 'a.dcm', 'job_id' => $job->id]]])->assertStatus(201);
        $row = ScanResults::where('request_id', $req)->first();
        $this->assertSame(['clinic', 's3', 1], [$row->storage, $row->push_target, (int) $row->push_to_cloud]);
        $push = UploadJob::where('kind', 'push')->first();
        $this->assertSame([$row->id, 's3', 'queued', 'clinic'], [$push->scan_result_id, $push->destination, $push->status, $push->origin]);
        $this->assertSame('completed', $job->refresh()->status);

        // "do not copy" leaves no push job
        $key2 = 'scan-results/' . $req . '/def-b.dcm';
        file_put_contents(\App\Services\ScanFileStorage::gateway()->path($key2), 'DATA');
        $this->postJson('/api/results/upload/save', ['request_id' => $req, 'storage' => 'server', 'push_target' => 'none', 'files' => [['key' => $key2, 'name' => 'b.dcm']]])->assertStatus(201);
        $row2 = ScanResults::where('request_id', $req)->where('file_name', 'b.dcm')->first();
        $this->assertSame([null, 0], [$row2->push_target, (int) $row2->push_to_cloud]);
        $this->assertSame(1, UploadJob::where('kind', 'push')->count());
        // the old boolean still works
        $key3 = 'scan-results/' . $req . '/ghi-c.dcm';
        file_put_contents(\App\Services\ScanFileStorage::gateway()->path($key3), 'DATA');
        $this->postJson('/api/results/upload/save', ['request_id' => $req, 'storage' => 'server', 'push_to_cloud' => true, 'files' => [['key' => $key3, 'name' => 'c.dcm']]])->assertStatus(201);
        $row3 = ScanResults::where('request_id', $req)->where('file_name', 'c.dcm')->first();
        $this->assertSame(1, (int) $row3->push_to_cloud);
        $this->assertSame('cloud', $row3->push_target); // legacy: wherever the online server keeps files
    }

    /* ------------------------------------------------------------ FilePusher */

    private function fakeCloud(string $storage = 'server', bool $chunked = true)
    {
        Http::swap(new \Illuminate\Http\Client\Factory()); // drop earlier fakes: the first matching one would win
        Http::fake([
            'cloud.test/api/sync/files/presign' => Http::response(['success' => true, 'storage' => $storage, 'key' => 'scan-results/1/k.dcm', 'url' => 'http://cloud.test/put', 'chunked' => $chunked]),
            'cloud.test/put*' => Http::response('', 200),
            'cloud.test/api/sync/files/complete' => Http::response(['success' => true]),
        ]);
    }

    public function test_push_goes_to_the_files_own_target_and_completes_the_job()
    {
        $row = $this->clinicFile(['push_target' => 'server']);
        $this->fakeCloud('server');
        $r = (new FilePusher())->run();
        $this->assertSame(1, $r['pushed']);
        $row->refresh();
        $this->assertNotNull($row->pushed_at);
        $job = UploadJob::where('kind', 'push')->first();
        $this->assertSame(['completed', 100, 'server', 4096], [$job->status, $job->percent, $job->destination, (int) $job->bytes_done]);
        Http::assertSent(function ($req) {
            return str_ends_with($req->url(), '/presign') && $req['storage'] === 'server';
        });
    }

    public function test_push_to_s3_uses_a_single_signed_put()
    {
        $this->clinicFile(['push_target' => 's3']);
        $this->fakeCloud('s3', false);
        $this->assertSame(1, (new FilePusher())->run()['pushed']);
        Http::assertSent(function ($req) {
            return str_ends_with($req->url(), '/presign') && $req['storage'] === 's3';
        });
        $this->assertSame('s3', UploadJob::where('kind', 'push')->value('destination'));
    }

    public function test_legacy_boolean_without_a_target_still_pushes_the_old_way()
    {
        $this->clinicFile(['push_target' => null, 'push_to_cloud' => 1]);
        $this->fakeCloud('s3', false); // the online server decides
        $this->assertSame(1, (new FilePusher())->run()['pushed']);
        Http::assertSent(function ($req) {
            return str_ends_with($req->url(), '/presign') && !isset($req['storage']);
        });
        $this->assertSame('s3', UploadJob::where('kind', 'push')->value('destination')); // set to where it really went
    }

    public function test_offline_push_waits_with_backoff_then_succeeds_and_never_loses_the_file()
    {
        $row = $this->clinicFile();
        $path = \App\Services\ScanFileStorage::gateway()->path($row->clinic_key);
        Http::fake(['cloud.test/*' => function () { throw new ConnectionException('cURL error 6: could not resolve host'); }]);
        $r = (new FilePusher())->run();
        $this->assertSame(1, $r['waiting']);
        $job = UploadJob::where('kind', 'push')->first();
        $this->assertSame('waiting_network', $job->status);
        $this->assertSame(1, $job->attempts);
        $this->assertTrue($job->next_attempt_at->isFuture());
        $this->assertNull($row->refresh()->pushed_at);
        $this->assertFileExists($path);

        // not due yet: nothing is tried
        $this->assertSame(['pushed' => 0, 'failed' => 0, 'waiting' => 0, 'canceled' => 0], (new FilePusher())->run());
        // later, the internet is back
        $this->travel(5)->minutes();
        $this->fakeCloud();
        $this->assertSame(1, (new FilePusher())->run()['pushed']);
        $this->assertSame('completed', $job->refresh()->status);
        $this->assertSame(1, UploadJob::where('kind', 'push')->count(), 'one job, not one per attempt');
        $this->assertNotNull($row->refresh()->pushed_at);
    }

    public function test_rejected_push_fails_with_retry_time_and_gives_up_after_max_attempts()
    {
        config(['sync.files.max_attempts' => 2]);
        $row = $this->clinicFile();
        Http::fake(['cloud.test/*' => Http::response(['message' => 'The online storage is not configured.'], 409)]);
        $this->assertSame(1, (new FilePusher())->run()['failed']);
        $job = UploadJob::where('kind', 'push')->first();
        $this->assertSame('failed', $job->status);
        $this->assertNotNull($job->next_attempt_at);
        $this->assertStringContainsString('not configured', $job->last_error);
        $this->travel(5)->minutes();
        $this->assertSame(1, (new FilePusher())->run()['failed']);
        $job->refresh();
        $this->assertSame(2, $job->attempts);
        $this->assertNull($job->next_attempt_at, 'after max attempts the file waits for a manual retry');
        $this->travel(2)->days();
        $this->assertSame(0, (new FilePusher())->run()['failed']);
        $this->assertNotNull($row->refresh()->clinic_key); // the file is still safe at the clinic
    }

    public function test_manual_retry_and_push_now_on_the_clinic_and_cloud_refusal()
    {
        $row = $this->clinicFile();
        Http::fake(['cloud.test/*' => Http::response(['message' => 'nope'], 500)]);
        (new FilePusher())->run();
        $job = UploadJob::where('kind', 'push')->first();
        Sanctum::actingAs($this->user('ADMIN'));
        $this->fakeCloud();
        $this->postJson("/api/uploads/{$job->id}/push-now")->assertOk()->assertJsonPath('job.status', 'completed')->assertJsonPath('result.pushed', 1);
        $this->postJson("/api/uploads/{$job->id}/push-now")->assertStatus(409); // already online
        $this->assertNotNull($row->refresh()->pushed_at);

        // a job that was created on the clinic is only steerable there: the cloud server refuses
        $this->asCloud();
        $remote = $this->job(['kind' => 'push', 'origin' => 'clinic', 'destination' => 'gdrive']);
        $this->postJson("/api/uploads/{$remote->id}/retry")->assertStatus(409);
        $this->postJson("/api/uploads/{$remote->id}/cancel")->assertStatus(409);
        $this->postJson("/api/uploads/{$remote->id}/push-now")->assertStatus(409);
    }

    private function asCloud(): void
    {
        config(['sync.enabled' => true, 'sync.role' => 'cloud']);
    }

    public function test_cancel_stops_a_waiting_push_for_good_and_toggle_can_bring_it_back()
    {
        $row = $this->clinicFile();
        (new FilePusher())->ensureJobs();
        $job = UploadJob::where('kind', 'push')->first();
        Sanctum::actingAs($this->user('ADMIN'));
        $this->postJson("/api/uploads/{$job->id}/cancel")->assertOk()->assertJsonPath('job.status', 'canceled');
        $row->refresh();
        $this->assertSame([0, null], [(int) $row->push_to_cloud, $row->push_target]);
        Http::fake();
        $this->assertSame(0, (new FilePusher())->run()['pushed']);
        Http::assertNothingSent();
        // per-file switch with a target: a fresh job
        $this->putJson("/api/clinic-files/{$row->id}/push", ['target' => 'gdrive'])->assertOk()->assertJsonPath('push_target', 'gdrive');
        $this->assertSame(2, UploadJob::where('kind', 'push')->count());
        $this->assertSame('queued', UploadJob::where('kind', 'push')->orderByDesc('id')->value('status'));
        // old clients: push=false cancels again
        $this->putJson("/api/clinic-files/{$row->id}/push", ['push' => false])->assertOk()->assertJsonPath('push_to_cloud', false);
        $this->assertSame('canceled', UploadJob::where('kind', 'push')->orderByDesc('id')->value('status'));
    }

    public function test_offline_marks_waiting_jobs_waiting_for_internet_once()
    {
        $this->clinicFile();
        $p = new FilePusher();
        $p->ensureJobs();
        $this->assertSame(1, $p->markWaitingForNetwork());
        $this->assertSame(0, $p->markWaitingForNetwork(), 'no second write while it is already waiting');
        $this->assertSame('waiting_network', UploadJob::where('kind', 'push')->value('status'));
    }

    public function test_google_drive_push_does_not_upload_twice_when_the_complete_step_fails()
    {
        $pem = file_get_contents(__DIR__ . '/fixtures/throwaway_test_rsa.pem'); // a key made only for this test, trusted by nothing
        $creds = $this->root . '/sa.json';
        file_put_contents($creds, json_encode(['client_email' => 'x@y.iam', 'private_key' => $pem]));
        config(['sync.files.gdrive_credentials' => $creds, 'sync.files.gdrive_folder' => 'FOLDER']);
        $this->clinicFile(['push_target' => 'gdrive']);
        $uploads = 0;
        $completeUp = false;
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 't', 'expires_in' => 3600]),
            'www.googleapis.com/upload/drive/v3/files*' => Http::response('', 200, ['Location' => 'https://upload.google.test/session']),
            'upload.google.test/*' => function () use (&$uploads) { $uploads++; return Http::response(['id' => 'DRIVEID'], 200); },
            'cloud.test/api/sync/files/complete' => function () use (&$completeUp) {
                return $completeUp ? Http::response(['success' => true]) : throw new ConnectionException('offline');
            },
        ]);
        $this->assertSame(1, (new FilePusher())->run()['waiting']);
        $job = UploadJob::where('kind', 'push')->first();
        $this->assertSame('DRIVEID', $job->remote_ref);
        $this->travel(5)->minutes();
        $completeUp = true;
        $this->assertSame(1, (new FilePusher())->run()['pushed']);
        $this->assertSame(1, $uploads, 'the Drive copy is made once');
        $this->assertSame('gdrive', $job->refresh()->destination);
    }

    public function test_cloud_side_presign_honours_the_requested_storage()
    {
        $this->asCloud();
        config(['sync.secret' => str_repeat('s', 40)]);
        DB::table('scan_results')->insert(['request_id' => $this->request(), 'file_name' => 'a.dcm', 'uuid' => 'U-1', 'file_id' => 'x']);
        $post = function (string $path, array $body) {
            $json = json_encode($body);
            $t = (string) time();
            return $this->call('POST', '/api/sync/files/' . $path, [], [], [], [
                'HTTP_X-Sync-Time' => $t, 'HTTP_X-Sync-Signature' => \App\Sync\Signature::make(str_repeat('s', 40), $t, $json),
                'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            ], $json);
        };
        $post('presign', ['uuid' => 'U-1', 'name' => 'a.dcm', 'storage' => 'server'])->assertOk()->assertJsonPath('storage', 'server');
        $post('presign', ['uuid' => 'U-1', 'name' => 'a.dcm', 'storage' => 's3'])->assertStatus(409);       // not configured online
        $post('presign', ['uuid' => 'U-1', 'name' => 'a.dcm'])->assertStatus(409);                          // old way: global driver is Drive
        $post('presign', ['uuid' => 'U-1', 'name' => 'a.dcm', 'storage' => 'gdrive'])->assertStatus(422);
        $d = $post('destinations', [])->assertOk();
        $this->assertSame([false, true], [$d->json('s3'), $d->json('server')]);
        $this->call('POST', '/api/sync/files/destinations')->assertStatus(401); // unsigned
    }

    /* ------------------------------------------------------------ file activity log + storage files */

    private function logEvents($jobId = null): array
    {
        $q = \App\Models\FileEvent::withoutGlobalScopes()->orderBy('id');
        if ($jobId) $q->where('upload_job_id', $jobId);
        return $q->pluck('event')->all();
    }

    public function test_every_state_change_of_a_transfer_is_logged_with_the_person()
    {
        $admin = $this->user('ADMIN');
        Sanctum::actingAs($admin);
        $req = $this->request();
        $j = $this->job(['scan_request_id' => $req]);
        UploadJobs::start($j);
        UploadJobs::waitForNetwork($j, 'Paused on the computer that started it.');
        UploadJobs::start($j);
        UploadJobs::waitForNetwork($j, 'Connection lost. Trying again automatically.');
        UploadJobs::start($j);
        UploadJobs::fail($j, 'No connection.');
        UploadJobs::requeue($j);
        UploadJobs::start($j);
        UploadJobs::complete($j);
        $this->assertSame(
            ['upload_created', 'upload_started', 'upload_paused', 'upload_resumed', 'upload_waiting', 'upload_resumed', 'upload_failed', 'upload_retried', 'upload_resumed', 'upload_completed'],
            $this->logEvents($j->id)
        );
        $e = \App\Models\FileEvent::withoutGlobalScopes()->where('event', 'upload_failed')->first();
        $this->assertSame([$admin->id, 'No connection.', 'a.dcm', 'server', $req], [(int) $e->user_id, $e->detail, $e->file_name, $e->storage, (int) $e->request_id]);
        $n = count($this->logEvents());
        UploadJobs::complete($j); // the same state again writes nothing
        $this->assertCount($n, $this->logEvents());
    }

    public function test_file_log_endpoint_filters_roles_and_branches()
    {
        $r1 = $this->request(1, 'RQ-ONE');
        $r2 = $this->request(2, 'RQ-TWO');
        Sanctum::actingAs($this->user('SUPER_ADMIN'));
        $a = $this->job(['scan_request_id' => $r1, 'file_name' => 'one.dcm']);
        $this->job(['scan_request_id' => $r2, 'file_name' => 'two.dcm', 'branch_id' => 2]);
        UploadJobs::start($a);
        UploadJobs::fail($a, 'boom');
        $this->getJson('/api/file-log?per_page=100')->assertOk()->assertJsonPath('meta.total', 4);
        $this->getJson('/api/file-log?request=RQ-ONE')->assertOk()->assertJsonPath('meta.total', 3);
        $this->getJson('/api/file-log?event=upload_failed')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.detail', 'boom')->assertJsonPath('data.0.rq_num', 'RQ-ONE')->assertJsonPath('data.0.label', 'Upload failed');
        $this->getJson('/api/file-log?q=two.dcm')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/file-log?group=uploads&job=' . $a->id)->assertOk()->assertJsonPath('meta.total', 3);
        Sanctum::actingAs($this->user('ADMIN', 2)); // a branch admin sees only the branch
        $rows = $this->getJson('/api/file-log?per_page=100')->assertOk()->json('data');
        $this->assertNotEmpty($rows);
        foreach ($rows as $row) $this->assertSame('RQ-TWO', $row['rq_num']);
        Sanctum::actingAs($this->user('RADIOLOGIST', 1));
        $this->getJson('/api/file-log')->assertStatus(403);
        Sanctum::actingAs($this->user('DOCTOR'));
        $this->getJson('/api/file-log')->assertStatus(403);
    }

    public function test_presign_remembers_the_key_on_the_job_and_reuses_it_to_resume()
    {
        Sanctum::actingAs($this->user('ADMIN'));
        $req = $this->request();
        $j = $this->job(['scan_request_id' => $req, 'file_name' => 'big.dcm']);
        $body = ['request_id' => $req, 'storage' => 'server', 'job_id' => $j->id, 'files' => [['name' => 'big.dcm']]];
        $first = $this->postJson('/api/results/upload/presign', $body)->assertOk()->json('files.0');
        $this->assertFalse($first['resumed']);
        $this->assertSame($first['key'], $j->refresh()->remote_ref);
        $again = $this->postJson('/api/results/upload/presign', $body + ['resume' => true])->assertOk()->json('files.0');
        $this->assertTrue($again['resumed']);
        $this->assertSame($first['key'], $again['key']);
        // without resume it is a new file; a job of another request is never used
        $fresh = $this->postJson('/api/results/upload/presign', $body)->assertOk()->json('files.0');
        $this->assertNotSame($first['key'], $fresh['key']);
        $other = $this->job(['scan_request_id' => $this->request(1, 'RQ-X')]);
        $this->postJson('/api/results/upload/presign', ['job_id' => $other->id, 'resume' => true] + $body)->assertOk();
        $this->assertNull($other->refresh()->remote_ref);
    }

    public function test_new_files_go_to_root_request_number_folder_with_the_name_kept()
    {
        Sanctum::actingAs($this->user('ADMIN'));
        $req = $this->request(1, 'RQ-20261214-000003');
        $body = ['request_id' => $req, 'storage' => 'server', 'files' => [['name' => 'Scan One.jpg'], ['name' => 'Scan One.jpg'], ['name' => '../../evil.php']]];
        $files = $this->postJson('/api/results/upload/presign', $body)->assertOk()->json('files');
        $this->assertSame('Gamma-Dental/RQ-20261214-000003/Scan_One.jpg', $files[0]['key']);
        $this->assertSame('Gamma-Dental/RQ-20261214-000003/Scan_One-2.jpg', $files[1]['key']); // same name in the batch: nothing overwritten
        $this->assertStringStartsWith('Gamma-Dental/RQ-20261214-000003/evil.php', $files[2]['key']);
        $this->assertStringEndsNotWith('.php', $files[2]['key']);
        // a name already stored is never reused: the next file of that name gets -2
        $path = \App\Services\ScanFileStorage::gateway()->path($files[0]['key']);
        @mkdir(dirname($path), 0777, true);
        file_put_contents($path, 'x');
        $again = $this->postJson('/api/results/upload/presign', ['files' => [['name' => 'Scan One.jpg']]] + $body)->assertOk()->json('files.0.key');
        $this->assertSame('Gamma-Dental/RQ-20261214-000003/Scan_One-2.jpg', $again);
        // the root folder can be renamed once, in the settings, for every storage
        config(['services.scan_files.folder' => 'My Center']);
        $this->assertSame('My-Center/RQ-20261214-000003/a.jpg', \App\Services\ScanFileStorage::newKey($req, 'a.jpg'));
    }

    public function test_a_key_belongs_to_its_own_request_folder_or_an_older_layout_only()
    {
        $a = $this->request(1, 'RQ-A');
        $b = $this->request(1, 'RQ-B');
        $S = \App\Services\ScanFileStorage::class;
        $this->assertTrue($S::keyBelongsToRequest($a, 'Gamma-Dental/RQ-A/x.jpg'));
        $this->assertTrue($S::keyBelongsToRequest($a, 'scan-results/' . $a . '/uuid-x.jpg'));
        $this->assertTrue($S::keyBelongsToRequest($a, 'dicom/' . $a . '/uuid-x.dcm'));
        $this->assertFalse($S::keyBelongsToRequest($a, 'Gamma-Dental/RQ-B/x.jpg'));
        $this->assertFalse($S::keyBelongsToRequest($a, 'scan-results/' . $b . '/x.jpg'));
        $this->assertFalse($S::keyBelongsToRequest($a, 'Gamma-Dental/RQ-A/../RQ-B/x.jpg'));
        $this->assertFalse($S::keyBelongsToRequest($a, 'Gamma-Dental/RQ-A'));
    }

    private function filed(int $req, string $key, string $name, string $storage = 'server', int $size = 10): ScanResults
    {
        return ScanResults::create([
            'request_id' => $req, 'file_name' => $name, 'file_ext' => pathinfo($name, PATHINFO_EXTENSION), 'storage' => $storage,
            's3_key' => $storage === 'gdrive' ? null : $key, 'size' => $size, 'file_id' => 'f:' . uniqid(),
        ]);
    }

    public function test_file_manager_shows_a_folder_tree_folder_contents_and_searches_both_names_and_request_numbers()
    {
        $a = $this->request(1, 'RQ-A');
        $b = $this->request(1, 'RQ-B');
        $this->filed($a, 'Gamma-Dental/RQ-A/pano.jpg', 'pano.jpg', 'server', 100);
        $this->filed($a, 'Gamma-Dental/RQ-A/DICOM/im1.dcm', 'im1.dcm', 'server', 50);
        $this->filed($b, 'Gamma-Dental/RQ-B/cbct.zip', 'cbct.zip', 'server', 900);
        $this->filed($b, 'scan-results/' . $b . '/old-photo.jpg', 'old-photo.jpg', 'server', 5);
        $this->filed($a, 'x', 'drive.mp4', 'gdrive', 7);
        Sanctum::actingAs($this->user('SUPER_ADMIN'));

        $tree = collect($this->getJson('/api/file-manager/tree?storage=server')->assertOk()->json('folders'))->keyBy('path');
        $this->assertSame('', $tree['Gamma-Dental']['parent']);
        $this->assertSame(3, $tree['Gamma-Dental']['files']);
        $this->assertSame('Gamma-Dental', $tree['Gamma-Dental/RQ-A']['parent']);
        $this->assertSame(2, $tree['Gamma-Dental/RQ-A']['files']);
        $this->assertSame('Gamma-Dental/RQ-A', $tree['Gamma-Dental/RQ-A/DICOM']['parent']);
        $this->assertTrue(isset($tree['scan-results/' . $b])); // an older folder still shows

        // the folder: its files on the right, its sub folders beside them
        $r = $this->getJson('/api/file-manager/contents?storage=server&path=Gamma-Dental/RQ-A')->assertOk();
        $this->assertSame(['pano.jpg'], array_column($r->json('files'), 'file_name'));
        $this->assertSame(['Gamma-Dental/RQ-A/DICOM'], array_column($r->json('folders'), 'path'));
        $this->assertSame('RQ-A', $r->json('files.0.rq_num'));

        // search by request number, by part of a file name, and for a folder name
        $this->assertSame(['pano.jpg', 'im1.dcm'], array_column($this->getJson('/api/file-manager/contents?storage=server&q=rq-a&sort=size&dir=desc')->json('files'), 'file_name'));
        $this->assertSame(['cbct.zip'], array_column($this->getJson('/api/file-manager/contents?storage=server&q=cbct')->json('files'), 'file_name'));
        $this->assertSame(['Gamma-Dental/RQ-B'], array_column($this->getJson('/api/file-manager/contents?storage=server&q=RQ-B')->json('folders'), 'path'));
        $this->assertSame([], $this->getJson('/api/file-manager/contents?storage=server&q=nothing-like-this')->json('files'));

        // Google Drive files are shown in the same layout
        $g = $this->getJson('/api/file-manager/contents?storage=gdrive&path=Gamma-Dental/RQ-A')->assertOk();
        $this->assertSame(['drive.mp4'], array_column($g->json('files'), 'file_name'));
        $this->getJson('/api/file-manager/contents?storage=server&path=a/../b')->assertStatus(422);
    }

    public function test_file_manager_is_for_admins_and_a_branch_admin_sees_only_its_own_branch()
    {
        $one = $this->request(1, 'RQ-ONE');
        $two = $this->request(2, 'RQ-TWO');
        $this->filed($one, 'Gamma-Dental/RQ-ONE/a.jpg', 'a.jpg');
        $this->filed($two, 'Gamma-Dental/RQ-TWO/b.jpg', 'b.jpg');
        Sanctum::actingAs($this->user('ADMIN', 2));
        $paths = array_column($this->getJson('/api/file-manager/tree?storage=server')->assertOk()->json('folders'), 'path');
        $this->assertContains('Gamma-Dental/RQ-TWO', $paths);
        $this->assertNotContains('Gamma-Dental/RQ-ONE', $paths);
        $this->assertSame(['b.jpg'], array_column($this->getJson('/api/file-manager/contents?storage=server&q=jpg')->json('files'), 'file_name'));
        foreach (['DOCTOR', 'RADIOLOGIST'] as $role) {
            Sanctum::actingAs($this->user($role, 1));
            $this->getJson('/api/file-manager/tree?storage=server')->assertStatus(403);
        }
    }

    public function test_owner_can_move_older_files_into_their_request_folders()
    {
        $req = $this->request(1, 'RQ-OLD');
        $old = $this->storedResult($req, 'abc-old_photo.jpg', 'photo-bytes');
        $old->forceFill(['file_name' => 'old photo.jpg'])->save();
        $dcm = $this->storedResult($req, 'a.dcm', 'dcm-bytes');
        $dcm->forceFill(['s3_key' => 'dicom/' . $req . '/uuid-a.dcm'])->save();
        $dpath = \App\Services\ScanFileStorage::gateway()->path('dicom/' . $req . '/uuid-a.dcm');
        @mkdir(dirname($dpath), 0777, true);
        file_put_contents($dpath, 'dcm-bytes');
        $already = $this->filed($req, 'Gamma-Dental/RQ-OLD/new.jpg', 'new.jpg');
        Sanctum::actingAs($this->user('ADMIN', 1));
        $this->postJson('/api/storage-files/reorganize', ['storage' => 'server'])->assertStatus(403); // owners only
        Sanctum::actingAs($this->user('SUPER_ADMIN'));
        $plan = $this->postJson('/api/storage-files/reorganize', ['storage' => 'server'])->assertOk()->json();
        $this->assertTrue($plan['dry_run']);
        $this->assertSame(2, $plan['to_move']);
        $this->assertSame('scan-results/' . $req . '/abc-old_photo.jpg', $old->fresh()->s3_key); // a dry run changes nothing
        $res = $this->postJson('/api/storage-files/reorganize', ['storage' => 'server', 'dry_run' => false])->assertOk()->json();
        $this->assertSame(2, $res['moved']);
        $this->assertSame([], $res['failed']);
        $g = \App\Services\ScanFileStorage::class;
        $this->assertSame('Gamma-Dental/RQ-OLD/old_photo.jpg', $old->fresh()->s3_key);
        $this->assertSame('photo-bytes', file_get_contents($g::gateway()->path($old->fresh()->s3_key)));
        $this->assertFileDoesNotExist($g::gateway()->path('scan-results/' . $req . '/abc-old_photo.jpg'));
        $this->assertSame('Gamma-Dental/RQ-OLD/DICOM/a.dcm', $dcm->fresh()->s3_key);
        $this->assertSame('dcm-bytes', file_get_contents($g::gateway()->path('Gamma-Dental/RQ-OLD/DICOM/a.dcm')));
        $this->assertSame('Gamma-Dental/RQ-OLD/new.jpg', $already->fresh()->s3_key);
        $this->assertSame(2, \App\Models\FileEvent::where('event', 'file_moved')->count());
        $this->assertSame(0, $this->postJson('/api/storage-files/reorganize', ['storage' => 'server'])->json('to_move')); // nothing left to move
        // the tree labels an older folder with its request number
        $tree = collect($this->getJson('/api/file-manager/tree?storage=server')->json('folders'));
        $this->assertNull($tree->firstWhere('legacy', true));
    }

    private function storedResult(int $req, string $name, ?string $content, ?int $dbSize = null, string $storage = 'server'): ScanResults
    {
        $key = 'scan-results/' . $req . '/' . $name;
        if ($content !== null) {
            $path = \App\Services\ScanFileStorage::gateway()->path($key);
            @mkdir(dirname($path), 0777, true);
            file_put_contents($path, $content);
        }
        return ScanResults::create([
            'request_id' => $req, 'file_name' => $name, 'file_ext' => pathinfo($name, PATHINFO_EXTENSION), 'storage' => $storage,
            's3_key' => $key, 'size' => $dbSize ?? strlen((string) $content), 'file_id' => 'f:' . uniqid(),
        ]);
    }

    public function test_storage_check_finds_missing_wrong_size_unknown_and_unfinished_files()
    {
        $req = $this->request();
        $this->storedResult($req, 'ok.jpg', str_repeat('a', 100));
        $bad = $this->storedResult($req, 'bad.jpg', str_repeat('b', 50), 999);
        $gone = $this->storedResult($req, 'gone.jpg', null, 3);
        $dir = dirname(\App\Services\ScanFileStorage::gateway()->path('scan-results/' . $req . '/x'));
        file_put_contents($dir . '/stranger.bin', 'nobody');
        foreach (['old.dcm.part' => 10 * 86400, 'live.dcm.part' => 10 * 86400, 'fresh.dcm.part' => 0] as $name => $age) {
            file_put_contents($dir . '/' . $name, str_repeat('p', 10));
            touch($dir . '/' . $name, time() - $age);
        }
        $this->job(['scan_request_id' => $req, 'remote_ref' => 'scan-results/' . $req . '/live.dcm']); // a running upload owns live.dcm.part

        Sanctum::actingAs($this->user('ADMIN', 2)); // only the main branch / owners may check the whole storage
        $this->postJson('/api/storage-files/check', ['storage' => 'server'])->assertStatus(403);

        Sanctum::actingAs($this->user('SUPER_ADMIN'));
        $r = $this->postJson('/api/storage-files/check', ['storage' => 'server'])->assertOk();
        $r->assertJsonPath('summary.ok', 1)->assertJsonPath('summary.missing', 1)->assertJsonPath('summary.mismatch', 1)
            ->assertJsonPath('summary.orphans', 1)->assertJsonPath('summary.partials', 3)->assertJsonPath('summary.listed', true);
        $this->assertSame($gone->id, $r->json('missing.0.id'));
        $this->assertSame([$bad->id, 999, 50], [$r->json('mismatch.0.id'), $r->json('mismatch.0.expected'), $r->json('mismatch.0.found')]);
        $this->assertStringEndsWith('stranger.bin', $r->json('orphans.0.key'));
        $live = collect($r->json('partials'))->firstWhere('key', 'scan-results/' . $req . '/live.dcm.part');
        $this->assertTrue($live['active']);

        // the page lists files with what the check found
        $list = $this->getJson('/api/storage-files?storage=server&per_page=10')->assertOk()->assertJsonPath('meta.total', 3)->json('data');
        $states = collect($list)->pluck('state', 'file_name')->all();
        ksort($states);
        $this->assertSame(['bad.jpg' => 'size', 'gone.jpg' => 'missing', 'ok.jpg' => 'ok'], $states);
        $this->getJson('/api/storage-files?storage=server&state=missing')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.file_name', 'gone.jpg');
        $sum = collect($this->getJson('/api/storage-files/summary')->assertOk()->json('storages'))->keyBy('storage');
        $this->assertSame(3, $sum['server']['files']);
        $this->assertSame(1, $sum['server']['check']['missing']);

        // clean up: only owners; an old unfinished upload goes, the running one and the fresh one stay
        Sanctum::actingAs($this->user('ADMIN'));
        $this->postJson('/api/storage-files/clean-partials', ['days' => 7])->assertStatus(403);
        Sanctum::actingAs($this->user('DEVELOPER'));
        $this->postJson('/api/storage-files/clean-partials', ['days' => 7])->assertOk()->assertJsonPath('removed', 1);
        $this->assertFileDoesNotExist($dir . '/old.dcm.part');
        $this->assertFileExists($dir . '/live.dcm.part');
        $this->assertFileExists($dir . '/fresh.dcm.part');
        $this->assertSame(['storage_checked', 'partials_removed'], \App\Models\FileEvent::withoutGlobalScopes()->whereIn('event', ['storage_checked', 'partials_removed'])->orderBy('id')->pluck('event')->all());
    }

    public function test_storage_files_list_is_limited_to_the_branch_and_to_the_chosen_storage()
    {
        $r1 = $this->request(1, 'RQ-A');
        $r2 = $this->request(2, 'RQ-B');
        $this->storedResult($r1, 'main.jpg', 'm');
        $this->storedResult($r2, 'second.jpg', 's');
        $this->storedResult($r2, 'cloud.jpg', null, 5, 's3');
        Sanctum::actingAs($this->user('ADMIN', 2));
        $this->getJson('/api/storage-files?storage=server')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.file_name', 'second.jpg')->assertJsonPath('data.0.rq_num', 'RQ-B');
        $this->getJson('/api/storage-files?storage=s3')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/storage-files?storage=nope')->assertStatus(422);
        Sanctum::actingAs($this->user('SUPER_ADMIN'));
        $this->getJson('/api/storage-files?storage=server')->assertOk()->assertJsonPath('meta.total', 2);
        Sanctum::actingAs($this->user('DOCTOR'));
        $this->getJson('/api/storage-files?storage=server')->assertStatus(403);
    }

    /* ------------------------------------------------------------ location badges and "Copy to Google Drive" */

    private function results(int $requestId): array
    {
        $m = new \ReflectionMethod(\App\Http\Controllers\Api\ScanRequestsController::class, 'requestResults');
        $m->setAccessible(true);
        return $m->invoke(new \App\Http\Controllers\Api\ScanRequestsController(), $requestId)->all();
    }

    public function test_copies_endpoint_creates_refuses_duplicates_and_logs()
    {
        $req = $this->request(1, 'RQ-9');
        $row = $this->storedResult($req, 'a.mp4', 'abc');
        $admin = $this->user('ADMIN');
        Sanctum::actingAs($admin);
        $body = ['storage' => 'gdrive', 'file_id' => 'DRIVEID1', 'folder_id' => 'FOLD', 'size' => 3];
        $this->postJson('/api/results/' . $row->id . '/copies', $body)->assertStatus(201)
            ->assertJsonPath('copy.storage', 'gdrive')->assertJsonPath('copy.link', 'https://drive.google.com/file/d/DRIVEID1/view')->assertJsonPath('copy.label', 'Google Drive');
        $this->assertSame(1, DB::table('file_copies')->where('scan_result_id', $row->id)->count());
        $this->assertSame($admin->id, (int) DB::table('file_copies')->value('created_by'));
        $this->assertSame('file_copied', $this->lastEvent('file_copied')->event);
        $this->postJson('/api/results/' . $row->id . '/copies', ['file_id' => 'OTHER'] + $body)->assertStatus(409);
        $this->assertSame(1, DB::table('file_copies')->count());
        // bad input
        $this->postJson('/api/results/' . $row->id . '/copies', ['storage' => 'dropbox', 'file_id' => 'x'])->assertStatus(422);
        $this->postJson('/api/results/' . $row->id . '/copies', ['storage' => 'gdrive'])->assertStatus(422);
        // a file that is already on Drive has nothing to copy
        $drive = ScanResults::create(['request_id' => $req, 'file_name' => 'd.jpg', 'storage' => 'gdrive', 'file_id' => 'DRV']);
        $this->postJson('/api/results/' . $drive->id . '/copies', $body)->assertStatus(422);
        $this->postJson('/api/results/99999/copies', $body)->assertStatus(404);
    }

    public function test_copies_endpoint_permissions_and_branch_scope()
    {
        $req = $this->request(1);
        $row = $this->storedResult($req, 'a.jpg', 'abc');
        $body = ['storage' => 'gdrive', 'file_id' => 'X1'];
        Sanctum::actingAs($this->user('DOCTOR'));
        $this->postJson('/api/results/' . $row->id . '/copies', $body)->assertStatus(403);
        Sanctum::actingAs($this->user('RADIOLOGIST', 1));
        $this->postJson('/api/results/' . $row->id . '/copies', $body)->assertStatus(403);
        Sanctum::actingAs($this->user('ADMIN', 2)); // an admin of another branch cannot see this request
        $this->postJson('/api/results/' . $row->id . '/copies', $body)->assertStatus(404);
        $this->getJson('/api/results/' . $row->id . '/source')->assertStatus(404);
        $this->assertSame(0, DB::table('file_copies')->count());
        Sanctum::actingAs($this->user('ADMIN', 1));
        $this->postJson('/api/results/' . $row->id . '/copies', $body)->assertStatus(201);
        $this->postJson('/api/results/' . $row->id . '/copies', ['storage' => 'gdrive', 'file_id' => 'X2'])->assertStatus(409);
        $this->assertSame(0, \App\Models\FileEvent::withoutGlobalScopes()->where('event', 'file_copy_failed')->count());
    }

    public function test_the_file_list_says_where_each_file_is_and_lists_copies()
    {
        $req = $this->request(1, 'RQ-LOC');
        $host = $this->storedResult($req, 'h.mp4', 'abc');
        $drive = ScanResults::create(['request_id' => $req, 'file_name' => 'd.jpg', 'file_ext' => 'jpg', 'storage' => 'gdrive', 'file_id' => 'DRV1']);
        config(['filesystems.disks.s3' => ['driver' => 's3', 'key' => 'k', 'secret' => 's', 'region' => 'us-east-1', 'bucket' => 'b']]);
        $s3 = $this->storedResult($req, 's.mp4', null, 5, 's3');
        $clinicRow = ScanResults::create(['request_id' => $req, 'file_name' => 'c.dcm', 'file_ext' => 'dcm', 'storage' => 'clinic', 'file_id' => 'c:1', 's3_key' => 'k/c.dcm', 'size' => 1]);
        Sanctum::actingAs($this->user('ADMIN'));
        $this->postJson('/api/results/' . $host->id . '/copies', ['storage' => 'gdrive', 'file_id' => 'COPY9'])->assertStatus(201);
        $by = collect($this->results($req))->keyBy('file_name');
        // the original place first, then the copy
        $this->assertSame(['server', 'gdrive'], array_column($by['h.mp4']['locations'], 'type'));
        $this->assertSame(['Hosting server', 'Google Drive'], array_column($by['h.mp4']['locations'], 'label'));
        $this->assertSame([true, false], array_column($by['h.mp4']['locations'], 'primary'));
        $this->assertSame('https://drive.google.com/file/d/COPY9/view', $by['h.mp4']['copies'][0]['link']);
        $this->assertSame('Gamma-Dental/RQ-LOC', $by['h.mp4']['folder_path']);
        $this->assertFalse($by['h.mp4']['can_copy_to_drive'], 'already copied');
        // a Drive file: one badge, nothing to copy
        $this->assertSame(['gdrive'], array_column($by['d.jpg']['locations'], 'type'));
        $this->assertFalse($by['d.jpg']['can_copy_to_drive']);
        // S3 and a clinic file that cannot be read from here
        $this->assertSame(['s3'], array_column($by['s.mp4']['locations'], 'type'));
        $this->assertTrue($by['s.mp4']['can_copy_to_drive']);
        $this->assertSame(['clinic'], array_column($by['c.dcm']['locations'], 'type'));
        $this->assertFalse($by['c.dcm']['can_copy_to_drive'], 'a clinic-only file is not reachable from the online server');
        // a hosting-server file with no copy can be copied
        $plain = $this->storedResult($req, 'p.jpg', 'x');
        $this->assertTrue(collect($this->results($req))->firstWhere('file_name', 'p.jpg')['can_copy_to_drive']);
    }

    public function test_a_clinic_pc_shows_the_clinic_badge_next_to_the_online_one_and_can_copy_what_it_holds()
    {
        $row = $this->clinicFile(['storage' => 's3', 'pushed_at' => now(), 's3_key' => 'Gamma-Dental/x/f.dcm']);
        Sanctum::actingAs($this->user('ADMIN'));
        $r = collect($this->results($row->request_id))->first();
        $this->assertSame(['s3', 'clinic'], array_column($r['locations'], 'type'));
        $this->assertTrue($r['can_copy_to_drive']);
        // the address given out for reading is this PC's own gateway, not the online storage
        $url = $this->getJson('/api/results/' . $row->id . '/source')->assertOk()->json('url');
        $this->assertStringContainsString('/files-gateway', $url);
        // only at the clinic and not online yet
        $only = $this->clinicFile();
        $r2 = collect($this->results($only->request_id))->first();
        $this->assertSame(['clinic'], array_column($r2['locations'], 'type'));
        $this->assertTrue($r2['can_copy_to_drive']);
    }

    public function test_source_gives_a_fresh_signed_address_and_the_size()
    {
        $req = $this->request();
        $row = $this->storedResult($req, 'big.mp4', str_repeat('z', 5000));
        Sanctum::actingAs($this->user('ADMIN'));
        $a = $this->getJson('/api/results/' . $row->id . '/source')->assertOk()->assertJsonPath('size', 5000)->assertJsonPath('name', 'big.mp4');
        parse_str(parse_url($a->json('url'), PHP_URL_QUERY), $q);
        $this->assertSame('scan-results/' . $req . '/big.mp4', $q['k']);
        $this->assertGreaterThan(time() + 50 * 60, (int) $q['e'], 'long enough for a big copy');
        // the signed address works with a Range request
        [$status, $h] = \App\Services\ScanFileStorage::gateway()->handle('GET', $q, 'bytes=10-19');
        $this->assertSame(206, $status);
        $this->assertSame('bytes 10-19/5000', $h['Content-Range']);
        // after it expired, asking again gives a different, working address
        sleep(1);
        $b = $this->getJson('/api/results/' . $row->id . '/source')->assertOk()->json('url');
        parse_str(parse_url($b, PHP_URL_QUERY), $q2);
        $this->assertGreaterThanOrEqual((int) $q['e'], (int) $q2['e']);
        // Google Drive file and a missing file
        $drive = ScanResults::create(['request_id' => $req, 'file_name' => 'd.jpg', 'storage' => 'gdrive', 'file_id' => 'D']);
        $this->getJson('/api/results/' . $drive->id . '/source')->assertStatus(422);
        $gone = $this->storedResult($req, 'gone.mp4', null, 0);
        $gone->forceFill(['size' => null])->save();
        $this->getJson('/api/results/' . $gone->id . '/source')->assertStatus(404);
        $this->getJson('/api/results/99999/source')->assertStatus(404);
    }

    public function test_source_is_refused_to_people_who_cannot_see_the_request()
    {
        $req = $this->request(1);
        $row = $this->storedResult($req, 'a.jpg', 'abc');
        Sanctum::actingAs($this->user('ADMIN', 2));
        $this->getJson('/api/results/' . $row->id . '/source')->assertStatus(404);
        Sanctum::actingAs($this->user('RADIOLOGIST', 1));
        $this->getJson('/api/results/' . $row->id . '/source')->assertStatus(403);
        auth()->guard('web')->logout();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/results/' . $row->id . '/source')->assertStatus(401);
    }

    public function test_a_copy_job_is_marked_shown_on_its_own_and_its_failure_is_logged()
    {
        $req = $this->request(1);
        $row = $this->storedResult($req, 'v.mp4', 'abc');
        Sanctum::actingAs($this->user('ADMIN'));
        $res = $this->postJson('/api/uploads', ['request_id' => $req, 'destination' => 'gdrive', 'scan_result_id' => $row->id, 'files' => [['name' => 'v.mp4', 'size' => 3]]])->assertStatus(201);
        $this->assertTrue($res->json('jobs.0.is_copy'));
        $this->assertSame($row->id, $res->json('jobs.0.scan_result_id'));
        $id = $res->json('jobs.0.id');
        // a copy of a Drive file, or to another place, is refused
        $d = ScanResults::create(['request_id' => $req, 'file_name' => 'd.jpg', 'storage' => 'gdrive', 'file_id' => 'D']);
        $this->postJson('/api/uploads', ['request_id' => $req, 'destination' => 'gdrive', 'scan_result_id' => $d->id, 'files' => [['name' => 'd.jpg']]])->assertStatus(422);
        $this->postJson('/api/uploads', ['request_id' => $req, 'destination' => 'server', 'scan_result_id' => $row->id, 'files' => [['name' => 'v.mp4']]])->assertStatus(422);
        // the file list shows it as a copy, not as the file's own upload
        $this->putJson("/api/uploads/$id", ['status' => 'uploading'])->assertOk();
        $item = collect($this->results($req))->firstWhere('file_name', 'v.mp4');
        $this->assertSame('uploading', $item['copy_job']['status']);
        $this->assertNull($item['transfer']);
        // failure is on the record as a failed copy
        $this->putJson("/api/uploads/$id", ['status' => 'failed', 'error' => 'S3 would not let the browser read this file.'])->assertOk();
        $e = $this->lastEvent('file_copy_failed');
        $this->assertSame([$row->id, 'S3 would not let the browser read this file.'], [(int) $e->scan_result_id, $e->detail]);
        $this->assertSame(0, \App\Models\FileEvent::withoutGlobalScopes()->where('event', 'upload_failed')->count());
        $this->assertArrayHasKey('file_copied', \App\Services\FileLog::EVENTS);
        $this->assertArrayHasKey('file_copy_failed', \App\Services\FileLog::EVENTS);
        Sanctum::actingAs($this->user('SUPER_ADMIN'));
        $this->getJson('/api/file-log?event=file_copy_failed,file_copied')->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_deleting_for_good_removes_the_copy_records_but_not_the_drive_copy()
    {
        $req = $this->request();
        $row = $this->storedResult($req, 'gone.jpg', 'abc');
        $other = $this->storedResult($req, 'stay.jpg', 'abc');
        Sanctum::actingAs($this->user('ADMIN'));
        $this->postJson('/api/results/' . $row->id . '/copies', ['storage' => 'gdrive', 'file_id' => 'G1'])->assertStatus(201);
        $this->postJson('/api/results/' . $other->id . '/copies', ['storage' => 'gdrive', 'file_id' => 'G2'])->assertStatus(201);
        Http::fake(); // nothing may be sent to Google
        $this->postJson('/api/results/' . $row->id . '/delete', [])->assertOk(); // only removed from the request: record stays
        $this->assertSame(2, DB::table('file_copies')->count());
        $this->postJson('/api/results/' . $row->id . '/delete', ['permanent' => true])->assertOk()->assertJsonPath('purged', true);
        $this->assertSame(['G2'], DB::table('file_copies')->pluck('file_id')->all());
        Http::assertNothingSent();
        // forceDelete from anywhere cleans up too
        ScanResults::find($other->id)->forceDelete();
        $this->assertSame(0, DB::table('file_copies')->count());
    }

    public function test_a_clinic_pc_accepts_a_browser_copy_to_google_drive_of_its_own_file_and_nothing_else_for_gdrive()
    {
        $row = $this->clinicFile();
        Sanctum::actingAs($this->user('ADMIN'));
        $f = [['name' => 'f.dcm', 'size' => 4096]];
        $this->postJson('/api/uploads', ['request_id' => $row->request_id, 'destination' => 'gdrive', 'files' => $f])->assertStatus(422); // a plain upload still goes to the clinic server only
        $this->postJson('/api/uploads', ['request_id' => $row->request_id, 'destination' => 's3', 'scan_result_id' => $row->id, 'files' => $f])->assertStatus(422);
        $r = $this->postJson('/api/uploads', ['request_id' => $row->request_id, 'destination' => 'gdrive', 'scan_result_id' => $row->id, 'files' => $f])->assertStatus(201);
        $this->assertTrue($r->json('jobs.0.is_copy'));
        $this->assertSame('clinic', $r->json('jobs.0.origin'));
        // the copy record is made against the clinic's own row, and the clinic's list shows it
        $this->postJson('/api/results/' . $row->id . '/copies', ['storage' => 'gdrive', 'file_id' => 'CL1'])->assertStatus(201);
        $item = collect($this->results($row->request_id))->first();
        $this->assertSame(['clinic', 'gdrive'], array_column($item['locations'], 'type'));
        $this->assertFalse($item['can_copy_to_drive']);
    }
}
