<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase D (docs/PLANO-NEGOCIOS.md): no modelo Quarto, alugar por horas, dias (ou noites) e meses.
 * O dono liga os períodos que quer; cada tipo tem um preço por período.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->boolean('rent_hours')->default(false)->after('stay_cancel_days');
            $table->boolean('rent_days')->default(true)->after('rent_hours');
            $table->boolean('rent_months')->default(false)->after('rent_days');
            $table->unsignedSmallInteger('min_hours')->default(1)->after('rent_months');
            $table->unsignedSmallInteger('prep_minutes')->default(0)->after('min_hours'); // entre dois alugueres à hora
        });

        Schema::table('unit_types', function (Blueprint $table) {
            $table->decimal('price', 12, 2)->nullable()->change();         // por noite (ou por dia)
            $table->decimal('price_hour', 12, 2)->nullable()->after('price');
            $table->decimal('price_month', 12, 2)->nullable()->after('price_hour');
        });

        // Os negócios que já existem ficam com os períodos sugeridos para a sua categoria.
        DB::table('businesses')->where('category', 'apartamento')->update(['rent_months' => true]);
        DB::table('businesses')->where('category', 'salao-festas')->update(['rent_hours' => true]);
    }

    public function down(): void
    {
        Schema::table('unit_types', function (Blueprint $table) {
            $table->dropColumn(['price_hour', 'price_month']);
        });

        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn(['rent_hours', 'rent_days', 'rent_months', 'min_hours', 'prep_minutes']);
        });
    }
};
