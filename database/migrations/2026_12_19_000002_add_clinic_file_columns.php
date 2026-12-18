<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Ph3 files: a clinic keeps every scan on its own file server; the toggle decides whether it is also pushed online. */
return new class extends Migration
{
    public function up()
    {
        Schema::table('scan_results', function (Blueprint $t) {
            $t->string('clinic_key', 500)->nullable();          // key in the clinic's own folder (never synced)
            $t->boolean('push_to_cloud')->default(false);       // the slide toggle (never synced)
            $t->timestamp('pushed_at')->nullable();             // when the clinic finished pushing it online
            $t->string('push_error', 255)->nullable();          // last push failure, retried automatically
        });
    }

    public function down()
    {
        Schema::table('scan_results', function (Blueprint $t) {
            $t->dropColumn(['clinic_key', 'push_to_cloud', 'pushed_at', 'push_error']);
        });
    }
};
