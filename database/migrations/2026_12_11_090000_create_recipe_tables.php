<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Belongs to exactly one variant or one modifier.
        Schema::create('recipes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('modifier_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('recipe_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recipe_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained()->restrictOnDelete();
            // Set on modifiers only: this ingredient takes the place of that one,
            // in the quantity the variant uses, so no quantity is stored.
            $table->foreignId('replaces_ingredient_id')->nullable()->constrained('ingredients')->restrictOnDelete();
            $table->decimal('quantity', 15, 3)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recipe_items');
        Schema::dropIfExists('recipes');
    }
};
