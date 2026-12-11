<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('timezone', 64)->default('Asia/Jakarta');
            $table->char('currency', 3)->default('IDR');
            $table->timestamps();
        });

        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('code', 12);
            $table->string('name');
            $table->text('address')->nullable();
            $table->string('phone', 30)->nullable();
            // The foreign key is added once the employees table exists.
            $table->unsignedBigInteger('manager_employee_id')->nullable();
            $table->json('operating_hours')->nullable();
            $table->string('timezone', 64)->nullable();
            $table->boolean('is_active')->default(true);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->boolean('tax_inclusive')->default(false);
            $table->boolean('tax_on_service')->default(true);
            $table->decimal('service_charge_rate', 5, 2)->default(0);
            $table->unsignedInteger('cash_rounding')->default(0);
            $table->boolean('allow_negative_stock')->default(false);
            $table->boolean('allow_open_bill')->default(false);
            $table->json('receipt_settings')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'code']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('id')->constrained()->restrictOnDelete();
            $table->boolean('is_active')->default(true)->after('password');
        });

        // Accounts created before organizations existed get a first one.
        if (DB::table('users')->exists()) {
            $id = DB::table('organizations')->insertGetId([
                'name' => 'Lokal',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('users')->update(['organization_id' => $id]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('organization_id')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('organization_id');
            $table->dropColumn('is_active');
        });
        Schema::dropIfExists('branches');
        Schema::dropIfExists('organizations');
    }
};
