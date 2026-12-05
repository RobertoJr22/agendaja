<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Onde o serviço é feito: no estabelecimento, ao domicílio ou nos dois.
        Schema::table('services', function (Blueprint $table) {
            $table->string('location', 10)->default('on_site')->after('price');
        });

        // Regras do domicílio, decididas pelo dono.
        Schema::table('businesses', function (Blueprint $table) {
            $table->json('home_zones')->nullable()->after('longitude');                          // municípios atendidos; vazio = todos
            $table->decimal('home_fee', 12, 2)->nullable()->after('home_zones');                 // taxa de deslocação; vazio = sem taxa
            $table->unsignedSmallInteger('home_travel_minutes')->default(30)->after('home_fee'); // ida (e volta) antes e depois
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->string('location', 10)->default('on_site')->after('staff_requested');
            $table->unsignedSmallInteger('travel_minutes')->default(0)->after('location');
            $table->decimal('travel_fee', 12, 2)->default(0)->after('total_price'); // já incluída em total_price
            $table->string('home_municipality', 40)->nullable()->after('travel_minutes');
            $table->string('home_neighborhood', 60)->nullable()->after('home_municipality');
            $table->string('home_address')->nullable()->after('home_neighborhood');
            $table->string('home_landmark', 160)->nullable()->after('home_address');

            // Início da ocupação do profissional: início do atendimento menos a deslocação.
            $table->dateTime('occupied_from')->nullable()->after('ends_at');
        });

        DB::table('bookings')->update(['occupied_from' => DB::raw('starts_at')]);

        Schema::table('bookings', function (Blueprint $table) {
            $table->index(['business_id', 'occupied_from']);
        });

        // Moradas guardadas pela conta Cliente, para marcar ao domicílio mais depressa.
        Schema::create('client_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('municipality', 40);
            $table->string('neighborhood', 60);
            $table->string('address');
            $table->string('landmark', 160)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_addresses');

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['business_id', 'occupied_from']);
            $table->dropColumn(['location', 'travel_minutes', 'travel_fee', 'home_municipality', 'home_neighborhood', 'home_address', 'home_landmark', 'occupied_from']);
        });

        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn(['home_zones', 'home_fee', 'home_travel_minutes']);
        });

        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn('location');
        });
    }
};
