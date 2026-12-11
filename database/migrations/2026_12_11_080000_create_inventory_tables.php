<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ingredients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('name', 150);
            $table->string('sku', 40)->nullable();
            // The base unit stock is counted in: g, ml or pcs.
            $table->string('unit', 8);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'sku']);
            $table->index(['organization_id', 'name']);
        });

        Schema::create('branch_inventories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('ingredient_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 15, 3)->default(0);
            $table->decimal('average_cost', 18, 6)->default(0);
            $table->decimal('minimum_quantity', 15, 3)->default(0);
            $table->timestamps();

            $table->unique(['branch_id', 'ingredient_id']);
        });

        // Append-only: corrections are new rows.
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('ingredient_id')->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->decimal('quantity', 15, 3);
            $table->decimal('unit_cost', 18, 6);
            $table->decimal('balance_after', 15, 3);
            $table->string('reference_type', 40);
            $table->unsignedBigInteger('reference_id');
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('reason')->nullable();
            $table->timestamp('occurred_at');

            // A document cannot be posted twice.
            $table->unique(['reference_type', 'reference_id', 'ingredient_id', 'type', 'branch_id'], 'stock_movements_posting_unique');
            $table->index(['branch_id', 'ingredient_id', 'occurred_at']);
            $table->index(['branch_id', 'occurred_at']);
        });

        Schema::create('stock_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->string('note')->nullable();
            $table->string('idempotency_key', 64);
            $table->string('request_hash', 64);
            $table->timestamps();

            $table->unique(['branch_id', 'idempotency_key']);
        });

        Schema::create('stock_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->string('status', 12);
            $table->string('reason');
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'status']);
        });

        Schema::create('stock_adjustment_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_adjustment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained()->restrictOnDelete();
            // Signed: negative takes stock away.
            $table->decimal('quantity', 15, 3);

            $table->unique(['stock_adjustment_id', 'ingredient_id'], 'adjustment_ingredient_unique');
        });

        Schema::create('stock_opnames', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->string('status', 12);
            $table->string('note')->nullable();
            $table->foreignId('started_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'status']);
        });

        Schema::create('stock_opname_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_opname_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained()->restrictOnDelete();
            $table->decimal('system_quantity', 15, 3);
            $table->decimal('counted_quantity', 15, 3)->nullable();

            $table->unique(['stock_opname_id', 'ingredient_id']);
        });
    }

    public function down(): void
    {
        foreach (['stock_opname_items', 'stock_opnames', 'stock_adjustment_items', 'stock_adjustments', 'stock_entries', 'stock_movements', 'branch_inventories', 'ingredients'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
