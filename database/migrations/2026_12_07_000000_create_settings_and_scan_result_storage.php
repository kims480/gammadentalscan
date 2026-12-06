<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateSettingsAndScanResultStorage extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('app_settings')) {
            Schema::create('app_settings', function (Blueprint $table) {
                $table->string('key', 100)->primary();
                $table->text('value')->nullable();
                $table->timestamps();
            });
        }

        Schema::table('scan_results', function (Blueprint $table) {
            if (!Schema::hasColumn('scan_results', 'storage')) {
                // where the file lives: gdrive (file_id is the Drive id) or s3 (s3_key is the object key)
                $table->string('storage', 10)->default('gdrive')->after('file_id');
            }
            if (!Schema::hasColumn('scan_results', 's3_key')) {
                $table->string('s3_key', 500)->nullable()->after('storage');
            }
            if (!Schema::hasColumn('scan_results', 'size')) {
                $table->unsignedBigInteger('size')->nullable()->after('s3_key');
            }
        });
    }

    public function down()
    {
        Schema::table('scan_results', function (Blueprint $table) {
            $table->dropColumn(['storage', 's3_key', 'size']);
        });
        Schema::dropIfExists('app_settings');
    }
}
