<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase B (docs/PLANO-NEGOCIOS.md): modelo Mesa/lugar.
 * Zonas (Sala, Esplanada, Sala VIP…) com lugares (mesas, campos); as reservas
 * são marcações (tabela bookings) com nº de pessoas e lugar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->boolean('accepts_reservations')->default(true)->after('mode');   // "Aceitar reservas online"
            $table->unsignedSmallInteger('reservation_minutes')->default(120)->after('accepts_reservations');
            $table->unsignedSmallInteger('reservation_step_minutes')->default(30)->after('reservation_minutes');
            $table->unsignedSmallInteger('max_party_online')->default(10)->after('reservation_step_minutes');
        });

        Schema::create('zones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('description', 200)->nullable();
            $table->decimal('min_spend', 12, 2)->nullable();          // consumo mínimo por mesa
            $table->unsignedSmallInteger('min_party')->nullable();    // ex.: só grupos de 6+
            $table->boolean('accepts_online')->default(true);         // desligar só esta zona
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        // "spots" e não "tables" (palavra reservada em SQL): mesas, campos, salas.
        Schema::create('spots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('zone_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->unsignedSmallInteger('min_seats')->default(1);
            $table->unsignedSmallInteger('max_seats');
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->unsignedSmallInteger('party_size')->nullable()->after('staff_requested');
            $table->foreignId('spot_id')->nullable()->after('party_size')->constrained()->nullOnDelete();
            $table->foreignId('zone_id')->nullable()->after('spot_id')->constrained()->nullOnDelete();
            $table->boolean('zone_requested')->default(false)->after('zone_id'); // o cliente escolheu a zona
            $table->index(['spot_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['spot_id', 'starts_at']);
            $table->dropConstrainedForeignId('spot_id');
            $table->dropConstrainedForeignId('zone_id');
            $table->dropColumn(['party_size', 'zone_requested']);
        });

        Schema::dropIfExists('spots');
        Schema::dropIfExists('zones');

        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn(['accepts_reservations', 'reservation_minutes', 'reservation_step_minutes', 'max_party_online']);
        });
    }
};
