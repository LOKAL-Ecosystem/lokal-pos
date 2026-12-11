<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_registers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->string('name', 60);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['branch_id', 'name']);
        });

        Schema::create('cash_register_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('cash_register_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->decimal('opening_float', 15, 2);
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->decimal('expected_cash', 15, 2)->nullable();
            $table->decimal('counted_cash', 15, 2)->nullable();
            $table->decimal('difference', 15, 2)->nullable();
            $table->string('closing_note')->nullable();
            $table->timestamps();

            // Set while open, cleared on closing: the database allows one open
            // session per register and per person.
            $table->unsignedBigInteger('open_register_id')->nullable()->unique();
            $table->unsignedBigInteger('open_user_id')->nullable()->unique();

            $table->index(['branch_id', 'opened_at']);
        });

        // Append-only.
        Schema::create('cash_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_register_session_id')->constrained()->restrictOnDelete();
            $table->string('type', 10);
            $table->decimal('amount', 15, 2);
            $table->string('reason');
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('idempotency_key', 64);
            $table->string('request_hash', 64);
            $table->timestamp('occurred_at');

            $table->unique(['cash_register_session_id', 'idempotency_key'], 'cash_movements_key_unique');
        });
    }

    public function down(): void
    {
        foreach (['cash_movements', 'cash_register_sessions', 'cash_registers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
