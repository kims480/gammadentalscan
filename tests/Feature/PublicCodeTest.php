<?php

namespace Tests\Feature;

use App\Models\Doctors;
use App\Models\Patient;
use App\Models\User;
use App\Support\DoctorSearch;
use App\Support\PatientName;
use App\Support\PublicCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** PNT-/DCTR- IDs, links that use them, and the mandatory Arabic patient name (SQLite, only the tables involved). */
class PublicCodeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['permission.testing' => true, 'permission.column_names.team_foreign_key' => 'team_id', 'sync.enabled' => false, 'app.key' => 'base64:' . base64_encode(str_repeat('k', 32))]);
        (include base_path('vendor/spatie/laravel-permission/database/migrations/create_permission_tables.php.stub'))->up();
        Schema::create('users', function ($t) {
            $t->bigIncrements('id');
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('password')->nullable();
            $t->boolean('active')->default(1);
            $t->unsignedBigInteger('branch_id')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('branches', function ($t) {
            $t->bigIncrements('id');
            $t->string('name');
            $t->string('code');
            $t->boolean('is_main')->default(0);
            $t->boolean('active')->default(1);
            $t->unsignedTinyInteger('number_block')->nullable();
            $t->timestamps();
        });
        Schema::create('patients', function ($t) {
            $t->bigIncrements('id');
            $t->string('code', 16)->nullable()->unique();
            foreach (['name_ar', 'name_en', 'telephone', 'whatsapp', 'email', 'dob', 'age', 'gender', 'address', 'others', 'points', 'photo'] as $c) $t->string($c)->nullable();
            $t->unsignedBigInteger('refered_by')->nullable();
            $t->unsignedBigInteger('branch_id')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('doctors', function ($t) {
            $t->bigIncrements('id');
            $t->string('code', 16)->nullable()->unique();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('name')->nullable();
            $t->boolean('active')->default(1);
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('id_counters', function ($t) {
            $t->string('k', 40)->primary();
            $t->unsignedBigInteger('last')->default(0);
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        DB::table('branches')->insert([
            ['id' => 1, 'name' => 'Main', 'code' => 'MAIN', 'is_main' => 1, 'number_block' => 10],
            ['id' => 2, 'name' => 'Helwan', 'code' => 'HEL', 'is_main' => 0, 'number_block' => 11],
        ]);
        foreach (['SUPER_ADMIN', 'ADMIN', 'DOCTOR'] as $r) Role::create(['name' => $r, 'guard_name' => 'web']);
    }

    private function user(string $role): User
    {
        $u = User::forceCreate(['name' => $role, 'email' => uniqid() . '@test.test', 'password' => 'x']);
        $u->assignRole($role);
        return $u->fresh();
    }

    public function test_ids_are_given_in_order_are_permanent_and_never_reused()
    {
        $a = Patient::create(['name_ar' => 'محمد']);
        $b = Patient::create(['name_ar' => 'منى']);
        $this->assertSame(['PNT-00000001', 'PNT-00000002'], [$a->code, $b->code]);
        $this->assertSame('DCTR-00000001', Doctors::create(['name' => 'Ali', 'active' => 1])->code);

        $b->forceDelete();
        $this->assertSame('PNT-00000003', Patient::create(['name_ar' => 'سعاد'])->code);

        $a->forceFill(['code' => 'PNT-99999999', 'name_ar' => 'محمد علي'])->save();
        $this->assertSame('PNT-00000001', $a->fresh()->code);
        $this->assertSame('محمد علي', $a->fresh()->name_ar);
    }

    public function test_an_offline_clinic_numbers_from_its_own_block()
    {
        Patient::create(['name_ar' => 'محمد']);
        config(['sync.enabled' => true, 'sync.role' => 'clinic', 'sync.branch' => 'HEL']);
        $this->assertSame('PNT-11000001', PublicCode::next('patients'));
        config(['sync.branch' => 'NEW']); // not known here yet
        $this->assertSame('PNT-99000001', PublicCode::next('patients'));
        config(['sync.role' => 'cloud']);
        $this->assertSame('PNT-00000002', PublicCode::next('patients'));
        $this->assertSame(12, PublicCode::nextBlock());
    }

    public function test_links_and_forms_take_the_id_or_the_old_number()
    {
        $p = Patient::create(['name_ar' => 'محمد']);
        DB::table('doctors')->insert(['user_id' => 77, 'code' => 'DCTR-00000005', 'name' => 'Ali']);
        $row = DB::table('doctors')->value('id');
        Route::middleware('api')->group(function () {
            Route::any('t/patient/{patient}', fn ($patient) => ['id' => $patient]);
            Route::any('t/doctors/{doctor}', fn ($doctor) => ['id' => $doctor]);
            Route::any('t/form', fn (Request $r) => $r->only('patient', 'doctor', 'patient_ids'));
        });
        $this->getJson("t/patient/{$p->code}")->assertOk()->assertJson(['id' => (string) $p->id]);
        $this->getJson('t/patient/pnt-00000001')->assertOk();
        $this->getJson("t/patient/{$p->id}")->assertOk()->assertJson(['id' => (string) $p->id]);
        $this->getJson('t/patient/PNT-00000999')->assertStatus(404);
        $this->getJson('t/patient/DCTR-00000005')->assertStatus(404);
        $this->getJson('t/doctors/DCTR-00000005')->assertOk()->assertJson(['id' => (string) $row]);
        // in forms a doctor is the user behind it
        $this->postJson('t/form', ['patient' => ['id' => $p->code, 'name' => 'x'], 'doctor' => 'DCTR-00000005', 'patient_ids' => [$p->code, 9]])
            ->assertOk()->assertJson(['patient' => ['id' => $p->id, 'name' => 'x'], 'doctor' => 77, 'patient_ids' => [$p->id, 9]]);
        $this->postJson('t/form', ['patient' => 'DCTR-00000005'])->assertStatus(422);
    }

    public function test_a_patient_needs_an_arabic_name_and_the_english_one_is_optional()
    {
        Sanctum::actingAs($this->user('SUPER_ADMIN'));
        $base = ['phone' => '01000000001', 'gender' => 'Male'];
        $this->postJson('/api/patient', $base + ['name_en' => 'Mohamed'])->assertStatus(406)->assertJsonStructure(['errors' => ['name_ar']]);
        $this->postJson('/api/patient', $base + ['name_ar' => 'Mohamed'])->assertStatus(406);
        $this->assertSame(0, Patient::count());
        $this->postJson('/api/patient', $base + ['name_ar' => 'محمد', 'code' => 'PNT-00000500'])
            ->assertStatus(201)->assertJsonPath('patient.code', 'PNT-00000001')->assertJsonPath('patient.display_name', 'محمد');
        $this->putJson('/api/patient/PNT-00000001', ['name_ar' => ''])->assertStatus(406);
        $this->putJson('/api/patient/PNT-00000001', ['name_ar' => 'محمد علي'])->assertSuccessful();
        $this->assertSame('محمد علي', Patient::first()->name_ar);
    }

    public function test_names_and_search()
    {
        $this->assertSame('محمد', PatientName::display('محمد', 'Mohamed'));
        $this->assertSame('Mohamed', PatientName::display(' ', 'Mohamed'));
        $this->assertSame('RQ-1 · محمد', PatientName::withRequest('RQ-1', 'محمد'));
        $rows = [['name' => 'Ali', 'code' => 'DCTR-00000012', 'phone' => ''], ['name' => 'Mona', 'code' => 'DCTR-00000013', 'phone' => '01099998888']];
        $find = fn ($q) => array_column(DoctorSearch::run($rows, $q), 'name');
        $this->assertSame(['Ali'], $find('DCTR-00000012'));
        $this->assertSame(['Ali'], $find('00000012'));
        $this->assertSame(['Mona'], $find('0109999'));
    }
}
