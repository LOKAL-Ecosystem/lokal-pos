<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            // The most a seller without sales.discount may take off an order.
            $table->decimal('cashier_discount_limit', 5, 2)->default(0)->after('cash_rounding');
        });

        Schema::create('document_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->date('business_date');
            $table->unsignedInteger('last_number')->default(0);

            $table->unique(['branch_id', 'type', 'business_date']);
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            // Chosen by the client, so a resent order is recognised.
            $table->uuid()->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->string('order_number', 30);
            $table->string('receipt_number', 30)->nullable();
            $table->date('business_date');
            $table->string('type', 12);
            $table->string('customer_name', 100)->nullable();
            $table->string('notes')->nullable();
            $table->string('status', 12);
            $table->string('payment_status', 20);
            $table->foreignId('cashier_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('cash_register_session_id')->nullable()->constrained()->restrictOnDelete();

            $table->decimal('gross_amount', 15, 2);
            $table->decimal('item_discount', 15, 2);
            $table->decimal('order_discount', 15, 2);
            $table->decimal('service_charge', 15, 2);
            $table->decimal('tax_amount', 15, 2);
            $table->decimal('rounding', 15, 2)->default(0);
            $table->decimal('total', 15, 2);
            $table->decimal('cogs_total', 15, 2)->default(0);
            $table->decimal('tax_rate', 5, 2);
            $table->boolean('tax_inclusive');
            $table->boolean('tax_on_service');
            $table->decimal('service_charge_rate', 5, 2);

            $table->string('idempotency_key', 64);
            $table->string('request_hash', 64);
            // Only for an order paid after it was placed.
            $table->string('payment_key', 64)->nullable();
            $table->string('payment_hash', 64)->nullable();

            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('stock_deducted_at')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'idempotency_key']);
            $table->unique(['branch_id', 'order_number']);
            $table->unique(['branch_id', 'receipt_number']);
            $table->index(['branch_id', 'business_date', 'payment_status']);
            $table->index(['branch_id', 'status']);
        });

        // Names, prices and costs are copied: the menu may change afterwards.
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();
            $table->string('product_name');
            $table->string('variant_name', 60);
            $table->string('category_name', 100);
            $table->unsignedSmallInteger('quantity');
            $table->decimal('unit_price', 15, 2);
            $table->decimal('gross_amount', 15, 2);
            $table->decimal('discount', 15, 2);
            $table->decimal('allocated_order_discount', 15, 2);
            $table->decimal('line_total', 15, 2);
            // Per unit: the typed cost if there is no recipe, plus the ingredients once deducted.
            $table->decimal('unit_cost', 18, 6)->default(0);
            $table->string('notes')->nullable();
        });

        Schema::create('order_item_modifiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('modifier_id')->constrained()->restrictOnDelete();
            $table->string('group_name', 100);
            $table->string('name', 100);
            $table->decimal('price', 15, 2);
        });

        // What the line takes from stock, fixed when the order is placed.
        Schema::create('order_item_consumptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('ingredient_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 15, 3);
            $table->decimal('unit_cost', 18, 6)->default(0);

            $table->unique(['order_item_id', 'ingredient_id']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('cash_register_session_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('method', 20);
            $table->decimal('amount', 15, 2);
            $table->decimal('tendered', 15, 2)->nullable();
            $table->decimal('change_amount', 15, 2)->nullable();
            $table->string('reference', 100)->nullable();
            $table->string('status', 12);
            $table->timestamp('paid_at');

            $table->index(['cash_register_session_id', 'method']);
            $table->index(['method', 'paid_at']);
        });
    }

    public function down(): void
    {
        foreach (['payments', 'order_item_consumptions', 'order_item_modifiers', 'order_items', 'orders', 'document_sequences'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('branches', fn (Blueprint $table) => $table->dropColumn('cashier_discount_limit'));
    }
};
