<?php

use App\Support\PublicCode;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PNT-00000001 becomes the primary key of every patient and DCTR-00000001 of every doctor. The old auto numbers are
 * replaced (oldest first) in the two tables and in every column that points at them, and are gone afterwards.
 *
 * Every step looks at what is already done, so running it again after an interruption finishes the job.
 * There is no way back except the backup taken before it: the old numbers are not kept.
 */
return new class extends Migration
{
    const ID = 'VARCHAR(16) CHARACTER SET ascii COLLATE ascii_general_ci';

    public function up()
    {
        if (!Schema::hasTable('id_counters')) {
            Schema::create('id_counters', function (Blueprint $t) {
                $t->string('k', 40)->primary();
                $t->unsignedBigInteger('last')->default(0);
            });
        }
        if (!Schema::hasColumn('branches', 'number_block')) {
            Schema::table('branches', function (Blueprint $t) {
                $t->unsignedTinyInteger('number_block')->nullable()->unique();
            });
        }
        foreach (DB::table('branches')->whereNull('number_block')->orderBy('id')->pluck('id') as $id) {
            DB::table('branches')->where('id', $id)->update(['number_block' => PublicCode::nextBlock()]);
        }

        $this->doctorRows();
        // every row would otherwise be logged as edited; clinic PCs are set up from a copy of this database afterwards
        DB::statement('SET @sync_apply = 1');
        try {
            foreach (array_keys(PublicCode::PREFIX) as $table) $this->convert($table);
            $this->offers();
        } finally {
            DB::statement('SET @sync_apply = NULL');
        }
        DB::statement('DROP VIEW IF EXISTS _doctors_patients');
        DB::statement('CREATE VIEW `_doctors_patients` AS SELECT doctors.id AS `doctor_id`, doctors.name, patients.* FROM doctors INNER JOIN patients ON patients.refered_by = doctors.user_id');
    }

    /** Everyone with the DOCTOR role gets a doctors row, and so an ID. Only while the ids are still numbers. */
    private function doctorRows(): void
    {
        if ($this->converted('doctors')) return;
        $doctors = DB::table('users')
            ->join('model_has_roles as m', function ($j) {
                $j->on('m.model_id', '=', 'users.id')->where('m.model_type', 'App\\Models\\User');
            })
            ->join('roles', 'roles.id', '=', 'm.role_id')->where('roles.name', 'DOCTOR')
            ->whereNotIn('users.id', DB::table('doctors')->whereNotNull('user_id')->select('user_id'))
            ->orderBy('users.id')->distinct()->get(['users.id', 'users.name']);
        foreach ($doctors as $u) {
            DB::table('doctors')->insert(['user_id' => $u->id, 'name' => $u->name, 'active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function converted(string $table): bool
    {
        return stripos(DB::selectOne("SHOW COLUMNS FROM `$table` WHERE Field = 'id'")->Type, 'int') === false
            && !DB::table($table)->where('id', 'not like', PublicCode::PREFIX[$table] . '%')->exists();
    }

    private function convert(string $table): void
    {
        $prefix = PublicCode::PREFIX[$table];
        if (!$this->converted($table)) {
            // 1) which number becomes which ID, written down first so an interrupted run continues with the same answer
            $map = "id_map_$table";
            DB::statement("CREATE TABLE IF NOT EXISTS `$map` (old_id " . self::ID . ' NOT NULL PRIMARY KEY, new_id ' . self::ID . ' NOT NULL UNIQUE)');
            $n = DB::table($map)->count();
            [$from] = PublicCode::range();
            foreach (DB::table($table)->where('id', 'not like', "$prefix%")->orderByRaw('CAST(id AS UNSIGNED)')->pluck('id') as $id) {
                if (DB::table($map)->where('old_id', (string) $id)->exists()) continue;
                DB::table($map)->insert(['old_id' => (string) $id, 'new_id' => PublicCode::format($table, $from + $n++)]);
            }

            // 2) the links to other tables come off, then every column that holds one of these ids is translated
            foreach (DB::select('SELECT TABLE_NAME AS t, CONSTRAINT_NAME AS c FROM information_schema.KEY_COLUMN_USAGE
                WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = ?', [$table]) as $fk) {
                DB::statement("ALTER TABLE `{$fk->t}` DROP FOREIGN KEY `{$fk->c}`");
            }
            foreach (PublicCode::children($table) as $child => $col) {
                $null = $this->nullable($child, $col) ? 'NULL' : 'NOT NULL';
                DB::statement("ALTER TABLE `$child` MODIFY `$col` " . self::ID . " $null");
                DB::statement("UPDATE `$child` c JOIN `$map` m ON m.old_id = c.`$col` SET c.`$col` = m.new_id");
                if ($null === 'NULL') { // pointed at somebody who no longer exists
                    DB::table($child)->whereNotNull($col)->where($col, 'not like', "$prefix%")->update([$col => null]);
                }
            }

            // 3) the table itself
            DB::statement("ALTER TABLE `$table` MODIFY id " . self::ID . ' NOT NULL');
            DB::statement("UPDATE `$table` t JOIN `$map` m ON m.old_id = t.id SET t.id = m.new_id");
        }

        // 4) the links go back on, and follow if an ID ever has to change (two offline branches, see ChangeApplier)
        foreach (PublicCode::children($table) as $child => $col) {
            $name = "{$child}_{$col}_foreign";
            $has = DB::selectOne('SELECT COUNT(*) AS n FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ?', [$child, $name]);
            if ($has->n) continue;
            $delete = $this->nullable($child, $col) ? 'SET NULL' : 'CASCADE';
            DB::statement("ALTER TABLE `$child` ADD CONSTRAINT `$name` FOREIGN KEY (`$col`) REFERENCES `$table` (id) ON DELETE $delete ON UPDATE CASCADE");
        }
    }

    private function offers(): void
    {
        if (!Schema::hasTable('id_map_patients')) return;
        $map = DB::table('id_map_patients')->pluck('new_id', 'old_id');
        foreach (DB::table('offers')->whereNotNull('patient_ids')->get(['id', 'patient_ids']) as $o) {
            $ids = array_values(array_filter(array_map(function ($v) use ($map) {
                return PublicCode::tableOf($v) ? $v : ($map[(string) $v] ?? null);
            }, json_decode($o->patient_ids, true) ?: [])));
            DB::table('offers')->where('id', $o->id)->update(['patient_ids' => json_encode($ids)]);
        }
        foreach (array_keys(PublicCode::PREFIX) as $table) Schema::dropIfExists("id_map_$table");
    }

    private function nullable(string $table, string $col): bool
    {
        return DB::selectOne("SHOW COLUMNS FROM `$table` WHERE Field = ?", [$col])->Null === 'YES';
    }

    public function down()
    {
        throw new \RuntimeException('The old patient and doctor numbers are gone. To go back, restore the database backup taken before this migration.');
    }
};
