<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The last fields of a driver's file: the truck's insurance, and how the driver wants to be paid (ADR 0014). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicles', function (Blueprint $table): void {
            $table->date('insurance_expires_on')->nullable()->after('registration_expires_on');
        });
        Schema::table('drivers', function (Blueprint $table): void {
            $table->string('pay_method', 16)->nullable()->after('is_available');
            // A number that changed a day before the money goes out is worth a call.
            $table->timestamp('pay_changed_at')->nullable()->after('pay_method');
        });
        Schema::table('driver_private_details', function (Blueprint $table): void {
            $table->text('pay_account')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('driver_private_details', fn (Blueprint $table) => $table->dropColumn('pay_account'));
        Schema::table('drivers', fn (Blueprint $table) => $table->dropColumn(['pay_method', 'pay_changed_at']));
        Schema::table('vehicles', fn (Blueprint $table) => $table->dropColumn('insurance_expires_on'));
    }
};
