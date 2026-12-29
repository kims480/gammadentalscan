<?php

namespace Tests\Feature;

use App\Models\Offer;
use App\Models\ServicePackage;
use App\Models\Services;
use App\Models\User;
use App\Services\Invoicing;
use App\Services\Pricing;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Packages: several services for one price, recognised in a request by themselves (SQLite, only the tables involved). */
class ServicePackageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['permission.testing' => true, 'permission.column_names.team_foreign_key' => 'team_id', 'app.key' => 'base64:' . base64_encode(str_repeat('k', 32))]);
        (include base_path('vendor/spatie/laravel-permission/database/migrations/create_permission_tables.php.stub'))->up();
        Schema::create('users', function ($t) {
            $t->bigIncrements('id');
            foreach (['name', 'email', 'password'] as $c) $t->string($c)->nullable();
            $t->boolean('active')->default(1);
            $t->unsignedBigInteger('branch_id')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('services', function ($t) {
            $t->bigIncrements('id');
            foreach (['code', 'name', 'name_ar', 'category'] as $c) $t->string($c)->nullable();
            $t->decimal('price', 10, 3)->nullable();
            $t->boolean('available')->default(1);
            $t->integer('sort')->default(0);
            $t->timestamps();
        });
        Schema::create('offers', function ($t) {
            $t->bigIncrements('id');
            foreach (['title', 'audience', 'doctor_ids', 'patient_ids', 'categories'] as $c) $t->string($c)->nullable();
            $t->integer('discount')->nullable();
            $t->date('starts_on');
            $t->date('ends_on');
            $t->timestamps();
        });
        Schema::create('app_settings', function ($t) {
            $t->string('key')->primary();
            $t->text('value')->nullable();
            $t->timestamps();
        });
        (include base_path('database/migrations/2026_12_29_000002_create_service_packages.php'))->up();

        $add = fn ($code, $name, $cat, $price) => Services::create(['code' => $code, 'name' => $name, 'category' => $cat, 'price' => $price]);
        $add('purpose.Impaction', 'Impaction', 'Purpose of scan', 500);
        $add('purpose.Implant', 'Implant', 'Purpose of scan', 400);
        $add('2d.DigitalPanotama', 'Digital Panoramic', '2D Imaging', 300);
        $add('delivery.report', 'Report', 'Delivery', null);
        foreach (['UR', 'UL', 'LR', 'LL'] as $q) {
            $add("cbct.$q", "Quadrant $q", '3D Imaging (CBCT)', 1000);
            for ($n = 1; $n <= 8; $n++) $add("cbct.tooth.$q$n", "Tooth $q$n", '3D Imaging (CBCT)', 200);
        }
        $add('cbct.full', 'Full mouth', '3D Imaging (CBCT)', 3000);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function package(string $name, float $price, array $codes, array $more = []): ServicePackage
    {
        $items = array_map(fn ($c) => is_array($c) ? $c : ['code' => $c], $codes);
        return ServicePackage::create(['name' => $name, 'price' => $price, 'items' => $items] + $more);
    }

    private function quote(array $purposes, array $teeth = [], array $more = []): array
    {
        $on = fn ($keys, $prefix = '') => array_fill_keys(array_map(fn ($k) => $prefix . $k, $keys), 'true');
        return Pricing::quote(['purpose' => $on($purposes), 'three_d' => $on($teeth, 'GammaTeeth')] + $more, null, null, '2026-12-29');
    }

    private function names(array $quote): array
    {
        return array_column($quote['lines'], 'amount', 'label');
    }

    public function test_without_packages_nothing_changes()
    {
        $this->assertSame(['Impaction' => 500.0, 'Tooth UR1' => 200.0], $this->names($this->quote(['Impaction'], ['UR1'])));
        $this->assertSame(['Quadrant UR' => 1000.0], $this->names($this->quote([], ['UR1', 'UR2', 'UR3', 'UR4', 'UR5', 'UR6', 'UR7', 'UR8'])));
    }

    public function test_a_package_is_found_only_when_all_of_it_is_there_and_extras_keep_their_price()
    {
        $this->package('Both', 600, ['purpose.Impaction', 'purpose.Implant']);
        $this->assertSame(500.0, $this->quote(['Impaction'])['total']);
        $q = $this->quote(['Impaction', 'Implant'], ['UR1']);
        $this->assertSame(['Both' => 600.0, 'Tooth UR1' => 200.0], $this->names($q));
        $this->assertSame([800.0, 900.0, ['Impaction', 'Implant']], [$q['total'], $q['lines'][0]['separately'], $q['lines'][0]['includes']]);
        ServicePackage::query()->update(['active' => false]);
        $this->assertSame(1100.0, $this->quote(['Impaction', 'Implant'], ['UR1'])['total']);
    }

    public function test_several_teeth_with_impaction()
    {
        $this->package('Teeth + impaction', 700, ['purpose.Impaction', ['code' => ServicePackage::ANY_TEETH, 'min' => 2, 'max' => 3]]);
        $this->assertSame(700.0, $this->quote(['Impaction'], ['UR1'])['total']); // one tooth: 500 + 200
        $this->assertCount(2, $this->quote(['Impaction'], ['UR1'])['lines']);
        $this->assertSame(['Teeth + impaction' => 700.0], $this->names($this->quote(['Impaction'], ['UR1', 'LL6'])));
        $q = $this->quote(['Impaction'], ['UR1', 'UR2', 'UR3', 'LL6']); // the fourth tooth is outside
        $this->assertSame(900.0, $q['total']);
        $this->assertSame('CBCT 3 teeth: UR1, UR2, UR3', $q['lines'][0]['includes'][1]);

        ServicePackage::query()->delete();
        $this->package('Any number', 700, ['purpose.Impaction', ['code' => ServicePackage::ANY_TEETH, 'min' => 2, 'max' => null]]);
        $this->assertSame(700.0, $this->quote(['Impaction'], ['UR1', 'UR2', 'UR3', 'LL6', 'LL7'])['total']);
    }

    public function test_the_cheapest_combination_wins_and_nothing_is_used_twice()
    {
        $this->package('A', 800, ['purpose.Impaction', 'purpose.Implant']);
        $this->package('B', 500, ['purpose.Implant', '2d.DigitalPanotama']);
        $q = $this->quote(['Impaction', 'Implant'], [], ['two_d' => ['DigitalPanotama' => 'true']]);
        $this->assertSame(['B' => 500.0, 'Impaction' => 500.0], $this->names($q)); // 1000, against 1100 with A and 1200 alone
        $this->package('C', 900, ['purpose.Impaction', 'cbct.UR']);
        $quadrant = array_map(fn ($n) => 'UR' . $n, range(1, 8));
        $this->assertSame(1400.0, $this->quote(['Impaction', 'Implant'], $quadrant, ['two_d' => ['DigitalPanotama' => 'true']])['total']); // B + C
        // a package dearer than its services is left out
        ServicePackage::query()->update(['price' => 5000]);
        $this->assertSame(900.0, $this->quote(['Impaction', 'Implant'])['total']);
    }

    public function test_a_package_prices_a_service_that_has_no_price_of_its_own()
    {
        $this->assertSame(['Report'], $this->quote(['Impaction'], [], ['delivery' => ['report' => 'true']])['missing']);
        $this->package('With report', 650, ['purpose.Impaction', 'delivery.report']);
        $q = $this->quote(['Impaction'], [], ['delivery' => ['report' => 'true']]);
        $this->assertSame([[], 650.0], [$q['missing'], $q['total']]);
    }

    public function test_offers_and_invoices()
    {
        Offer::create(['title' => '10%', 'audience' => 'all', 'discount' => 10, 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31']);
        $p = $this->package('Both', 600, ['purpose.Impaction', 'purpose.Implant']);
        $q = $this->quote(['Impaction', 'Implant'], ['UR1']);
        $this->assertSame([20.0, 780.0], [$q['offer']['amount'], $q['total']]); // only the tooth is reduced
        $f = Invoicing::compute($q, null, 0);
        $this->assertSame([600.0, 180.0, 780.0], [$f['lines'][0]['amount'], $f['lines'][1]['amount'], $f['total']]);
        $this->assertSame('PKG-' . $p->id, $f['lines'][0]['code']);
        $p->update(['allow_offers' => true]);
        $this->assertSame(720.0, Invoicing::compute($this->quote(['Impaction', 'Implant'], ['UR1']), null, 0)['total']);
    }

    public function test_admins_manage_packages()
    {
        foreach (['ADMIN', 'DOCTOR'] as $r) Role::create(['name' => $r, 'guard_name' => 'web']);
        $user = fn ($role) => tap(User::forceCreate(['name' => $role, 'email' => "$role@test.test", 'password' => 'x']))->assignRole($role);
        $body = ['name' => 'P', 'price' => 700, 'items' => [['code' => 'purpose.Impaction'], ['code' => ServicePackage::ANY_TEETH, 'min' => 2]]];
        Sanctum::actingAs($user('DOCTOR'));
        $this->postJson('/api/content/packages', $body)->assertStatus(403);
        Sanctum::actingAs($user('ADMIN'));
        $id = $this->postJson('/api/content/packages', $body)->assertStatus(201)->json('package.id');
        $this->postJson('/api/content/packages', ['name' => 'Same'] + $body)->assertStatus(422);
        $this->postJson('/api/content/packages', ['items' => [['code' => 'purpose.Implant']]] + $body)->assertStatus(422);
        $this->postJson('/api/content/packages', ['items' => [['code' => 'cbct.UR'], ['code' => 'cbct.tooth.UR1']]] + $body)->assertStatus(422);
        $this->postJson('/api/content/packages', ['items' => [['code' => 'purpose.Implant'], ['code' => 'nope']]] + $body)->assertStatus(422);
        $this->putJson("/api/content/packages/$id", ['price' => 650] + $body)->assertOk();
        $this->assertSame(650.0, $this->quote(['Impaction'], ['UR1', 'UR2'])['total']);
        $this->getJson('/api/content/packages')->assertOk()->assertJsonCount(1, 'packages');
        $this->deleteJson("/api/content/packages/$id")->assertOk();
        $this->assertSame(900.0, $this->quote(['Impaction'], ['UR1', 'UR2'])['total']);
    }
}
