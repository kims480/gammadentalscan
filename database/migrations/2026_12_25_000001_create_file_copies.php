<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Extra copies of a result file on another storage (today: a Google Drive copy made from the browser).
 * The original stays where it is; scan_results still describes that one place. Additive only, and local to each
 * server (not synced): a copy made on a branch PC is only known to that PC.
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('file_copies')) return;
        Schema::create('file_copies', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedBigInteger('scan_result_id')->index(); // no foreign key: results are soft deleted and rows may be synced in later
            $t->string('storage', 20);                         // gdrive
            $t->string('file_id', 255);                        // the id of the copy on that storage
            $t->string('folder_id', 255)->nullable();
            $t->unsignedBigInteger('size')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('file_copies');
    }
};
