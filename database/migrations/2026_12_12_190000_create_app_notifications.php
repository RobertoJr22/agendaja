<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notificações dentro do app (o sininho), para clientes e donos.
 * Cada uma pode também sair como notificação no telemóvel (push), conforme as preferências.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('category', 20);
            $table->string('icon', 40)->nullable();
            $table->string('title', 120);
            $table->string('body', 300);
            $table->string('url', 500)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'read_at']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            // Categorias que a pessoa desligou no telemóvel, ex.: ["promos","social"].
            $table->json('push_muted')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_notifications');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('push_muted'));
    }
};
