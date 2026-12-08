<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Every option of the New scan request form as a service (Administration > Content & growth > Services),
 * at a starting price of 500. Names follow resources/js/components/requests/newrequest/config.js.
 * They start hidden from the public website until the prices have been reviewed.
 * Existing services (same category and name) are left untouched.
 */
class SeedServicesFromRequestForm extends Migration
{
    const PRICE = 500;

    const ITEMS = [
        'Purpose of scan' => ['Impaction', '3D Print', 'Endo-TTT', 'Guided Surgery', 'Implant', 'Lesion', 'Orthodontics', 'Photo DSD', 'TMJ'],
        '2D Imaging' => [
            'Digital Panoramic', 'Digital Lateral Cephalometry', 'Digital P.A Cephalometry', 'Cephalometry Analysis',
            "Water's View (Sinus View)", 'Hand-Wrist', 'TMJ View - Right', 'TMJ View - Left', 'TMJ View - Both',
        ],
        '3D Imaging (CBCT)' => [
            'CBCT - Single Tooth', 'CBCT - Upper Right Quadrant', 'CBCT - Upper Left Quadrant',
            'CBCT - Lower Right Quadrant', 'CBCT - Lower Left Quadrant', 'CBCT - Full Mouth',
        ],
        'Photography' => ['Digital Smile Design (DSD)', 'Cast Model Scan', 'Upper Arch', 'DSD Photography', 'Lower Arch', 'Treatment Simulation'],
        '3D Printing' => ['Surgical Guide', 'DSD Model', 'Bone Model'],
        'Delivery' => ['CD Only', 'CD & Film', 'Report'],
    ];

    public function up()
    {
        $sort = 0;
        $now = now();
        foreach (self::ITEMS as $category => $names) {
            foreach ($names as $name) {
                $sort += 10;
                if (DB::table('services')->where('category', $category)->where('name', $name)->exists()) {
                    continue;
                }
                DB::table('services')->insert([
                    'name' => $name, 'category' => $category, 'price' => self::PRICE, 'sort' => $sort,
                    'available' => true, 'on_website' => false, 'show_price' => true,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down()
    {
        // prices may have been edited since: leave the services in place
    }
}
