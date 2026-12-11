<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Avisos da equipa do AgendaJá para um negócio (informação, advertência, último aviso).
 * Só num sentido: o dono lê e confirma («Li e compreendi»), não responde.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('problem_report_id')->nullable()->constrained()->nullOnDelete();
            $table->string('level', 10);          // info | warning | final
            $table->text('body');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_notices');
    }
};
