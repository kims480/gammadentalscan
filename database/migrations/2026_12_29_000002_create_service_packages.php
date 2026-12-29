<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Service packages: several services sold together for one lump-sum price (see App\Services\Pricing). Synced like the services. */
return new class extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('service_packages')) {
            Schema::create('service_packages', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->char('uuid', 36)->nullable()->unique('service_packages_uuid_unique');
                $t->string('name', 150);
                $t->string('name_ar', 150)->nullable();
                $t->decimal('price', 10, 3);
                $t->json('items');                             // [{code}, {code: "cbct.tooth.*", min, max|null}]
                $t->boolean('active')->default(true);
                $t->boolean('allow_offers')->default(false);   // may a percentage offer lower this price further?
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
            });
        }
        if (DB::getDriverName() !== 'mysql') return;
        $t = 'service_packages';
        foreach (['bi', 'ai', 'au', 'ad'] as $s) DB::unprepared("DROP TRIGGER IF EXISTS sync_{$t}_{$s}");
        DB::unprepared("CREATE TRIGGER sync_{$t}_bi BEFORE INSERT ON `$t` FOR EACH ROW
            BEGIN IF NEW.uuid IS NULL THEN SET NEW.uuid = UUID(); END IF; END");
        foreach (['ai' => ['INSERT', 'NEW', 'upsert'], 'au' => ['UPDATE', 'NEW', 'upsert'], 'ad' => ['DELETE', 'OLD', 'delete']] as $s => [$event, $row, $op]) {
            DB::unprepared("CREATE TRIGGER sync_{$t}_{$s} AFTER $event ON `$t` FOR EACH ROW
                BEGIN IF @sync_apply IS NULL THEN INSERT INTO sync_changes (tbl, uuid, op) VALUES ('$t', $row.uuid, '$op'); END IF; END");
        }
    }

    public function down()
    {
        Schema::dropIfExists('service_packages'); // its triggers go with it
    }
};
