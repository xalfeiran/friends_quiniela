<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->unsignedBigInteger('away_team_id')->nullable()->change(); // null: por definir
            $table->unsignedBigInteger('home_team_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('games')->whereNull('away_team_id')->orWhereNull('home_team_id')->delete();
        Schema::table('games', function (Blueprint $table) {
            $table->unsignedBigInteger('away_team_id')->nullable(false)->change();
            $table->unsignedBigInteger('home_team_id')->nullable(false)->change();
        });
    }
};
