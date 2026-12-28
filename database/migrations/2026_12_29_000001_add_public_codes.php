<?php

use App\Support\PublicCode;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PNT-00000001 for every patient and DCTR-00000001 for every doctor, existing ones included (oldest first).
 *
 * Online: every row gets its ID here, and every user with the DOCTOR role gets a doctors row. The updates go through
 * the change log, so the clinics receive them. On a clinic PC nothing is numbered here: the online server already
 * did it, and the next sync asks for the IDs (SyncClient::fetchCodes), so one person never has two.
 */
return new class extends Migration
{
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
        foreach (['patients', 'doctors'] as $table) {
            if (Schema::hasColumn($table, 'code')) continue;
            Schema::table($table, function (Blueprint $t) {
                $t->string('code', 16)->nullable()->unique();
            });
        }

        if (config('sync.enabled') && config('sync.role') === 'clinic') return;

        foreach (DB::table('branches')->whereNull('number_block')->orderBy('id')->pluck('id') as $id) {
            DB::table('branches')->where('id', $id)->update(['number_block' => PublicCode::nextBlock()]);
        }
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
        PublicCode::fillMissing('patients');
        PublicCode::fillMissing('doctors');
    }

    public function down()
    {
        foreach (['patients', 'doctors'] as $table) {
            if (!Schema::hasColumn($table, 'code')) continue;
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->dropUnique("{$table}_code_unique");
                $t->dropColumn('code');
            });
        }
        if (Schema::hasColumn('branches', 'number_block')) {
            Schema::table('branches', function (Blueprint $t) {
                $t->dropUnique('branches_number_block_unique');
                $t->dropColumn('number_block');
            });
        }
        Schema::dropIfExists('id_counters');
    }
};
