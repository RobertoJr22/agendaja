<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vitrine: publicações de trabalho (com botão para marcar) ou anúncio (só informa),
 * reações, comentários (ligados ou não ao publicar) e denúncias de comentários.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->string('kind', 10)->default('work'); // work | notice
            $table->boolean('comments_enabled')->default(true); // escolhido ao publicar; não muda depois
            $table->unsignedInteger('reactions_count')->default(0);
            $table->unsignedInteger('comments_count')->default(0);
        });

        Schema::create('post_reactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('emoji', 12);
            $table->timestamps();
            $table->unique(['post_id', 'user_id']);
        });

        Schema::create('post_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('body', 300);
            $table->timestamp('edited_at')->nullable();
            $table->unsignedInteger('reports_count')->default(0);
            $table->timestamp('hidden_at')->nullable();
            $table->timestamp('moderated_at')->nullable();
            $table->timestamps();
            $table->index(['post_id', 'created_at']);
        });

        Schema::create('comment_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_comment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('reason', 20);
            $table->timestamps();
            $table->unique(['post_comment_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comment_reports');
        Schema::dropIfExists('post_comments');
        Schema::dropIfExists('post_reactions');
        Schema::table('posts', fn (Blueprint $table) => $table->dropColumn(['kind', 'comments_enabled', 'reactions_count', 'comments_count']));
    }
};
