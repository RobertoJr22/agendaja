<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fila virtual ao vivo (negócios com serviços, ex.: barbearias sem marcação):
 * o cliente entra na fila pelo telemóvel, vê quantos estão à frente e o tempo de espera,
 * e recebe um aviso quando está quase e quando é a vez dele. O dono abre e fecha a fila e chama.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('queue_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 80);
            $table->string('token', 32)->unique();
            $table->unsignedSmallInteger('number');                 // senha do dia: 1, 2, 3…
            $table->string('status', 10)->default('waiting');       // waiting | called | served | left | no_show
            $table->timestamp('called_at')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->timestamp('soon_notified_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'status']);
        });

        Schema::table('businesses', function (Blueprint $table) {
            $table->boolean('queue_open')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('businesses', fn (Blueprint $table) => $table->dropColumn('queue_open'));
        Schema::dropIfExists('queue_entries');
    }
};
