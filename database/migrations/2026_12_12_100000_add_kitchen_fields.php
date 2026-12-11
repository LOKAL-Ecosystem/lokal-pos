<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('preparing_at')->nullable()->after('confirmed_at');
            $table->timestamp('ready_at')->nullable()->after('preparing_at');
            $table->boolean('priority')->default(false)->after('notes');
        });

        Schema::table('order_items', function (Blueprint $table) {
            // Copied from the product when sold: a drink is made, a bottle is handed over.
            $table->boolean('needs_preparation')->default(true)->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('needs_preparation'));
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['preparing_at', 'ready_at', 'priority']));
    }
};
