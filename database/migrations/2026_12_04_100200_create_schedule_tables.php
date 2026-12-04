<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Horário de funcionamento. Vários intervalos no mesmo dia representam pausas:
        // ex.: seg 08:00–12:00 e seg 13:00–17:00 = pausa de almoço das 12 às 13.
        Schema::create('working_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday'); // 0 = domingo … 6 = sábado
            $table->time('opens_at');
            $table->time('closes_at');
            $table->timestamps();

            $table->index(['business_id', 'weekday']);
        });

        // Folgas, feriados e outros períodos sem atendimento.
        Schema::create('blocked_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('reason')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blocked_periods');
        Schema::dropIfExists('working_hours');
    }
};
