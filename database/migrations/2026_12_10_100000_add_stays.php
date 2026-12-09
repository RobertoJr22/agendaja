<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase C (docs/PLANO-NEGOCIOS.md): modelo Quarto.
 * Tipos (Quarto duplo, Suite, Toyota Hilux…) com unidades (Quarto 101, uma viatura);
 * as estadias são marcações (tabela bookings) com datas, hóspedes e unidade.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->time('checkin_time')->default('14:00')->after('max_party_online');
            $table->time('checkout_time')->default('12:00')->after('checkin_time');
            $table->unsignedSmallInteger('min_nights')->default(1)->after('checkout_time');
            $table->unsignedSmallInteger('stay_cancel_days')->default(1)->after('min_nights'); // cancelar online até N dias antes
        });

        Schema::create('unit_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('description', 500)->nullable();
            $table->json('amenities')->nullable();
            $table->json('photos')->nullable();
            $table->unsignedSmallInteger('max_guests');
            $table->decimal('price', 12, 2);                          // por noite (ou por dia)
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('unit_type_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        // Datas em que uma unidade não está disponível (obras, manutenção). Dias inclusivos.
        Schema::create('unit_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('reason', 100)->nullable();
            $table->timestamps();
            $table->index(['unit_id', 'starts_on']);
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->foreignId('unit_type_id')->nullable()->after('zone_requested')->constrained()->nullOnDelete();
            $table->foreignId('unit_id')->nullable()->after('unit_type_id')->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('guests')->nullable()->after('unit_id');
            $table->date('stay_from')->nullable()->after('guests');   // primeira noite (ou dia)
            $table->date('stay_to')->nullable()->after('stay_from');  // dia a seguir à última noite (ou dia)
            $table->unsignedSmallInteger('nights')->nullable()->after('stay_to'); // noites (ou dias) cobrados
            $table->index(['unit_id', 'stay_from']);
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['unit_id', 'stay_from']);
            $table->dropConstrainedForeignId('unit_id');
            $table->dropConstrainedForeignId('unit_type_id');
            $table->dropColumn(['guests', 'stay_from', 'stay_to', 'nights']);
        });

        Schema::dropIfExists('unit_blocks');
        Schema::dropIfExists('units');
        Schema::dropIfExists('unit_types');

        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn(['checkin_time', 'checkout_time', 'min_nights', 'stay_cancel_days']);
        });
    }
};
