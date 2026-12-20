<?php

namespace Tests\Feature;

use App\Models\FileEvent;
use App\Models\User;
use App\Services\S3Check;
use App\Services\ScanFileStorage;
use App\Support\Integrations;
use Aws\CommandInterface;
use Aws\Exception\AwsException;
use Aws\Result;
use Aws\S3\S3Client;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** An S3 check whose "AWS" is a script: command name => Result | AwsException | Closure. Every command is recorded. */
class FakeS3Check extends S3Check
{
    public static $log = [];
    public static $script = [];

    public function makeClient(array $c): S3Client
    {
        return new S3Client([
            'version' => 'latest', 'region' => $c['region'] ?: 'eu-north-1',
            'credentials' => ['key' => $c['key'], 'secret' => $c['secret']],
            'handler' => function (CommandInterface $cmd, $req) {
                self::$log[] = $cmd->getName() . ':' . ($cmd['Key'] ?? '');
                $r = self::$script[$cmd->getName()] ?? new Result([]);
                if ($r instanceof \Closure) $r = $r($cmd);
                return $r instanceof \Throwable ? Create::rejectionFor($r) : Create::promiseFor($r);
            },
        ]);
    }

    public static function err(string $code, int $http, array $headers = [], string $msg = ''): AwsException
    {
        return new AwsException($msg ?: $code, new \Aws\Command('X'), ['code' => $code, 'response' => new Response($http, $headers), 'message' => $msg ?: $code]);
    }

    public static function names(): array
    {
        return array_map(fn ($x) => explode(':', $x)[0], self::$log);
    }
}

class S3SettingsTest extends TestCase
{
    const KEY = 'AKIAIOSFODNN7EXAMPLE';
    const SECRET = 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY';
    const BUCKET = 'gammadentalscan-969121388070-eu-north-1-an';

