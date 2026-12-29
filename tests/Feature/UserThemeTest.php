<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Each user's preferred dashboard theme (SQLite, only the tables involved). */
class UserThemeTest extends TestCase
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
            $t->string('password');
            foreach (['phone', 'whatsapp', 'photo', 'remember_token'] as $c) $t->string($c)->nullable();
            $t->boolean('active')->default(0);
            $t->timestamps();
            $t->softDeletes();
        });
        (include database_path('migrations/2026_12_30_000001_add_theme_to_users.php'))->up();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['SUPER_ADMIN', 'DOCTOR'] as $r) Role::create(['name' => $r, 'guard_name' => 'web']);
    }

    private function person(string $role, string $email): User
    {
        $u = User::create(['name' => 'Mona', 'email' => $email, 'password' => 'secret-pass', 'active' => 1]);
        $u->assignRole($role);
        return $u;
    }

    public function test_each_user_keeps_their_own_theme()
    {
        $doctor = $this->person('DOCTOR', 'd@example.com');
        $admin = $this->person('SUPER_ADMIN', 'a@example.com');

        $this->actingAs($doctor, 'sanctum')->getJson('/api/user')->assertSuccessful()->assertJsonPath('user.theme', null);
        $this->actingAs($doctor, 'sanctum')->putJson('/api/profile/theme', ['theme' => 'glass'])->assertOk()->assertJsonPath('theme', 'glass');
        $this->actingAs($admin, 'sanctum')->putJson('/api/profile/theme', ['theme' => 'dark'])->assertOk();

        $this->actingAs($doctor->fresh(), 'sanctum')->getJson('/api/user')->assertJsonPath('user.theme', 'glass');
        $this->actingAs($admin->fresh(), 'sanctum')->getJson('/api/user')->assertJsonPath('user.theme', 'dark');
    }

    public function test_unknown_theme_and_signed_out_are_refused()
    {
        $this->putJson('/api/profile/theme', ['theme' => 'dark'])->assertUnauthorized();
        $u = $this->person('DOCTOR', 'd@example.com');
        $this->actingAs($u, 'sanctum')->putJson('/api/profile/theme', ['theme' => 'pink'])->assertStatus(422);
        $this->actingAs($u, 'sanctum')->putJson('/api/profile/theme', [])->assertStatus(422);
        $this->assertNull($u->fresh()->theme);
    }
}
