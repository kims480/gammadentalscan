<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Services and prices, offers, loyalty points with rewards, and ratings. */
class BuildServicesOffersPoints extends Migration
{
    private function column(string $table, string $name, \Closure $add): void
    {
        if (!Schema::hasColumn($table, $name)) {
            Schema::table($table, $add);
        }
    }

    public function up()
    {
        // `services` and `points` already exist as empty tables (id + timestamps)
        $this->column('services', 'name', fn (Blueprint $t) => $t->string('name', 150)->default(''));
        $this->column('services', 'name_ar', fn (Blueprint $t) => $t->string('name_ar', 150)->nullable());
        $this->column('services', 'category', fn (Blueprint $t) => $t->string('category', 60)->nullable());
        $this->column('services', 'description', fn (Blueprint $t) => $t->text('description')->nullable());
        $this->column('services', 'description_ar', fn (Blueprint $t) => $t->text('description_ar')->nullable());
        $this->column('services', 'price', fn (Blueprint $t) => $t->decimal('price', 10, 3)->nullable());
        $this->column('services', 'available', fn (Blueprint $t) => $t->boolean('available')->default(true));
        $this->column('services', 'on_website', fn (Blueprint $t) => $t->boolean('on_website')->default(true));
        $this->column('services', 'show_price', fn (Blueprint $t) => $t->boolean('show_price')->default(true));
        $this->column('services', 'sort', fn (Blueprint $t) => $t->integer('sort')->default(0));

        if (!Schema::hasTable('offers')) {
            Schema::create('offers', function (Blueprint $t) {
                $t->id();
                $t->string('title', 150);
                $t->string('title_ar', 150)->nullable();
                $t->text('description')->nullable();
                $t->text('description_ar')->nullable();
                $t->unsignedTinyInteger('discount')->nullable();
                $t->date('starts_on');
                $t->date('ends_on');
                $t->string('audience', 10)->default('all');   // all | doctors | selected
                $t->json('doctor_ids')->nullable();
                $t->boolean('on_website')->default(false);
                $t->timestamp('notified_at')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
            });
        }

        // a ledger: positive = earned, negative = redeemed or corrected
        $this->column('points', 'user_id', fn (Blueprint $t) => $t->unsignedBigInteger('user_id')->nullable()->index());
        $this->column('points', 'patient_id', fn (Blueprint $t) => $t->unsignedBigInteger('patient_id')->nullable()->index());
        $this->column('points', 'request_id', fn (Blueprint $t) => $t->unsignedBigInteger('request_id')->nullable()->index());
        $this->column('points', 'amount', fn (Blueprint $t) => $t->integer('amount')->default(0));
        $this->column('points', 'kind', fn (Blueprint $t) => $t->string('kind', 20)->default('manual'));
        $this->column('points', 'reason', fn (Blueprint $t) => $t->string('reason', 190)->nullable());
        $this->column('points', 'created_by', fn (Blueprint $t) => $t->unsignedBigInteger('created_by')->nullable());

        if (!Schema::hasTable('rewards')) {
            Schema::create('rewards', function (Blueprint $t) {
                $t->id();
                $t->string('title', 150);
                $t->unsignedInteger('cost');
                $t->string('audience', 10)->default('doctor');  // doctor | patient
                $t->boolean('active')->default(true);
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('ratings')) {
            Schema::create('ratings', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('request_id');
                $t->string('source', 10);                        // doctor | patient
                $t->unsignedBigInteger('user_id')->nullable();
                $t->unsignedBigInteger('patient_id')->nullable();
                $t->unsignedTinyInteger('stars');
                $t->string('comment', 500)->nullable();
                $t->boolean('published')->default(false);
                $t->timestamps();
                $t->unique(['request_id', 'source']);
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('ratings');
        Schema::dropIfExists('rewards');
        Schema::dropIfExists('offers');
    }
}
