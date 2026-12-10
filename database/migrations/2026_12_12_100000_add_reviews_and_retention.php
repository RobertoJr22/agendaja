<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Clientes que voltam:
 * - avaliações públicas (1 a 5 estrelas), só de quem foi atendido, uma por marcação;
 * - cartão de fidelidade opcional (a cada N visitas, um prémio);
 * - lembrete para voltar a marcar, X dias depois da última visita;
 * - resumo semanal para o dono.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->text('comment')->nullable();
            $table->text('reply')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'created_at']);
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->timestamp('review_requested_at')->nullable();
            $table->timestamp('rebook_nudged_at')->nullable();
        });

        Schema::table('businesses', function (Blueprint $table) {
            $table->unsignedSmallInteger('loyalty_visits')->nullable();   // null = sem cartão
            $table->string('loyalty_reward', 100)->nullable();            // "O 6.º corte é grátis"
            $table->unsignedSmallInteger('rebook_days')->nullable();      // null = sem lembrete para voltar
            $table->boolean('weekly_summary')->default(true);
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->unsignedInteger('loyalty_redeemed')->default(0);      // prémios já oferecidos
        });
    }

    public function down(): void
    {
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn('loyalty_redeemed'));
        Schema::table('businesses', fn (Blueprint $table) => $table->dropColumn(['loyalty_visits', 'loyalty_reward', 'rebook_days', 'weekly_summary']));
        Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn(['review_requested_at', 'rebook_nudged_at']));
        Schema::dropIfExists('reviews');
    }
};
