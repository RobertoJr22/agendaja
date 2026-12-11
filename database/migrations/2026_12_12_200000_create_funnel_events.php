<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Funil da marcação: até onde cada visita chegou (abriu, escolheu, dados, confirmou, feita).
 * Sem dados pessoais: a visita é um código ao acaso, sem utilizador, telefone nem IP.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('funnel_events', function (Blueprint $table) {
            $table->id();
            $table->string('visit', 40);
            $table->string('step', 20);
            $table->foreignId('business_id')->nullable()->constrained()->nullOnDelete();
            $table->string('model', 10)->nullable();   // service | table | stay
            $table->date('day');
            $table->timestamp('created_at')->nullable();

            $table->unique(['visit', 'step']);
            $table->index(['day', 'step']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('funnel_events');
    }
};
