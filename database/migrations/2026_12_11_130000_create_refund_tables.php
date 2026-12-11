<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('cancelled_at')->nullable()->after('completed_at');
        });

        // A void or a refund: asked for, then approved or rejected. The sale stays as it was.
        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            // Set only while pending, so an order has one request at a time.
            $table->unsignedBigInteger('pending_order_id')->nullable()->unique();
            $table->string('type', 8);
            $table->string('status', 8);
            $table->string('reason');
            // How the money goes back; a void reverses the payments themselves.
            $table->string('method', 20)->nullable();
            $table->string('reference', 100)->nullable();
            $table->decimal('amount', 15, 2);
            $table->decimal('rounding', 15, 2)->default(0);
            // What it takes off the sales figures.
            $table->decimal('net_value', 15, 2);
            $table->decimal('service_value', 15, 2);
            $table->decimal('tax_value', 15, 2);
            $table->decimal('restocked_cost', 15, 2)->default(0);
            // The drawer the cash came out of.
            $table->foreignId('cash_register_session_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('decision_note')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->date('business_date')->nullable();
            $table->string('idempotency_key', 64);
            $table->string('request_hash', 64);
            $table->timestamps();

            $table->unique(['order_id', 'idempotency_key']);
            $table->index(['branch_id', 'status']);
            $table->index(['branch_id', 'business_date']);
        });

        Schema::create('refund_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('refund_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_item_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('quantity');
            // Unopened goods go back on the shelf; a drink already made does not.
            $table->boolean('restock')->default(false);

            $table->unique(['refund_id', 'order_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refund_items');
        Schema::dropIfExists('refunds');
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('cancelled_at'));
    }
};
