<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «Reportar um problema» (como no Facebook): qualquer pessoa conta à equipa do AgendaJá o que se passou.
 * Não é uma conversa: a equipa vê no painel /admin e muda o estado; quem reportou vê só o estado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('problem_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('role', 10);                          // client | business | guest
            $table->string('category', 30);
            $table->text('body');
            $table->foreignId('business_id')->nullable()->constrained()->nullOnDelete();
            $table->string('booking_code', 20)->nullable();
            $table->string('screenshot_path')->nullable();       // privada (disco local)
            $table->string('page_url', 300)->nullable();
            $table->string('status', 10)->default('new');        // new | reviewing | resolved | dismissed
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('problem_reports');
    }
};
