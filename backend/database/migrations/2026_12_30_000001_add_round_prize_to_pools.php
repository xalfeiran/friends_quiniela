<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pools', function (Blueprint $table) {
            $table->unsignedInteger('round_prize_cents')->default(0); // premio de cada ronda antes del Super Bowl
        });
    }

    public function down(): void
    {
        Schema::table('pools', fn (Blueprint $table) => $table->dropColumn('round_prize_cents'));
    }
};
