<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lembrete curto, por SMS/WhatsApp, umas horas antes.
        Schema::table('bookings', function (Blueprint $table) {
            $table->dateTime('reminder_soon_sent_at')->nullable()->after('reminder_sent_at');
        });

        // Contas Cliente só com telefone: sem email nem palavra-passe.
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->string('password')->nullable()->change();
            $table->timestamp('phone_verified_at')->nullable()->after('phone');
        });

        // Códigos de entrada enviados por SMS/WhatsApp.
        Schema::create('phone_codes', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 30)->index();
            $table->string('code_hash');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('phone_codes');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('phone_verified_at');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('reminder_soon_sent_at');
        });
    }
};
