<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('businesses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('phone', 30)->nullable();
            $table->string('address')->nullable();
            $table->text('description')->nullable();
            $table->string('notice', 280)->nullable(); // aviso geral na página pública

            // Agenda
            $table->unsignedSmallInteger('buffer_minutes')->default(0);        // intervalo entre marcações
            $table->unsignedSmallInteger('min_notice_minutes')->default(60);   // antecedência mínima
            $table->unsignedSmallInteger('max_days_ahead')->default(30);       // antecedência máxima

            // Regras para o cliente
            $table->unsignedSmallInteger('cancel_deadline_minutes')->default(120);
            $table->unsignedSmallInteger('tolerance_minutes')->default(15);
            $table->unsignedTinyInteger('max_active_bookings_per_phone')->default(2);
            $table->unsignedTinyInteger('no_show_block_threshold')->default(3);

            // Multa por atraso (opcional)
            $table->boolean('late_fee_enabled')->default(false);
            $table->string('late_fee_type', 10)->nullable(); // fixed | percent
            $table->decimal('late_fee_value', 12, 2)->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('businesses');
    }
};
