<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase D, parte 3: no modelo Quarto, uma reserva pode ter vários pagamentos
 * (o aluguer à chegada, cada prolongamento e um extra na devolução).
 * O dinheiro é sempre recebido no local; aqui só se aponta.
 * bookings.amount_paid continua a ser a soma de tudo o que foi recebido.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);                    // rent, extension, extra
            $table->decimal('amount', 12, 2);
            $table->string('method', 10);                  // PaymentMethod
            $table->string('note', 100)->nullable();       // ex.: "Combustível"
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_payments');
    }
};
