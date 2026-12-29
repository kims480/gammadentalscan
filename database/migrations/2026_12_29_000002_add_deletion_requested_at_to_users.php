<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When someone deleted their own account. Tells it apart from an account a super admin removed: only the first kind has
 * its contact details erased after the waiting time (App\Services\AccountDeletion).
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasColumn('users', 'deletion_requested_at')) return;
        Schema::table('users', fn (Blueprint $t) => $t->timestamp('deletion_requested_at')->nullable()->index());
    }

    public function down()
    {
        if (!Schema::hasColumn('users', 'deletion_requested_at')) return;
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('deletion_requested_at'));
    }
};
