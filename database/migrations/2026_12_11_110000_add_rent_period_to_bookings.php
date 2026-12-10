<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase D, parte 2: a reserva guarda o período (hour, day, month; vazio = day).
 * A coluna nights passa a ser a quantidade nesse período (horas, noites/dias ou meses).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('rent_period', 5)->nullable()->after('nights');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('rent_period');
        });
    }
};
