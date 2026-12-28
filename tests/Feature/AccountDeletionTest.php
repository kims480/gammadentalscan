<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Deleting your own account: the person goes, patients / requests / payments stay untouched (SQLite, only the tables involved). */
class AccountDeletionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['permission.testing' => true, 'permission.column_names.team_foreign_key' => 'team_id', 'sync.enabled' => false, 'app.key' => 'base64:' . base64_encode(str_repeat('k', 32)), 'cache.default' => 'array', 'session.driver' => 'array']);
        (include base_path('vendor/spatie/laravel-permission/database/migrations/create_permission_tables.php.stub'))->up();
        Schema::create('users', function ($t) {
            $t->bigIncrements('id');
            $t->string('name');
            $t->string('email')->unique();
            $t->timestamp('email_verified_at')->nullable();
            $t->string('password');
            foreach (['phone', 'whatsapp', 'photo', 'remember_token'] as $c) $t->string($c)->nullable();
            $t->boolean('active')->default(0);
            $t->boolean('login_enabled')->default(1);
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('personal_access_tokens', function ($t) {
            $t->bigIncrements('id');
            $t->morphs('tokenable');
            $t->string('name');
            $t->string('token', 64)->unique();
            $t->text('abilities')->nullable();
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamps();
        });
        Schema::create('doctors', function ($t) {
            $t->string('id', 16)->primary();
            $t->unsignedBigInteger('user_id');
            $t->string('name');
            foreach (['name_ar', 'whatsapp', 'phone2', 'address', 'notes', 'keywords', 'photo'] as $c) $t->string($c)->nullable();
            $t->boolean('active')->default(1);
            $t->timestamps();
        });
        Schema::create('doctor_clinics', function ($t) {
            $t->bigIncrements('id');
            $t->string('doctor_id', 16);
            $t->string('name')->nullable();
        });
        Schema::create('notifications', function ($t) { $t->bigIncrements('id'); $t->unsignedBigInteger('user_id'); $t->string('details')->nullable(); $t->text('more_details')->nullable(); $t->timestamps(); });
        Schema::create('user_social', function ($t) { $t->bigIncrements('id'); $t->unsignedBigInteger('user_id'); });
        Schema::create('password_resets', function ($t) { $t->string('email'); $t->string('token'); });
        Schema::create('patients', function ($t) { $t->string('id', 16)->primary(); $t->string('name_ar'); $t->unsignedBigInteger('refered_by'); });
        Schema::create('scan_requests', function ($t) { $t->bigIncrements('id'); $t->string('patient_id', 16); $t->unsignedBigInteger('refered_by'); });
        Schema::create('payments', function ($t) { $t->bigIncrements('id'); $t->unsignedBigInteger('created_by'); $t->integer('amount'); });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['SUPER_ADMIN', 'DOCTOR'] as $r) Role::create(['name' => $r, 'guard_name' => 'web']);
        Storage::fake('public');
    }

    private function person(string $role, string $email, bool $active = true): User
    {
        $u = User::create(['name' => 'Dr Mona', 'email' => $email, 'password' => 'secret-pass', 'phone' => '0100', 'whatsapp' => '0101', 'active' => $active ? 1 : 0]);
        $u->assignRole($role);
        return $u;
    }

    private function doctorWithRecords(): User
    {
        $u = $this->person('DOCTOR', 'mona@example.com');
        Storage::disk('public')->put('uploads/users/m.jpg', 'x');
        DB::table('users')->where('id', $u->id)->update(['photo' => 'uploads/users/m.jpg']);
        DB::table('doctors')->insert(['id' => 'DCTR-00000001', 'user_id' => $u->id, 'name' => 'Dr Mona', 'name_ar' => 'منى', 'address' => 'Maadi', 'notes' => 'n', 'phone2' => '0102']);
        DB::table('doctor_clinics')->insert(['doctor_id' => 'DCTR-00000001', 'name' => 'Mona clinic']);
        DB::table('notifications')->insert(['user_id' => $u->id]);
        // what the center's team was told: about this doctor's request, and about another doctor of the same name
        DB::table('notifications')->insert(['user_id' => 99, 'details' => 'Patient: A - Doctor: Dr Mona', 'more_details' => '{"request_id":1}']);
        DB::table('notifications')->insert(['user_id' => 99, 'details' => 'Patient: B - Doctor: Dr Mona', 'more_details' => '{"request_id":7}']);
        DB::table('user_social')->insert(['user_id' => $u->id]);
        DB::table('password_resets')->insert(['email' => 'mona@example.com', 'token' => 't']);
        DB::table('patients')->insert(['id' => 'PNT-00000001', 'name_ar' => 'أحمد', 'refered_by' => $u->id]);
        DB::table('scan_requests')->insert(['patient_id' => 'PNT-00000001', 'refered_by' => $u->id]);
        DB::table('payments')->insert(['created_by' => $u->id, 'amount' => 500]);
        return $u->fresh();
    }

    private function records(): array
    {
        return array_map(fn ($t) => DB::table($t)->get()->toJson(), ['patients', 'scan_requests', 'payments']);
    }

    private function assertErased(User $u): void
    {
        $row = DB::table('users')->find($u->id);
        $this->assertSame('Deleted account', $row->name);
        $this->assertTrue(\App\Services\AccountDeletion::isDeleted($u->fresh()));
        $this->assertNull($row->phone);
        $this->assertNull($row->whatsapp);
        $this->assertNull($row->photo);
        $this->assertEquals(0, $row->active);
        $this->assertEquals(0, $row->login_enabled);
        $this->assertFalse(Hash::check('secret-pass', $row->password));
        foreach (['personal_access_tokens', 'model_has_roles', 'doctor_clinics', 'user_social', 'password_resets'] as $t) {
            $this->assertSame(0, DB::table($t)->count(), $t);
        }
        $this->assertSame(['Patient: A - Doctor: Deleted account', 'Patient: B - Doctor: Dr Mona'], DB::table('notifications')->orderBy('id')->pluck('details')->all());
        $doc = DB::table('doctors')->first();
        $this->assertSame('DCTR-00000001', $doc->id);
        $this->assertSame('Deleted account', $doc->name);
        foreach (['name_ar', 'address', 'notes', 'phone2'] as $c) $this->assertNull($doc->$c, $c);
        Storage::disk('public')->assertMissing('uploads/users/m.jpg');
    }

    public function test_the_app_deletes_the_person_and_keeps_the_records()
    {
        $u = $this->doctorWithRecords();
        $before = $this->records();
        $token = $u->createToken('app')->plainTextToken;

        $this->withToken($token)->postJson('/api/profile/delete', ['current_password' => 'wrong'])
            ->assertStatus(422)->assertJsonValidationErrors('current_password');
        $this->assertSame('Dr Mona', $u->fresh()->name);

        $this->withToken($token)->postJson('/api/profile/delete', ['current_password' => 'secret-pass'])->assertOk();
        $this->assertErased($u);
        $this->assertSame($before, $this->records());

        app('auth')->forgetGuards();
        $this->withToken($token)->getJson('/api/profile')->assertStatus(401);
    }

    public function test_the_api_needs_a_signed_in_user()
    {
        $this->postJson('/api/profile/delete', ['current_password' => 'x'])->assertStatus(401);
    }

    public function test_the_web_page_deletes_without_the_app()
    {
        $u = $this->doctorWithRecords();
        $before = $this->records();
        $this->get('/account-deletion')->assertOk()->assertSee('Gamma Dental Scan')->assertSee('حذف حسابي');

        $form = ['email' => 'mona@example.com', 'password' => 'secret-pass', 'confirm' => '1'];
        $this->post('/account-deletion', ['confirm' => ''] + $form)->assertSessionHasErrors('confirm');
        $this->post('/account-deletion', ['password' => 'wrong'] + $form)->assertSessionHasErrors('email');
        $wrong = session('errors')->first('email');
        $this->post('/account-deletion', ['email' => 'nobody@example.com'] + $form)->assertSessionHasErrors(['email' => $wrong]);
        $this->assertSame('Dr Mona', $u->fresh()->name);

        $this->post('/account-deletion', $form)->assertRedirect('/account-deletion')->assertSessionHas('deleted');
        $this->assertErased($u);
        $this->assertSame($before, $this->records());
    }

    public function test_password_guessing_is_limited()
    {
        $form = ['email' => 'a@example.com', 'password' => 'x', 'confirm' => '1'];
        for ($i = 0; $i < 5; $i++) $this->post('/account-deletion', $form)->assertStatus(302);
        $this->post('/account-deletion', $form)->assertStatus(429);
    }

    public function test_the_only_active_super_admin_cannot_leave()
    {
        $u = $this->person('SUPER_ADMIN', 'boss@example.com');
        $this->person('SUPER_ADMIN', 'idle@example.com', false);
        $token = $u->createToken('app')->plainTextToken;
        $this->withToken($token)->postJson('/api/profile/delete', ['current_password' => 'secret-pass'])
            ->assertStatus(422)->assertJsonValidationErrors('account');
        $this->assertSame('boss@example.com', $u->fresh()->email);
        $this->assertSame(1, DB::table('personal_access_tokens')->count());

        $this->person('SUPER_ADMIN', 'second@example.com');
        $this->withToken($token)->postJson('/api/profile/delete', ['current_password' => 'secret-pass'])->assertOk();
        $this->assertSame('Deleted account', $u->fresh()->name);
    }
}
