<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The dashboard theme each user prefers (light, dark, glass). NULL = never chosen. */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasColumn('users', 'theme')) return;
        Schema::table('users', fn (Blueprint $t) => $t->string('theme', 20)->nullable());
    }

    public function down()
    {
        if (!Schema::hasColumn('users', 'theme')) return;
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('theme'));
    }
};
