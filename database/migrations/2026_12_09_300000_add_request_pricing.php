<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Request pricing: service codes that match the request form, a saved price per request, offers for patients, and the "view prices" permission. */
class AddRequestPricing extends Migration
{
    // category => name => code (see App\Services\Pricing)
    const CODES = [
        'Purpose of scan' => ['Impaction' => 'purpose.Impaction', '3D Print' => 'purpose.threeDPrint', 'Endo-TTT' => 'purpose.EndoTTT', 'Guided Surgery' => 'purpose.GuidedSurgery', 'Implant' => 'purpose.Implant', 'Lesion' => 'purpose.Lesion', 'Orthodontics' => 'purpose.Orthodontics', 'Photo DSD' => 'purpose.PhotoDSD', 'TMJ' => 'purpose.TMJ'],
        '2D Imaging' => ['Digital Panoramic' => '2d.DigitalPanotama', 'Digital Lateral Cephalometry' => '2d.DigitalLateralCephalomerty', 'Digital P.A Cephalometry' => '2d.DigitalPACephalomerty', 'Cephalometry Analysis' => '2d.CephalomertyAnalysis', "Water's View (Sinus View)" => '2d.WateView', 'Hand-Wrist' => '2d.HandRest', 'TMJ View - Right' => 'tmj.right', 'TMJ View - Left' => 'tmj.left', 'TMJ View - Both' => 'tmj.both'],
        '3D Imaging (CBCT)' => ['CBCT - Single Tooth' => 'cbct.tooth', 'CBCT - Upper Right Quadrant' => 'cbct.UR', 'CBCT - Upper Left Quadrant' => 'cbct.UL', 'CBCT - Lower Right Quadrant' => 'cbct.LR', 'CBCT - Lower Left Quadrant' => 'cbct.LL', 'CBCT - Full Mouth' => 'cbct.full'],
        'Photography' => ['Digital Smile Design (DSD)' => 'photo.DigitalSmileDesign', 'Cast Model Scan' => 'photo.CastModelScan', 'Upper Arch' => 'photo.UpperArch', 'DSD Photography' => 'photo.DSDPhotography', 'Lower Arch' => 'photo.LowerArch', 'Treatment Simulation' => 'photo.TreatmentSimulation'],
        '3D Printing' => ['Surgical Guide' => 'print.SurgicalGuid', 'DSD Model' => 'print.DSDModel', 'Bone Model' => 'print.BoneModel'],
        'Delivery' => ['CD Only' => 'delivery.cdOnly', 'CD & Film' => 'delivery.cdPlusFilm', 'Report' => 'delivery.report'],
    ];

    public function up()
    {
        if (!Schema::hasColumn('services', 'code')) {
            Schema::table('services', fn (Blueprint $t) => $t->string('code', 60)->nullable()->index());
        }
        foreach (self::CODES as $category => $names) {
            foreach ($names as $name => $code) {
                DB::table('services')->where('category', $category)->where('name', $name)->whereNull('code')->update(['code' => $code]);
            }
        }
        if (!Schema::hasColumn('scan_requests', 'pricing')) {
            Schema::table('scan_requests', fn (Blueprint $t) => $t->longText('pricing')->nullable());
        }
        if (!Schema::hasColumn('offers', 'patient_ids')) {
            Schema::table('offers', function (Blueprint $t) {
                $t->json('patient_ids')->nullable();
                $t->json('categories')->nullable();      // empty = the discount covers everything
            });
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $permission = Permission::firstOrCreate(['name' => 'view prices', 'guard_name' => 'web']);
        foreach (Role::whereIn('name', ['SUPER_ADMIN', 'DEVELOPER', 'ADMIN'])->where('guard_name', 'web')->get() as $role) {
            $role->givePermissionTo($permission);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down()
    {
        // keeps data
    }
}
