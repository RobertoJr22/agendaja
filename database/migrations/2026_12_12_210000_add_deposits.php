<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sinal para confirmar (App\Actions\HandleDeposit): o dono pede uma parte do valor
 * logo ao marcar. O cliente paga por transferência ou Multicaixa Express para a conta
 * do próprio negócio e envia o comprovativo; o dono confirma. O AgendaJá não toca no dinheiro.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->boolean('deposit_enabled')->default(false);
            $table->string('deposit_type', 10)->default('percent'); // percent, fixed
            $table->decimal('deposit_value', 12, 2)->nullable();
            $table->unsignedSmallInteger('deposit_hours')->default(2); // prazo para enviar o comprovativo
            $table->string('pay_iban', 40)->nullable();
            $table->string('pay_express', 20)->nullable();
            $table->string('pay_holder', 80)->nullable();
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->decimal('deposit_amount', 12, 2)->nullable();
            // awaiting, sent, received, to_refund, refunded, kept, expired, rejected, void
            $table->string('deposit_status', 12)->nullable()->index();
            $table->dateTime('deposit_due_at')->nullable();
            $table->string('deposit_proof_path')->nullable();
            $table->dateTime('deposit_sent_at')->nullable();
            $table->dateTime('deposit_received_at')->nullable();
            $table->string('deposit_refund_to', 60)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['deposit_status']);
            $table->dropColumn(['deposit_amount', 'deposit_status', 'deposit_due_at', 'deposit_proof_path', 'deposit_sent_at', 'deposit_received_at', 'deposit_refund_to']);
        });

        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn(['deposit_enabled', 'deposit_type', 'deposit_value', 'deposit_hours', 'pay_iban', 'pay_express', 'pay_holder']);
        });
    }
};
