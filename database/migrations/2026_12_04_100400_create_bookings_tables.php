<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('code', 12)->unique();          // ex.: AJ-4821
            $table->string('manage_token', 64)->unique();   // link privado do cliente

            $table->dateTime('starts_at');
            $table->dateTime('ends_at');        // fim do atendimento
            $table->dateTime('occupied_until'); // fim + intervalo entre marcações

            $table->string('status', 20)->default('confirmed'); // confirmed | completed | cancelled | no_show
            $table->string('cancelled_by', 10)->nullable();     // customer | owner
            $table->dateTime('cancelled_at')->nullable();

            $table->string('notes', 500)->nullable(); // observações do cliente
            $table->boolean('is_walk_in')->default(false);
            $table->dateTime('rules_accepted_at')->nullable();

            $table->decimal('total_price', 12, 2); // preço dos serviços no momento da marcação

            // Chegada e atraso
            $table->dateTime('arrived_at')->nullable();
            $table->unsignedSmallInteger('late_minutes')->nullable();
            $table->decimal('late_fee', 12, 2)->default(0);
            $table->boolean('late_fee_waived')->default(false);

            // Pagamento (registado pelo dono; a app não recebe dinheiro)
            $table->dateTime('paid_at')->nullable();
            $table->string('payment_method', 20)->nullable(); // cash | tpa | transfer
            $table->decimal('amount_paid', 12, 2)->nullable();

            $table->dateTime('reminder_sent_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'starts_at']);
            $table->index(['business_id', 'status']);
        });

        // Serviços incluídos em cada marcação, com nome/duração/preço "congelados".
        Schema::create('booking_service', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->unsignedSmallInteger('duration_minutes');
            $table->decimal('price', 12, 2);
        });

        Schema::create('booking_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->string('sender', 10); // owner | customer
            $table->string('body', 500);
            $table->unsignedSmallInteger('late_minutes')->nullable(); // preenchido no "Vou atrasar"
            $table->dateTime('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_messages');
        Schema::dropIfExists('booking_service');
        Schema::dropIfExists('bookings');
    }
};
