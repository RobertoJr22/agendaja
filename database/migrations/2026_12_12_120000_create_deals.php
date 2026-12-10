<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Novidades de 24 h («stories»):
 * - vaga (slot): uma hora livre de um serviço, hoje ou amanhã, com desconto opcional; uma só marcação;
 * - novidade (news): um texto e uma foto opcional (prato do dia, quarto livre esta noite…).
 * Quando alguém cancela uma marcação para as próximas horas, a vaga pode ser publicada sozinha (auto_deals).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 5);                          // slot | news
            $table->string('text', 140)->nullable();
            $table->string('photo_path')->nullable();
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('staff_member_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('starts_at')->nullable();         // a hora da vaga
            $table->unsignedTinyInteger('discount_percent')->nullable();
            $table->boolean('is_auto')->default(false);         // publicada ao cancelar uma marcação
            $table->dateTime('expires_at');
            $table->timestamp('taken_at')->nullable();          // a vaga já foi marcada
            $table->unsignedInteger('views_count')->default(0);
            $table->timestamps();

            $table->index(['business_id', 'expires_at']);
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->foreignId('deal_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('discount', 12, 2)->default(0);
        });

        Schema::table('businesses', function (Blueprint $table) {
            $table->boolean('auto_deals')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('businesses', fn (Blueprint $table) => $table->dropColumn('auto_deals'));
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('deal_id');
            $table->dropColumn('discount');
        });
        Schema::dropIfExists('deals');
    }
};
