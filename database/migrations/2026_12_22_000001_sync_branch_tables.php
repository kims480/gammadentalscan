<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The branches tables arrived after the first offline-sync migration. Give any synced table that still has
 * no uuid one (back-filled), and its change-log triggers. Safe to run again.
 */
return new class extends Migration
{
    public function up()
    {
        foreach (array_keys(config('sync.tables')) as $table) {
            if (!Schema::hasTable($table) || Schema::hasColumn($table, 'uuid')) {
                continue;
            }
            Schema::table($table, function (Blueprint $t) {
                $t->char('uuid', 36)->nullable();
            });
            DB::statement("UPDATE `$table` SET uuid = UUID() WHERE uuid IS NULL");
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->unique('uuid', "{$table}_uuid_unique");
            });
            foreach (['bi', 'ai', 'au', 'ad'] as $s) {
                DB::unprepared("DROP TRIGGER IF EXISTS sync_{$table}_{$s}");
            }
            DB::unprepared("CREATE TRIGGER sync_{$table}_bi BEFORE INSERT ON `$table` FOR EACH ROW
                BEGIN IF NEW.uuid IS NULL THEN SET NEW.uuid = UUID(); END IF; END");
            DB::unprepared("CREATE TRIGGER sync_{$table}_ai AFTER INSERT ON `$table` FOR EACH ROW
                BEGIN IF @sync_apply IS NULL THEN INSERT INTO sync_changes (tbl, uuid, op) VALUES ('$table', NEW.uuid, 'upsert'); END IF; END");
            DB::unprepared("CREATE TRIGGER sync_{$table}_au AFTER UPDATE ON `$table` FOR EACH ROW
                BEGIN IF @sync_apply IS NULL THEN INSERT INTO sync_changes (tbl, uuid, op) VALUES ('$table', NEW.uuid, 'upsert'); END IF; END");
            DB::unprepared("CREATE TRIGGER sync_{$table}_ad AFTER DELETE ON `$table` FOR EACH ROW
                BEGIN IF @sync_apply IS NULL THEN INSERT INTO sync_changes (tbl, uuid, op) VALUES ('$table', OLD.uuid, 'delete'); END IF; END");
        }
    }

    public function down()
    {
        // The uuid columns stay: dropping them would break rows already synced.
    }
};
