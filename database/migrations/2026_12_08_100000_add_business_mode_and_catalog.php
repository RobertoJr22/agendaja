<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Modelo do negócio (docs/PLANO-NEGOCIOS.md) e número de WhatsApp.
        Schema::table('businesses', function (Blueprint $table) {
            $table->string('mode', 12)->default('servico')->after('category_other')->index();
            $table->string('whatsapp', 30)->nullable()->after('phone');
        });

        // Menu ou catálogo (modelo Contacto).
        Schema::create('catalog_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('description', 200)->nullable();
            $table->decimal('price', 12, 2)->nullable();
            $table->string('photo_path')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_items');

        Schema::table('businesses', function (Blueprint $table) {
            $table->dropIndex(['mode']);
            $table->dropColumn(['mode', 'whatsapp']);
        });
    }
};
