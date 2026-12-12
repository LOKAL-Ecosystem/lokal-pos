<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Shared by every branch of the business.
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'name']);
            $table->index(['organization_id', 'phone']);
        });

        // Three per business: what spending buys, and how fast points come.
        Schema::create('membership_levels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('position');
            $table->string('name', 60);
            $table->decimal('min_spend', 15, 2);
            $table->decimal('points_multiplier', 4, 2);
            $table->timestamps();

            $table->unique(['organization_id', 'position']);
        });

        Schema::create('loyalty_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->unique()->constrained()->restrictOnDelete();
            // Signed: points earned on a sale that is later refunded may already be spent.
            $table->integer('points_balance')->default(0);
            $table->decimal('lifetime_spend', 15, 2)->default(0);
            $table->foreignId('membership_level_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        // Append-only: a correction is a new row.
        Schema::create('loyalty_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('loyalty_account_id')->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->integer('points');
            $table->integer('balance_after');
            $table->foreignId('order_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('refund_id')->nullable()->constrained()->restrictOnDelete();
            // One per document and kind (earn:12), so a repeat cannot post twice.
            $table->string('reference', 60)->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('reason')->nullable();
            $table->timestamp('created_at');

            $table->index(['loyalty_account_id', 'id']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->after('customer_name')->constrained()->restrictOnDelete();
            $table->unsignedInteger('loyalty_points_redeemed')->default(0)->after('order_discount');
            // The part of order_discount that points paid for.
            $table->decimal('loyalty_discount', 15, 2)->default(0)->after('loyalty_points_redeemed');
            $table->unsignedInteger('loyalty_points_earned')->default(0)->after('loyalty_discount');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_id');
            $table->dropColumn(['loyalty_points_redeemed', 'loyalty_discount', 'loyalty_points_earned']);
        });
        Schema::dropIfExists('loyalty_transactions');
        Schema::dropIfExists('loyalty_accounts');
        Schema::dropIfExists('membership_levels');
        Schema::dropIfExists('customers');
    }
};
