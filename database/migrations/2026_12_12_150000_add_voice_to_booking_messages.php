<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Notas de voz nas mensagens da marcação (até 60 s). O ficheiro fica privado e é servido por um link assinado. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_messages', function (Blueprint $table) {
            $table->string('audio_path')->nullable();
            $table->unsignedSmallInteger('audio_seconds')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('booking_messages', fn (Blueprint $table) => $table->dropColumn(['audio_path', 'audio_seconds']));
    }
};
