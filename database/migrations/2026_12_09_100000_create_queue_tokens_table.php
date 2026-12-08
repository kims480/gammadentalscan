<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateQueueTokensTable extends Migration
{
    public function up()
    {
        if (Schema::hasTable('queue_tokens')) {
            return;
        }
        Schema::create('queue_tokens', function (Blueprint $t) {
            $t->id();
            $t->date('day');
            $t->unsignedSmallInteger('number');              // restarts every day
            $t->dateTime('scheduled_at');
            $t->unsignedBigInteger('patient_id')->nullable();
            $t->string('name', 150);
            $t->string('phone', 30)->nullable();
            $t->string('email', 190)->nullable();
            $t->unsignedBigInteger('request_id')->nullable();
            $t->string('service', 150)->nullable();
            $t->string('room', 40)->nullable();
            $t->boolean('priority')->default(false);
            $t->string('status', 12)->default('waiting');     // waiting|called|serving|done|no_show|cancelled
            $t->string('notes', 300)->nullable();
            $t->timestamp('called_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamp('notified_at')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->unique(['day', 'number']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('queue_tokens');
    }
}
