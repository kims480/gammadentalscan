<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Offline sync foundation: a uuid on every synced table (existing rows are back-filled), a change log
 * filled by MySQL triggers (so every code path is captured, including raw DB::table writes), and
 * bookkeeping tables. Triggers stay silent while the sync itself writes (@sync_apply is set).
 */
return new class extends Migration
{
    public function up()
    {
        Schema::create('sync_changes', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->string('tbl', 64);
            $t->char('uuid', 36);
            $t->string('op', 8); // upsert | delete
            $t->timestamp('changed_at', 6)->useCurrent();
            $t->index(['tbl', 'uuid']);
        });
        Schema::create('sync_state', function (Blueprint $t) {
            $t->string('k', 64)->primary();
            $t->text('v')->nullable();
        });
        Schema::create('sync_conflicts', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->string('tbl', 64);
            $t->char('uuid', 36)->nullable();
            $t->string('direction', 8); // push | pull
            $t->text('error');
            $t->longText('payload')->nullable();
            $t->timestamp('created_at')->useCurrent();
        });

        foreach (array_keys(config('sync.tables')) as $table) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            if (!Schema::hasColumn($table, 'uuid')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->char('uuid', 36)->nullable();
                });
            }
            DB::statement("UPDATE `$table` SET uuid = UUID() WHERE uuid IS NULL");
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->unique('uuid', "{$table}_uuid_unique");
            });
            $this->createTriggers($table);
        }

        // role changes are logged as a change of the user (roles travel inside the user payload)
        DB::unprepared('DROP TRIGGER IF EXISTS sync_mhr_ai');
        DB::unprepared("CREATE TRIGGER sync_mhr_ai AFTER INSERT ON model_has_roles FOR EACH ROW
            BEGIN
              IF @sync_apply IS NULL AND NEW.model_type = 'App\\\\Models\\\\User' THEN
                INSERT INTO sync_changes (tbl, uuid, op) SELECT 'users', uuid, 'upsert' FROM users WHERE id = NEW.model_id;
              END IF;
            END");
        DB::unprepared('DROP TRIGGER IF EXISTS sync_mhr_ad');
        DB::unprepared("CREATE TRIGGER sync_mhr_ad AFTER DELETE ON model_has_roles FOR EACH ROW
            BEGIN
              IF @sync_apply IS NULL AND OLD.model_type = 'App\\\\Models\\\\User' THEN
                INSERT INTO sync_changes (tbl, uuid, op) SELECT 'users', uuid, 'upsert' FROM users WHERE id = OLD.model_id;
              END IF;
            END");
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
        foreach (array_keys(config('sync.tables')) as $table) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            foreach (['bi', 'ai', 'au', 'ad'] as $s) {
                DB::unprepared("DROP TRIGGER IF EXISTS sync_{$table}_{$s}");
            }
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->dropUnique("{$table}_uuid_unique");
                $t->dropColumn('uuid');
            });
        }
        DB::unprepared('DROP TRIGGER IF EXISTS sync_mhr_ai');
        DB::unprepared('DROP TRIGGER IF EXISTS sync_mhr_ad');
        Schema::dropIfExists('sync_conflicts');
        Schema::dropIfExists('sync_state');
        Schema::dropIfExists('sync_changes');
    }
};
