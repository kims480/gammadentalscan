<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 3D imaging: every tooth becomes its own service (code cbct.tooth.UR1 ... LL8), starting at the price the
 * shared "CBCT - Single Tooth" service had; that shared service is then removed.
 */
class PriceEachTooth extends Migration
{
    const QUADRANTS = ['UR' => ['Upper Right', 1], 'UL' => ['Upper Left', 2], 'LL' => ['Lower Left', 3], 'LR' => ['Lower Right', 4]];

    public function up()
    {
        $shared = DB::table('services')->where('code', 'cbct.tooth')->first();
        $price = $shared && $shared->price !== null ? $shared->price : 500;
        $now = now();
        $sort = $shared ? (int) $shared->sort : 190;
        foreach (self::QUADRANTS as $q => [$label, $fdi]) {
            for ($n = 1; $n <= 8; $n++) {
                $code = "cbct.tooth.$q$n";
                if (DB::table('services')->where('code', $code)->exists()) {
                    continue;
                }
                DB::table('services')->insert([
                    'code' => $code, 'name' => 'CBCT - Tooth ' . ($fdi * 10 + $n) . " ($label)", 'category' => '3D Imaging (CBCT)',
                    'price' => $price, 'sort' => $sort, 'available' => true, 'on_website' => false, 'show_price' => true,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
        DB::table('services')->where('code', 'cbct.tooth')->delete();
    }

    public function down()
    {
        // prices may have been edited since: leave the services in place
    }
}
