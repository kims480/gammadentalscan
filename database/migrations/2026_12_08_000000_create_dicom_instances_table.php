<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateDicomInstancesTable extends Migration
{
    public function up()
    {
        if (Schema::hasTable('dicom_instances')) {
            return;
        }
        Schema::create('dicom_instances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('request_id');
            $table->string('storage', 10);                 // s3 | gdrive
            $table->string('s3_key', 500)->nullable();
            $table->string('file_id', 100)->nullable();     // Google Drive file id
            $table->string('file_name', 255)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->string('study_uid', 128);
            $table->string('series_uid', 128);
            $table->string('sop_uid', 128);
            $table->integer('instance_number')->nullable();
            $table->integer('series_number')->nullable();
            $table->string('modality', 16)->nullable();
            $table->string('study_description')->nullable();
            $table->string('series_description')->nullable();
            $table->longText('metadata');                   // OHIF instance metadata (JSON)
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->timestamps();

            $table->unique(['request_id', 'sop_uid']);
            $table->index(['request_id', 'study_uid']);
            $table->foreign('request_id')->references('id')->on('scan_requests')->onDelete('cascade');
        });
    }

    public function down()
    {
        Schema::dropIfExists('dicom_instances');
    }
}
