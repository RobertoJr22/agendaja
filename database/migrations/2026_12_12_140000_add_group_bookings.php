<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marcar em grupo: uma pessoa marca para várias (até 4) à mesma hora, cada uma com um profissional.
 * Cada pessoa tem a sua marcação; todas partilham o group_code. A da pessoa que marcou não tem guest_name.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('group_code', 12)->nullable()->index();
            $table->string('guest_name', 80)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['group_code']);
            $table->dropColumn(['group_code', 'guest_name']);
        });
    }
};
