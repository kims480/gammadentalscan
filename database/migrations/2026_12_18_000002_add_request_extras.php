<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Patient age, request payment method, request feedback, and request notes
 * (each note remembers the Process status the request was in when written).
 */
class AddRequestExtras extends Migration
{
    public function up()
    {
        Schema::table('patients', function (Blueprint $table) {
            // typed age, used when there is no date of birth
            $table->unsignedSmallInteger('age')->nullable();
        });

        Schema::table('scan_requests', function (Blueprint $table) {
            $table->string('payment_method', 20)->nullable();
            $table->unsignedTinyInteger('feedback_rating')->nullable();
            $table->text('feedback_comment')->nullable();
            $table->timestamp('feedback_at')->nullable();
        });

        Schema::create('request_notes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('scan_request_id');
            $table->unsignedBigInteger('user_id')->nullable();
            // scan_requests.status when the note was written (1 Dispatched ... 5 Delivered, 9 Rejected, 10 Canceled)
            $table->unsignedTinyInteger('status_id')->nullable();
            $table->text('body');
            // internal notes are visible to staff only, not to the referring doctor
            $table->boolean('is_internal')->default(false);
            $table->timestamps();

            $table->foreign('scan_request_id')->references('id')->on('scan_requests')->onDelete('cascade');
            $table->index(['scan_request_id', 'created_at']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('request_notes');

        Schema::table('scan_requests', function (Blueprint $table) {
            $table->dropColumn(['payment_method', 'feedback_rating', 'feedback_comment', 'feedback_at']);
        });

        Schema::table('patients', function (Blueprint $table) {
            $table->dropColumn('age');
        });
    }
}
