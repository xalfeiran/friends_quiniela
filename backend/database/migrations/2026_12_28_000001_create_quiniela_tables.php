<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_admin')->default(false);
        });

        // --- Calendario: compartido por todas las quinielas ---

        Schema::create('seasons', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year')->unique();
            $table->timestamps();
        });

        Schema::create('rounds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('season_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('name', 60);
            $table->unsignedTinyInteger('position');
            $table->timestamps();
            $table->unique(['season_id', 'position']);
        });

        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            $table->string('abbreviation', 3)->unique();
            $table->string('name', 60);
            $table->string('conference', 3);
        });

        Schema::create('games', function (Blueprint $table) {
            $table->id();
            $table->foreignId('round_id')->constrained()->cascadeOnDelete();
            $table->foreignId('away_team_id')->constrained('teams')->restrictOnDelete();
            $table->foreignId('home_team_id')->constrained('teams')->restrictOnDelete();
            $table->dateTime('starts_at'); // siempre UTC
            $table->string('status', 10)->default('scheduled');
            $table->unsignedTinyInteger('away_score')->nullable();
            $table->unsignedTinyInteger('home_score')->nullable();
            $table->string('external_id', 40)->nullable()->unique(); // para un proveedor de marcadores
            $table->timestamps();
            $table->index(['round_id', 'starts_at']);
        });

        // --- Quinielas ---

        Schema::create('pools', function (Blueprint $table) {
            $table->id();
            $table->foreignId('season_id')->constrained()->restrictOnDelete();
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete(); // null: aún no acepta
            $table->string('name', 60);
            $table->string('invite_token', 40)->unique(); // link de participantes, reutilizable
            $table->string('manager_token', 40)->nullable()->unique(); // link del responsable, un solo uso
            $table->json('round_points'); // {"wild_card": 1, ...}; no cambia una vez creada
            $table->string('fee_type', 10)->default('none');
            $table->unsignedInteger('fee_cents')->default(0);
            $table->timestamps();
        });

        Schema::create('pool_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pool_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('tiebreaker_total')->nullable();
            $table->timestamps();
            $table->unique(['pool_id', 'user_id']);
        });

        Schema::create('picks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pool_member_id')->constrained()->cascadeOnDelete();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->unique(['pool_member_id', 'game_id']);
        });

        // --- Cuentas: registro de pagos hechos fuera de la app ---

        Schema::create('deposits', function (Blueprint $table) {
            $table->id();
            // restrict: sacar a alguien nunca borra en silencio el dinero que entregó
            $table->foreignId('pool_member_id')->constrained()->restrictOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('amount_cents');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['deposits', 'picks', 'pool_members', 'pools', 'games', 'teams', 'rounds', 'seasons'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('is_admin'));
    }
};
