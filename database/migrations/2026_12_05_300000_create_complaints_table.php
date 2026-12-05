<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Reclamações privadas: só o dono do negócio as vê (REGRAS.md §12).
        Schema::create('complaints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_id')->unique()->constrained()->cascadeOnDelete(); // uma por marcação
            $table->foreignId('staff_member_id')->nullable()->constrained()->nullOnDelete(); // quem atendeu
            $table->string('about', 10);                   // service | staff | both
            $table->text('body');
            $table->string('status', 10)->default('open'); // open | resolved
            $table->text('reply')->nullable();
            $table->dateTime('replied_at')->nullable();
            $table->dateTime('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('complaints');
    }
};
