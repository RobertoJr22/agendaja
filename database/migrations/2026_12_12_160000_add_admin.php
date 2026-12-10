<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Painel de administração (dono da plataforma):
 * - users.is_admin: quem entra em /admin (dado pelo comando `php artisan app:admin email`);
 * - users.blocked_at: conta bloqueada, não consegue entrar;
 * - businesses.suspended_at: negócio fora do Explorar, do feed e sem página pública;
 * - admin_logs: o que cada administrador fez (para ficar registado).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_admin')->default(false);
            $table->timestamp('blocked_at')->nullable();
            $table->string('blocked_reason', 200)->nullable();
        });

        Schema::table('businesses', function (Blueprint $table) {
            $table->timestamp('suspended_at')->nullable();
            $table->string('suspended_reason', 200)->nullable();
        });

        // Publicação denunciada já vista pelo administrador (mantida ou apagada).
        Schema::table('posts', function (Blueprint $table) {
            $table->timestamp('moderated_at')->nullable();
        });

        Schema::create('admin_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 40);
            $table->string('subject', 200);
            $table->string('note', 200)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_logs');
        Schema::table('posts', fn (Blueprint $table) => $table->dropColumn('moderated_at'));
        Schema::table('businesses', fn (Blueprint $table) => $table->dropColumn(['suspended_at', 'suspended_reason']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['is_admin', 'blocked_at', 'blocked_reason']));
    }
};
