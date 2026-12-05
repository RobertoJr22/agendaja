<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Dois tipos de conta: Empresa (dono do negócio) e Cliente. As contas que já existem são Empresa.
        Schema::table('users', function (Blueprint $table) {
            $table->string('account_type', 10)->default('business')->after('email'); // business | client
            $table->string('phone', 30)->nullable()->after('account_type');
        });

        // Conta Cliente que fez (ou recuperou) a marcação. As marcações ao balcão não têm conta.
        Schema::table('bookings', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('customer_id')->constrained()->nullOnDelete();
        });

        // Favoritos do cliente: um negócio (service_id vazio) ou um serviço desse negócio.
        Schema::create('favorites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'business_id', 'service_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('favorites');

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropColumn('user_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['account_type', 'phone']);
        });
    }
};