    protected function setUp(): void
    {
        parent::setUp();
        config(['permission.testing' => true, 'permission.column_names.team_foreign_key' => 'team_id']);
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
        Schema::create('scan_requests', function ($t) {
            $t->bigIncrements('id');
            $t->unsignedBigInteger('branch_id')->nullable();
            $t->string('rq_num')->default('RQ-0');
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('app_settings', function ($t) {
            $t->string('key')->primary();
            $t->text('value')->nullable();
            $t->timestamps();
        });
        (include database_path('migrations/2026_12_24_000001_create_file_events.php'))->up();
        DB::table('branches')->insert([['id' => 1, 'name' => 'Main', 'code' => 'MAIN', 'is_main' => 1, 'active' => 1]]);
        foreach (['SUPER_ADMIN', 'DEVELOPER', 'ADMIN', 'RADIOLOGIST', 'CASHIER', 'DOCTOR'] as $r) {
            Role::create(['name' => $r, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Cache::flush();
        config(['app.key' => 'base64:' . base64_encode(str_repeat('k', 32)), 'app.url' => 'https://dental.test']);
        $this->blankEnv();
        Integrations::resetOriginals();
        FakeS3Check::$log = [];
        FakeS3Check::$script = [];
        $this->app->bind(S3Check::class, fn () => new FakeS3Check());
    }

    private function blankEnv(): void
    {
        config(['filesystems.disks.s3.key' => null, 'filesystems.disks.s3.secret' => null, 'filesystems.disks.s3.region' => null,
            'filesystems.disks.s3.bucket' => null, 'filesystems.disks.s3.endpoint' => null, 'filesystems.disks.s3.use_path_style_endpoint' => false]);
        Storage::forgetDisk('s3');
    }

    private function user(string $role): User
    {
        $u = User::create(['name' => $role . uniqid(), 'email' => uniqid() . '@t.test', 'password' => 'x']);
        $u->assignRole($role);
        return $u->refresh();
    }

    private function owner(): void
    {
        Sanctum::actingAs($this->user('SUPER_ADMIN'));
    }

    private function form(array $o = []): array
    {
        return $o + ['bucket' => self::BUCKET, 'region' => 'eu-north-1', 'key' => self::KEY, 'secret' => self::SECRET];
    }

    private function save(array $o = [])
    {
        return $this->putJson('/api/storage-settings/s3', $this->form($o));
    }

    /** Make the next "request" start fresh: config back to a blank .env, then the boot-time overlay. */
    private function newRequest(): void
    {
        $this->blankEnv();
        Integrations::resetOriginals();
        Integrations::apply();
    }

    private function byId(array $checks): array
    {
        $o = [];
        foreach ($checks as $c) $o[$c['id']] = $c;
        return $o;
    }

    private function okScript(): void
    {
        FakeS3Check::$script = [
            'GetBucketLocation' => new Result(['LocationConstraint' => 'eu-north-1']),
            'GetBucketCors' => new Result(['CORSRules' => [[
                'AllowedOrigins' => ['https://dental.test'], 'AllowedMethods' => ['GET', 'HEAD', 'PUT'],
                'AllowedHeaders' => ['Range', '*'], 'ExposeHeaders' => ['Content-Range', 'ETag'],
            ]]]),
        ];
        Http::fake(['*' => Http::response('ok', 200)]);
    }

    private function runTest(array $o = []): array
    {
        return $this->byId($this->postJson('/api/storage-settings/s3/test', $this->form($o + ['origin' => 'https://dental.test']))->assertOk()->json('checks'));
    }

    /* ------------------------------------------------------------ access */

    public function test_only_owners_may_use_it()
    {
        $calls = [
            ['getJson', '/api/storage-settings/s3', []],
            ['putJson', '/api/storage-settings/s3', $this->form()],
            ['postJson', '/api/storage-settings/s3/test', $this->form()],
            ['deleteJson', '/api/storage-settings/s3', []],
        ];
        foreach (['SUPER_ADMIN' => 200, 'DEVELOPER' => 200, 'ADMIN' => 403, 'RADIOLOGIST' => 403, 'CASHIER' => 403, 'DOCTOR' => 403] as $role => $want) {
            Sanctum::actingAs($this->user($role));
            foreach ($calls as [$m, $url, $body]) {
                $this->okScript();
                $this->{$m}($url, $body)->assertStatus($want);
            }
            if ($want === 403) $this->assertSame(0, DB::table('app_settings')->count(), $role . ' must not store anything');
        }
    }

    public function test_guest_is_refused()
    {
        $this->getJson('/api/storage-settings/s3')->assertStatus(401);
        $this->putJson('/api/storage-settings/s3', $this->form())->assertStatus(401);
        $this->postJson('/api/storage-settings/s3/test', $this->form())->assertStatus(401);
        $this->deleteJson('/api/storage-settings/s3')->assertStatus(401);
    }

    /* ------------------------------------------------------------ storing */

    public function test_state_never_exposes_key_or_secret_and_stores_them_encrypted()
    {
        $this->owner();
        $r = $this->save();
        $r->assertOk()->assertJson(['bucket' => self::BUCKET, 'region' => 'eu-north-1', 'key_hint' => 'MPLE', 'has_secret' => true, 'source' => 'app']);
        foreach ([$r->getContent(), $this->getJson('/api/storage-settings/s3')->getContent(), $this->getJson('/api/storage-settings')->getContent()] as $body) {
            $this->assertStringNotContainsString(self::KEY, $body);
            $this->assertStringNotContainsString(self::SECRET, $body);
            $this->assertStringNotContainsString('wJalrXUtnFEMI', $body);
        }
        foreach (['key', 'secret'] as $f) {
            $raw = DB::table('app_settings')->where('key', 'int.s3.' . $f)->value('value');
            $this->assertStringNotContainsString('AKIA', $raw);
            $this->assertStringNotContainsString('wJalr', $raw);
            $this->assertNotSame('', \Illuminate\Support\Facades\Crypt::decryptString($raw));
        }
    }

    public function test_blank_secret_and_key_keep_the_stored_ones()
    {
        $this->owner();
        $this->save()->assertOk();
        $this->save(['key' => '', 'secret' => '', 'region' => 'eu-west-1'])->assertOk()->assertJson(['region' => 'eu-west-1', 'key_hint' => 'MPLE', 'has_secret' => true]);
        $this->newRequest();
        $this->assertSame(self::SECRET, config('filesystems.disks.s3.secret'));
        $this->assertSame(self::KEY, config('filesystems.disks.s3.key'));
        $this->assertSame('eu-west-1', config('filesystems.disks.s3.region'));
    }

    public function test_remove_clears_saved_settings_and_falls_back_to_env()
    {
        config(['filesystems.disks.s3.bucket' => 'env-bucket', 'filesystems.disks.s3.region' => 'us-east-1', 'filesystems.disks.s3.key' => 'ENVKEY1234', 'filesystems.disks.s3.secret' => 'envsecret']);
        $this->owner();
        $this->getJson('/api/storage-settings/s3')->assertJson(['source' => 'env', 'bucket' => 'env-bucket']);
        $this->save()->assertJson(['source' => 'app']);
        $this->assertSame(self::BUCKET, config('filesystems.disks.s3.bucket'));
        $this->deleteJson('/api/storage-settings/s3')->assertOk()->assertJson(['source' => 'env', 'bucket' => 'env-bucket', 'key_hint' => '1234']);
        $this->assertSame(0, DB::table('app_settings')->where('key', 'like', 'int.s3.%')->count());
        $this->assertSame('envsecret', config('filesystems.disks.s3.secret'));
    }

    public function test_remove_without_env_means_not_configured()
    {
        $this->owner();
        $this->save()->assertOk();
        $this->deleteJson('/api/storage-settings/s3')->assertOk()->assertJson(['source' => 'none', 'configured' => false, 'has_secret' => false, 'key_hint' => null]);
        $this->assertFalse(ScanFileStorage::configured('s3'));
    }

    public function test_unreadable_saved_secret_is_reported_not_a_500()
    {
        $this->owner();
        $this->save()->assertOk();
        // the server APP_KEY changed after the secret was saved
        $this->app->singleton('encrypter', fn () => new \Illuminate\Encryption\Encrypter(str_repeat('z', 32), 'AES-256-CBC'));
        \Illuminate\Support\Facades\Facade::clearResolvedInstance('encrypter');
        $this->newRequest();
        $res = $this->getJson('/api/storage-settings/s3');
        $res->assertOk()->assertJson(['decrypt_failed' => true, 'has_secret' => false, 'configured' => false]);
        $this->assertStringContainsString('Enter the access key id and secret again', $res->json('message'));
        $this->assertStringNotContainsString(self::SECRET, $res->getContent());
        // entering them again repairs it
        $this->save()->assertOk()->assertJson(['decrypt_failed' => false, 'has_secret' => true, 'configured' => true]);
    }

    public function test_bucket_and_other_fields_are_validated()
    {
        $this->owner();
        foreach (['مجموعة-الأشعة', 'Upper-Case', 'ab', 'has space', 'a..b-bucket', '-start-bucket', 'end-bucket-', '192.168.1.1', 'under_score', str_repeat('a', 64), "evil\nbucket", 'bucket/../x'] as $b) {
            $this->save(['bucket' => $b])->assertStatus(422)->assertJsonValidationErrors('bucket');
        }
        $this->save(['region' => 'Europe North'])->assertStatus(422)->assertJsonValidationErrors('region');
        $this->save(['region' => 'مصر'])->assertStatus(422)->assertJsonValidationErrors('region');
        $this->save(['key' => 'AKIA key'])->assertStatus(422)->assertJsonValidationErrors('key');
        $this->save(['key' => 'مفتاح'])->assertStatus(422)->assertJsonValidationErrors('key');
        $this->save(['secret' => 'has space'])->assertStatus(422)->assertJsonValidationErrors('secret');
        $this->save(['endpoint' => 'not a url'])->assertStatus(422)->assertJsonValidationErrors('endpoint');
        $this->postJson('/api/storage-settings/s3/test', $this->form(['bucket' => 'مجموعة']))->assertStatus(422);
        $this->assertSame(0, DB::table('app_settings')->count());
        foreach (['my-bucket', 'a.b.c-d', 'abc', self::BUCKET] as $b) {
            $this->save(['bucket' => $b])->assertOk();
        }
    }

    /* ------------------------------------------------------------ runtime overlay */

    public function test_saved_settings_make_s3_work_everywhere_without_env()
    {
        $this->assertFalse(ScanFileStorage::configured('s3'));
        $this->owner();
        $this->save(['endpoint' => 'http://127.0.0.1:19999', 'path_style' => true])->assertOk();
        $this->newRequest(); // a later request: .env empty, only the boot overlay
        $this->assertTrue(ScanFileStorage::configured('s3'));
        $this->assertTrue(ScanFileStorage::s3Configured());
        $this->assertSame(true, config('filesystems.disks.s3.use_path_style_endpoint'));
        $this->assertSame('eu-north-1', Storage::disk('s3')->getClient()->getRegion());
        $url = ScanFileStorage::presignGet('s3', 'Gamma-Dental/RQ-1/a.dcm', 'a.dcm', false);
        $this->assertNotNull($url);
        $this->assertStringStartsWith('http://127.0.0.1:19999/' . self::BUCKET . '/Gamma-Dental/RQ-1/a.dcm?', $url);
        $this->assertStringContainsString('X-Amz-Credential=' . self::KEY, $url);
        $put = ScanFileStorage::presignPut('s3', 'Gamma-Dental/RQ-1/b.dcm', 'application/dicom');
        $this->assertStringContainsString('/' . self::BUCKET . '/Gamma-Dental/RQ-1/b.dcm', $put['url']);
    }

    public function test_saving_applies_in_the_same_request_too()
    {
        $this->owner();
        $this->save()->assertOk();
        $this->assertTrue(ScanFileStorage::configured('s3'));
        $this->assertSame('eu-north-1', Storage::disk('s3')->getClient()->getRegion());
    }

    public function test_boot_overlay_never_breaks_without_the_table()
    {
        Schema::drop('app_settings');
        Integrations::apply(); // must not throw
        $this->assertFalse(ScanFileStorage::configured('s3'));
    }

    /* ------------------------------------------------------------ test connection */

    public function test_connection_all_good()
    {
        $this->owner();
        $this->okScript();
        $res = $this->postJson('/api/storage-settings/s3/test', $this->form(['origin' => 'https://dental.test']))->assertOk();
        $this->assertTrue($res->json('all_ok'));
        $c = $this->byId($res->json('checks'));
        foreach (['credentials', 'bucket', 'write', 'read', 'delete', 'cors'] as $id) $this->assertSame('ok', $c[$id]['status'], $id);
        $this->assertSame('info', $c['public']['status']);
        $this->assertSame(['GetBucketLocation', 'PutObject', 'DeleteObject', 'GetBucketCors'], FakeS3Check::names());
        foreach (FakeS3Check::$log as $l) {
            if (strpos($l, 'PutObject') === 0) $this->assertMatchesRegularExpression('#^PutObject:Gamma-Dental/_connection-test/[a-z0-9]+\.txt$#', $l);
        }
        $this->assertStringNotContainsString(self::SECRET, $res->getContent());
        $this->assertStringNotContainsString(self::KEY, $res->getContent());
        $this->assertSame(1, FileEvent::where('event', 'storage_settings_tested')->count());
        $this->assertSame('All checks passed', FileEvent::where('event', 'storage_settings_tested')->value('detail'));
    }

    public function test_connection_bad_credentials()
    {
        $this->owner();
        FakeS3Check::$script = ['GetBucketLocation' => FakeS3Check::err('InvalidAccessKeyId', 403)];
        $c = $this->runTest();
        $this->assertSame('fail', $c['credentials']['status']);
        $this->assertStringContainsString('does not know this access key', $c['credentials']['message']);
        $this->assertNotSame('', $c['credentials']['fix']);
        $this->assertSame('skip', $c['write']['status']);
        $this->assertSame(['GetBucketLocation'], FakeS3Check::names()); // nothing is written with a refused key
        FakeS3Check::$script = ['GetBucketLocation' => FakeS3Check::err('SignatureDoesNotMatch', 403)];
        $this->assertStringContainsString('secret access key does not match', $this->runTest()['credentials']['message']);
    }

    public function test_connection_wrong_region_says_which_region()
    {
        $this->owner();
        FakeS3Check::$script = ['GetBucketLocation' => new Result(['LocationConstraint' => 'eu-west-1'])];
        $c = $this->runTest();
        $this->assertSame('ok', $c['credentials']['status']);
        $this->assertSame('fail', $c['bucket']['status']);
        $this->assertStringContainsString('eu-west-1', $c['bucket']['message']);
        $this->assertStringContainsString('Change the region to eu-west-1', $c['bucket']['fix']);
        // the redirect form of the same problem
        FakeS3Check::$script = ['GetBucketLocation' => FakeS3Check::err('PermanentRedirect', 301, ['x-amz-bucket-region' => 'us-east-2'])];
        $c = $this->runTest();
        $this->assertSame('fail', $c['bucket']['status']);
        $this->assertStringContainsString('us-east-2', $c['bucket']['message']);
        // the 400 "expecting" form
        FakeS3Check::$script = ['GetBucketLocation' => FakeS3Check::err('AuthorizationHeaderMalformed', 400, [], "the region 'eu-north-1' is wrong; expecting 'ap-south-1'")];
        $this->assertStringContainsString('ap-south-1', $this->runTest()['bucket']['message']);
    }

    public function test_connection_missing_bucket()
    {
        $this->owner();
        FakeS3Check::$script = ['GetBucketLocation' => FakeS3Check::err('NoSuchBucket', 404)];
        $c = $this->runTest();
        $this->assertSame('ok', $c['credentials']['status']);
        $this->assertSame('fail', $c['bucket']['status']);
        $this->assertSame('skip', $c['write']['status']);
    }

    public function test_connection_without_write_permission_still_cleans_up_and_checks_the_rest()
    {
        $this->owner();
        $this->okScript();
        FakeS3Check::$script['PutObject'] = FakeS3Check::err('AccessDenied', 403);
        $c = $this->runTest();
        $this->assertSame('fail', $c['write']['status']);
        $this->assertStringContainsString('s3:PutObject', $c['write']['fix']);
        $this->assertSame('skip', $c['read']['status']);
        $this->assertContains('DeleteObject', FakeS3Check::names(), 'cleanup is attempted even though the write failed');
        $this->assertSame('ok', $c['cors']['status'], 'CORS is checked independently');
        $this->assertSame(1, FileEvent::where('event', 'storage_settings_tested')->where('detail', 'like', 'Failed: write%')->count());
    }

    public function test_connection_read_and_delete_failures_are_reported_separately()
    {
        $this->owner();
        $this->okScript();
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['*' => Http::response('denied', 403)]);
        FakeS3Check::$script['DeleteObject'] = FakeS3Check::err('AccessDenied', 403);
        $c = $this->runTest();
        $this->assertSame('ok', $c['write']['status']);
        $this->assertSame('fail', $c['read']['status']);
        $this->assertStringContainsString('s3:GetObject', $c['read']['fix']);
        $this->assertSame('fail', $c['delete']['status']);
        $this->assertStringContainsString('s3:DeleteObject', $c['delete']['fix']);
    }

    public function test_connection_cleanup_is_attempted_when_the_read_fails_too()
    {
        $this->owner();
        $this->okScript();
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['*' => Http::response('boom', 500)]);
        $c = $this->runTest();
        $this->assertSame('fail', $c['read']['status']);
        $this->assertSame('ok', $c['delete']['status']);
        $this->assertContains('DeleteObject', FakeS3Check::names());
    }

    public function test_connection_cors_cases()
    {
        $this->owner();
        $run = function ($script) {
            $this->okScript();
            FakeS3Check::$script = $script + FakeS3Check::$script;
            return $this->runTest()['cors'];
        };
        $cors = $run(['GetBucketCors' => FakeS3Check::err('NoSuchCORSConfiguration', 404)]);
        $this->assertSame('fail', $cors['status']);
        $this->assertStringContainsString('no CORS rule', $cors['message']);
        $this->assertStringContainsString('https://dental.test', $cors['fix']);

        $rule = fn ($o) => new Result(['CORSRules' => [$o + ['AllowedOrigins' => ['https://dental.test'], 'AllowedMethods' => ['GET', 'HEAD', 'PUT'], 'AllowedHeaders' => ['Range'], 'ExposeHeaders' => ['Content-Range']]]]);
        $cors = $run(['GetBucketCors' => $rule(['AllowedHeaders' => ['Content-Type']])]);
        $this->assertSame('fail', $cors['status']);
        $this->assertStringContainsString('Range header', $cors['message']);
        $this->assertStringContainsString('Content-Range', $run(['GetBucketCors' => $rule(['ExposeHeaders' => ['ETag']])])['message']);
        $this->assertStringContainsString('GET, HEAD and PUT', $run(['GetBucketCors' => $rule(['AllowedMethods' => ['GET', 'HEAD']])])['message']);
        $cors = $run(['GetBucketCors' => $rule(['AllowedOrigins' => ['https://other.example']])]);
        $this->assertSame('fail', $cors['status']);
        $this->assertStringContainsString('none allows this site', $cors['message']);
        $this->assertSame('ok', $run(['GetBucketCors' => $rule(['AllowedOrigins' => ['*']])])['status']);
        $this->assertSame('ok', $run(['GetBucketCors' => $rule(['AllowedOrigins' => ['https://*.test']])])['status']);

        // not allowed to read CORS: a warning, never a failure
        $cors = $run(['GetBucketCors' => FakeS3Check::err('AccessDenied', 403)]);
        $this->assertSame('warn', $cors['status']);
        $this->assertTrue($cors['ok']);
        $this->assertStringContainsString('Could not check', $cors['message']);
        $res = $this->postJson('/api/storage-settings/s3/test', $this->form(['origin' => 'https://dental.test']));
        $this->assertTrue($res->json('all_ok'));
    }

    public function test_connection_uses_stored_secret_when_blank_and_origin_defaults()
    {
        $this->owner();
        $this->save()->assertOk();
        $this->okScript();
        $seen = null;
        FakeS3Check::$script['GetBucketLocation'] = function ($cmd) use (&$seen) {
            $seen = $cmd['Bucket'];
            return new Result(['LocationConstraint' => 'eu-north-1']);
        };
        $res = $this->postJson('/api/storage-settings/s3/test', ['bucket' => 'other-bucket-1', 'region' => 'eu-north-1', 'key' => '', 'secret' => '']);
        $res->assertOk();
        $this->assertSame('other-bucket-1', $seen);
        $this->assertSame('ok', $this->byId($res->json('checks'))['credentials']['status']);
        $this->assertSame('https://dental.test', $res->json('origin'));
        $this->assertSame(self::BUCKET, config('filesystems.disks.s3.bucket'), 'testing saves nothing');
    }

    public function test_connection_with_missing_values_explains_what_is_missing()
    {
        $this->owner();
        $c = $this->postJson('/api/storage-settings/s3/test', ['bucket' => 'some-bucket', 'region' => 'eu-north-1'])->assertOk()->json('checks');
        $this->assertSame('fail', $c[0]['status']);
        $this->assertStringContainsString('access key id', $c[0]['message']);
        $this->assertStringContainsString('secret access key', $c[0]['message']);
        $this->assertSame([], FakeS3Check::$log);
    }

    public function test_unreachable_endpoint_is_reported()
    {
        $this->owner();
        FakeS3Check::$script = ['GetBucketLocation' => new AwsException('cURL error 7: Failed to connect', new \Aws\Command('GetBucketLocation'), ['code' => ''])];
        $c = $this->runTest();
        $this->assertSame('fail', $c['credentials']['status']);
        $this->assertStringContainsString('Could not reach', $c['credentials']['message']);
        $this->assertSame('skip', $c['write']['status']);
    }

    public function test_location_denied_falls_back_to_head_bucket()
    {
        $this->owner();
        $this->okScript();
        FakeS3Check::$script['GetBucketLocation'] = FakeS3Check::err('AccessDenied', 403);
        $c = $this->runTest();
        $this->assertSame('ok', $c['credentials']['status']);
        $this->assertSame('ok', $c['bucket']['status']);
        $this->assertContains('HeadBucket', FakeS3Check::names());
    }

    /* ------------------------------------------------------------ activity log */

    public function test_events_record_who_and_which_fields_but_never_values()
    {
        $this->owner();
        $this->save(['endpoint' => 'http://127.0.0.1:19999'])->assertOk();
        $this->save(['key' => '', 'secret' => '', 'region' => 'eu-west-1', 'endpoint' => 'http://127.0.0.1:19999'])->assertOk();
        $this->deleteJson('/api/storage-settings/s3')->assertOk();
        $this->okScript();
        $this->postJson('/api/storage-settings/s3/test', $this->form(['origin' => 'https://dental.test']))->assertOk();
        $rows = FileEvent::orderBy('id')->get();
        $this->assertSame(['storage_settings_changed', 'storage_settings_changed', 'storage_settings_changed', 'storage_settings_tested'], $rows->pluck('event')->all());
        $this->assertNotNull($rows[0]->user_id);
        $this->assertStringContainsString('access key id', $rows[0]->detail);
        $this->assertStringContainsString('secret', $rows[0]->detail);
        $this->assertSame('Saved. Changed: region', $rows[1]->detail);
        $dump = json_encode($rows->toArray());
        foreach ([self::KEY, self::SECRET, 'gammadentalscan-969121388070', '127.0.0.1:19999', 'wJalr'] as $s) {
            $this->assertStringNotContainsString($s, $dump);
        }
        $this->assertArrayHasKey('storage_settings_changed', \App\Services\FileLog::EVENTS);
        $this->assertArrayHasKey('storage_settings_tested', \App\Services\FileLog::EVENTS);
    }
}
