<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class AddDiscountsAndInsurance extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('insurers')) {
            Schema::create('insurers', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('name', 150);
                $table->string('name_ar', 150)->nullable();
                $table->string('vatin', 40)->nullable();
                $table->string('address', 255)->nullable();
                $table->string('phone', 40)->nullable();
                $table->string('email', 150)->nullable();
                $table->decimal('discount_percent', 5, 2)->default(0); // contract discount off the price list
                $table->string('patient_type', 12)->default('none');    // none | percent | fixed
                $table->decimal('patient_value', 12, 3)->default(0);
                $table->decimal('patient_max', 12, 3)->nullable();      // ceiling for a percentage share
                $table->text('excluded_categories')->nullable();        // paid fully by the patient
                $table->unsignedSmallInteger('credit_days')->default(30);
                $table->boolean('active')->default(true);
                $table->timestamps();
            });
        }

        // how a priced request is invoiced
        if (!Schema::hasTable('bills')) {
            Schema::create('bills', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('scan_request_id')->unique();
                $table->string('mode', 10)->default('cash'); // cash | insurance
                $table->decimal('discount_percent', 5, 2)->default(0);
                $table->string('discount_reason', 150)->nullable();
                $table->unsignedBigInteger('discount_by')->nullable();
                $table->unsignedBigInteger('insurer_id')->nullable()->index();
                $table->text('rules')->nullable(); // the company's terms on the day, so later changes do not alter the invoice
                $table->string('policy_no', 60)->nullable();
                $table->string('certificate_no', 60)->nullable();
                $table->string('employee_no', 60)->nullable();
                $table->string('class_name', 60)->nullable();
                $table->string('approval_no', 60)->nullable();
                $table->string('id_card', 60)->nullable();
                $table->string('nationality', 60)->nullable();
                $table->unsignedBigInteger('claim_id')->nullable()->index();
                $table->decimal('claimed_amount', 12, 3)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('claims')) {
            Schema::create('claims', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('insurer_id')->index();
                $table->string('status', 10)->default('draft'); // draft | submitted
                $table->date('submitted_on')->nullable();
                $table->decimal('rejected_amount', 12, 3)->default(0);
                $table->string('note', 255)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('claim_payments')) {
            Schema::create('claim_payments', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('claim_id')->index();
                $table->decimal('amount', 12, 3);
                $table->date('paid_on');
                $table->string('reference', 100)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        // a cashier sees prices, takes payments and may give a discount
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $view = Permission::findOrCreate('view prices', 'web');
        $discount = Permission::findOrCreate('apply discounts', 'web');
        Role::findOrCreate('CASHIER', 'web')->givePermissionTo($view, $discount);
        foreach (['SUPER_ADMIN', 'DEVELOPER', 'ADMIN'] as $name) {
            $role = Role::where('name', $name)->where('guard_name', 'web')->first();
            if ($role) $role->givePermissionTo($discount);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down()
    {
        foreach (['claim_payments', 'claims', 'bills', 'insurers'] as $table) Schema::dropIfExists($table);
    }
}
