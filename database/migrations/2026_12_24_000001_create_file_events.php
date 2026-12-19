<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * File activity log: one row for everything that happens to a result file or its upload (started, paused, resumed,
 * failed, saved, copied to the cloud, deleted, restored, storage checked...), with who did it, from where and when.
 * Local to each server (not synced): the clinic PC keeps its own log and the cloud keeps its own.
 * Additive only.
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('file_events')) return;
        Schema::create('file_events', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->string('event', 40)->index();
            $t->unsignedBigInteger('request_id')->nullable()->index();
            $t->unsignedBigInteger('scan_result_id')->nullable()->index();
            $t->unsignedBigInteger('upload_job_id')->nullable()->index();
            $t->unsignedBigInteger('user_id')->nullable()->index();
            $t->unsignedBigInteger('branch_id')->nullable()->index();
            $t->string('storage', 20)->nullable();
            $t->string('file_name', 255)->nullable();
            $t->unsignedBigInteger('size')->nullable();
            $t->string('detail', 500)->nullable();
            $t->string('ip', 45)->nullable();
            $t->string('device', 190)->nullable();
            $t->string('origin', 10)->nullable();   // which server wrote it: cloud | clinic
            $t->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down()
    {
        Schema::dropIfExists('file_events');
    }
};
