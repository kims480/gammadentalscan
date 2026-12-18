<?php

use App\Models\AppSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** The Radiologist screen: who served a token, how many scan attempts it took, and the RADIOLOGIST role. */
return new class extends Migration
{
    public function up()
    {
        Schema::table('queue_tokens', function (Blueprint $t) {
            $t->unsignedBigInteger('radiologist_id')->nullable();   // the user who is/was scanning this patient
            $t->timestamp('serving_at')->nullable();                // when the scan started
            $t->unsignedTinyInteger('attempts')->default(0);        // scan trials (a rescan adds one)
            $t->string('scan_notes', 300)->nullable();              // free text at completion
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Role::findOrCreate('RADIOLOGIST', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        if (Schema::hasTable('app_settings') && !AppSetting::find('queue_rooms')) {
            AppSetting::write('queue_rooms', json_encode(['Room 1', 'Room 2']));
        }
    }

    public function down()
    {
        Schema::table('queue_tokens', function (Blueprint $t) {
            $t->dropColumn(['radiologist_id', 'serving_at', 'attempts', 'scan_notes']);
        });
    }
};
