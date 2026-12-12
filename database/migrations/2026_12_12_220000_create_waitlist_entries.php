<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «Avisa-me se abrir vaga» (App\Models\WaitlistEntry): o cliente pede para ser avisado
 * se ficar livre uma hora num dia cheio. Um aviso por cliente, negócio e dia.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('waitlist_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('period', 10)->default('any');      // any, morning, afternoon, evening
            $table->json('service_ids')->nullable();             // modelo Serviço
            $table->foreignId('staff_member_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('party_size')->nullable(); // modelo Mesa
            $table->foreignId('zone_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('notified_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'business_id', 'date']);
            $table->index(['business_id', 'date', 'notified_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('waitlist_entries');
    }
};
