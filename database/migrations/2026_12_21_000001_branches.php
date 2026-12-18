<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-branch: one system, the branch is stored on each record.
 * Existing data all belongs to the main branch (Nasr City).
 */
class Branches extends Migration
{
    private const SCOPED = ['users', 'scan_requests', 'queue_tokens', 'payments', 'bills'];

    public function up()
    {
        Schema::create('branches', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->string('name', 80);
            $t->string('name_ar', 80)->nullable();
            $t->string('code', 12)->unique();
            $t->boolean('is_main')->default(false);
            $t->boolean('active')->default(true);
            $t->string('address', 255)->nullable();
            $t->string('phone', 40)->nullable();
            $t->text('rooms')->nullable(); // JSON list of room names
            $t->timestamps();
        });

        $rooms = DB::table('app_settings')->where('key', 'queue_rooms')->value('value');
        $mainRooms = $rooms ?: json_encode(['Room 1', 'Room 2']);
        $now = now();
        DB::table('branches')->insert([
            ['name' => 'Nasr City', 'name_ar' => 'مدينة نصر', 'code' => 'NSR', 'is_main' => true, 'active' => true, 'rooms' => $mainRooms, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Heliopolis', 'name_ar' => 'مصر الجديدة', 'code' => 'HEL', 'is_main' => false, 'active' => true, 'rooms' => json_encode(['Room 1']), 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Mohandessin', 'name_ar' => 'المهندسين', 'code' => 'MOH', 'is_main' => false, 'active' => true, 'rooms' => json_encode(['Room 1']), 'created_at' => $now, 'updated_at' => $now],
        ]);
        $main = DB::table('branches')->where('is_main', true)->value('id');

        foreach (self::SCOPED as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->unsignedBigInteger('branch_id')->nullable()->index();
            });
            DB::table($table)->update(['branch_id' => $main]);
        }

        // Token numbers restart per branch each day.
        Schema::table('queue_tokens', function (Blueprint $t) {
            $t->dropUnique('queue_tokens_day_number_unique');
            $t->unique(['branch_id', 'day', 'number'], 'queue_tokens_branch_day_number_unique');
        });

        Schema::create('branch_transfers', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedBigInteger('scan_request_id')->nullable()->index();
            $t->unsignedBigInteger('queue_token_id')->nullable();
            $t->unsignedBigInteger('from_branch_id');
            $t->unsignedBigInteger('to_branch_id');
            $t->string('note', 300)->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('branch_transfers');
        Schema::table('queue_tokens', function (Blueprint $t) {
            $t->dropUnique('queue_tokens_branch_day_number_unique');
            $t->unique(['day', 'number'], 'queue_tokens_day_number_unique');
        });
        foreach (self::SCOPED as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropColumn('branch_id');
            });
        }
        Schema::dropIfExists('branches');
    }
}
