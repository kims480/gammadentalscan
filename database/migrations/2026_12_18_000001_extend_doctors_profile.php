<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Doctor profile data (address, notes, keywords, extra phone),
 * clinics, and a flag for doctors that exist without a login.
 */
class ExtendDoctorsProfile extends Migration
{
    public function up()
    {
        Schema::table('doctors', function (Blueprint $table) {
            $table->string('address', 500)->nullable();
            $table->string('phone2', 40)->nullable();
            $table->text('notes')->nullable();
            $table->string('keywords', 500)->nullable();
            // where the record came from: manual | request | excel
            $table->string('source', 20)->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            // false = record only (created from New Request / Excel import), cannot sign in
            $table->boolean('login_enabled')->default(true);
        });

        Schema::create('doctor_clinics', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('doctor_id');
            $table->string('name')->nullable();
            $table->string('address', 500)->nullable();
            $table->string('phone', 40)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();

            $table->foreign('doctor_id')->references('id')->on('doctors')->onDelete('cascade');
        });
    }

    public function down()
    {
        Schema::dropIfExists('doctor_clinics');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('login_enabled');
        });

        Schema::table('doctors', function (Blueprint $table) {
            $table->dropColumn(['address', 'phone2', 'notes', 'keywords', 'source']);
        });
    }
}
