<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Upload monitor. One `upload_jobs` row per transfer "leg" (browser -> a destination, or clinic PC -> a cloud copy).
 * The row is synced (uuid + change-log triggers) but only written on state changes. The busy numbers
 * (bytes done, percent) live in `upload_progress`, which is never synced, so a big upload does not flood sync_changes.
 * `scan_results.push_target` says where the clinic should copy that file online (null = nowhere).
 * Additive only: nothing existing is changed or back-filled.
 */
return new class extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('upload_jobs')) {
            Schema::create('upload_jobs', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->char('uuid', 36)->nullable();
                $t->unsignedBigInteger('branch_id')->nullable()->index();
                $t->unsignedBigInteger('scan_request_id')->nullable()->index();
                $t->unsignedBigInteger('scan_result_id')->nullable()->index();
                $t->string('file_name', 255);
                $t->unsignedBigInteger('size')->nullable();
                $t->string('mime', 150)->nullable();
                $t->string('kind', 10)->default('upload');          // upload = browser -> destination, push = clinic -> cloud
                $t->string('destination', 10);                      // clinic | gdrive | s3 | server | onprem
                $t->string('status', 20)->default('queued')->index(); // queued | waiting_network | uploading | completed | failed | canceled
                $t->unsignedBigInteger('bytes_done')->default(0);   // written on state changes only
                $t->unsignedTinyInteger('percent')->default(0);     // written on state changes only
                $t->unsignedInteger('attempts')->default(0);
                $t->string('last_error', 500)->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->string('origin', 10)->default('cloud');         // which server created it: cloud | clinic
                $t->string('remote_ref', 500)->nullable();          // Drive file id or storage key once it is there
                $t->timestamp('next_attempt_at')->nullable();       // pushes: automatic retry not before this time
                $t->timestamp('started_at')->nullable();
                $t->timestamp('finished_at')->nullable();
                $t->timestamps();
                $t->index(['kind', 'status']);
                $t->index('created_at');
            });
        }
        if (!Schema::hasTable('upload_progress')) {
            Schema::create('upload_progress', function (Blueprint $t) {
                $t->unsignedBigInteger('job_id')->primary();
                $t->unsignedBigInteger('bytes_done')->default(0);
                $t->unsignedTinyInteger('percent')->default(0);
                $t->timestamp('updated_at')->nullable();
            });
        }
        if (!Schema::hasColumn('scan_results', 'push_target')) {
            Schema::table('scan_results', function (Blueprint $t) {
                $t->string('push_target', 10)->nullable();          // gdrive | s3 | server | cloud (legacy) | null
            });
        }

        if (DB::getDriverName() === 'mysql') {
            DB::statement("UPDATE `upload_jobs` SET uuid = UUID() WHERE uuid IS NULL");
            Schema::table('upload_jobs', function (Blueprint $t) {
                $t->unique('uuid', 'upload_jobs_uuid_unique');
            });
            $this->createTriggers('upload_jobs');
        }
    }

    private function createTriggers(string $t): void
    {
        foreach (['bi', 'ai', 'au', 'ad'] as $s) {
            DB::unprepared("DROP TRIGGER IF EXISTS sync_{$t}_{$s}");
        }
        DB::unprepared("CREATE TRIGGER sync_{$t}_bi BEFORE INSERT ON `$t` FOR EACH ROW
            BEGIN IF NEW.uuid IS NULL THEN SET NEW.uuid = UUID(); END IF; END");
        DB::unprepared("CREATE TRIGGER sync_{$t}_ai AFTER INSERT ON `$t` FOR EACH ROW
            BEGIN IF @sync_apply IS NULL THEN INSERT INTO sync_changes (tbl, uuid, op) VALUES ('$t', NEW.uuid, 'upsert'); END IF; END");
        DB::unprepared("CREATE TRIGGER sync_{$t}_au AFTER UPDATE ON `$t` FOR EACH ROW
            BEGIN IF @sync_apply IS NULL THEN INSERT INTO sync_changes (tbl, uuid, op) VALUES ('$t', NEW.uuid, 'upsert'); END IF; END");
        DB::unprepared("CREATE TRIGGER sync_{$t}_ad AFTER DELETE ON `$t` FOR EACH ROW
            BEGIN IF @sync_apply IS NULL THEN INSERT INTO sync_changes (tbl, uuid, op) VALUES ('$t', OLD.uuid, 'delete'); END IF; END");
    }

    public function down()
    {
        if (DB::getDriverName() === 'mysql') {
            foreach (['bi', 'ai', 'au', 'ad'] as $s) {
                DB::unprepared("DROP TRIGGER IF EXISTS sync_upload_jobs_{$s}");
            }
        }
        Schema::dropIfExists('upload_progress');
        Schema::dropIfExists('upload_jobs');
        if (Schema::hasColumn('scan_results', 'push_target')) {
            Schema::table('scan_results', function (Blueprint $t) {
                $t->dropColumn('push_target');
            });
        }
    }
};
