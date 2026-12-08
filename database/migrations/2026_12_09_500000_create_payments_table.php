<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreatePaymentsTable extends Migration
{
    public function up()
    {
        if (Schema::hasTable('payments')) return;
        Schema::create('payments', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('scan_request_id')->index();
            $table->decimal('amount', 12, 3);
            $table->string('method', 20);
            $table->date('paid_on')->index();
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('voided_by')->nullable();
            $table->timestamps();
            $table->softDeletes(); // money records are voided, never erased
        });
    }

    public function down()
    {
        Schema::dropIfExists('payments');
    }
}
