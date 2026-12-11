<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dining_tables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->string('name', 40);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['branch_id', 'name']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('dining_table_id')->nullable()->after('type')->constrained()->restrictOnDelete();
            // How the discounts were typed, to price an open bill again after it changes.
            $table->string('discount_type', 8)->nullable()->after('order_discount');
            $table->decimal('discount_value', 15, 2)->nullable()->after('discount_type');
            $table->unsignedInteger('receipt_prints')->default(0);
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->string('discount_type', 8)->nullable()->after('discount');
            $table->decimal('discount_value', 15, 2)->nullable()->after('discount_type');
        });

        DB::table('orders')->where('order_discount', '>', 0)->update(['discount_type' => 'amount', 'discount_value' => DB::raw('order_discount')]);
        DB::table('order_items')->where('discount', '>', 0)->update(['discount_type' => 'amount', 'discount_value' => DB::raw('discount')]);

        // Append-only: what was added to or taken off an unpaid order, and by whom.
        Schema::create('order_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('type', 8);
            $table->json('items');
            $table->string('reason')->nullable();
            $table->boolean('wasted')->default(false);
            $table->string('idempotency_key', 64);
            $table->string('request_hash', 64);
            $table->timestamp('occurred_at');

            $table->unique(['order_id', 'idempotency_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_changes');
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn(['discount_type', 'discount_value']));
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dining_table_id');
            $table->dropColumn(['discount_type', 'discount_value', 'receipt_prints']);
        });
        Schema::dropIfExists('dining_tables');
    }
};
