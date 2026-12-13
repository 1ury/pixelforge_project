<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Money is stored in nanodollars (1 USD = 1,000,000,000), Pixelforge's own precision.
            $table->bigInteger('balance_nano')->default(0);
            // Sum of the holds of this user's unfinished generations.
            $table->bigInteger('reserved_nano')->default(0);
            $table->boolean('is_admin')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['balance_nano', 'reserved_nano', 'is_admin']);
        });
    }
};
