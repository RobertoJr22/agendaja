<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Feed de trabalhos: o negócio publica fotos do que faz (até 5 por publicação),
 * ligadas a um serviço, prato, tipo de quarto/viatura e ao profissional.
 * Os clientes guardam (post_saves), denunciam (post_reports) e seguem o negócio
 * (favorites sem serviço = seguir).
 *
 * No início, cada negócio com galeria recebe uma publicação com essas fotos (copiadas),
 * para o feed não começar vazio.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_member_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('catalog_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('unit_type_id')->nullable()->constrained()->nullOnDelete();
            $table->string('caption', 200)->nullable();
            $table->unsignedInteger('saves_count')->default(0);
            $table->unsignedInteger('reports_count')->default(0);
            $table->timestamp('hidden_at')->nullable();      // escondida depois de várias denúncias
            $table->timestamps();

            $table->index(['hidden_at', 'created_at']);
        });

        Schema::create('post_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->unsignedTinyInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('post_saves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'post_id']);
        });

        Schema::create('post_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->string('reason', 30);
            $table->timestamps();
            $table->unique(['user_id', 'post_id']);
        });

        // Primeiras publicações a partir das galerias que já existem.
        $disk = Storage::disk('public');
        DB::table('business_photos')->orderBy('business_id')->orderBy('position')->get()->groupBy('business_id')
            ->each(function ($photos, $businessId) use ($disk) {
                $postId = DB::table('posts')->insertGetId(['business_id' => $businessId, 'created_at' => now(), 'updated_at' => now()]);

                foreach ($photos->take(5)->values() as $i => $photo) {
                    $copy = 'posts/'.$businessId.'/'.Str::random(32).'.jpg';
                    if ($disk->exists($photo->path)) {
                        $disk->copy($photo->path, $copy);
                    }
                    DB::table('post_photos')->insert(['post_id' => $postId, 'path' => $copy, 'position' => $i, 'created_at' => now(), 'updated_at' => now()]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_reports');
        Schema::dropIfExists('post_saves');
        Schema::dropIfExists('post_photos');
        Schema::dropIfExists('posts');
    }
};
