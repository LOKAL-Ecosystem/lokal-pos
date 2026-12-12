<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('income_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->date('income_date');
            $table->decimal('amount', 15, 2);
            // What it was for, e.g. selling used equipment or a venue rental.
            $table->string('description');
            $table->string('payer', 120)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('idempotency_key', 64);
            $table->string('request_hash', 64);
            $table->timestamps();

            $table->unique(['branch_id', 'idempotency_key']);
            $table->index(['branch_id', 'income_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('income_records');
    }
};
