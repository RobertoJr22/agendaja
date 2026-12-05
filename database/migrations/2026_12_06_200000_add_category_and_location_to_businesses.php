<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            // Categoria da lista do AgendaJá, ou "outro" com o texto do dono.
            $table->string('category', 20)->nullable()->after('description');
            $table->string('category_other', 40)->nullable()->after('category');

            // Localização (a morada continua na coluna address).
            $table->string('municipality', 40)->nullable()->after('address');
            $table->string('neighborhood', 60)->nullable()->after('municipality');
            $table->string('landmark', 160)->nullable()->after('neighborhood'); // ponto de referência
            $table->decimal('latitude', 10, 7)->nullable()->after('landmark');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');

            $table->index(['category', 'municipality']);
        });
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropIndex(['category', 'municipality']);
            $table->dropColumn(['category', 'category_other', 'municipality', 'neighborhood', 'landmark', 'latitude', 'longitude']);
        });
    }
};
