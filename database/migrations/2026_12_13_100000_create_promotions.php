<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Promoções: a equipa do AgendaJá define os tipos (promo_types), o dono escolhe um e preenche
 * a oferta, a equipa revê, prepara a publicidade e publica (promotions).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promo_types', function (Blueprint $table) {
            $table->id();
            $table->string('mechanic', 20); // birthday | first_visit | limited
            $table->string('name', 80);
            $table->string('description', 300);
            $table->string('example', 120)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('promotions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('promo_type_id')->constrained()->cascadeOnDelete();
            // O que o dono preenche
            $table->string('offer', 120);
            $table->string('conditions', 255)->nullable();
            $table->unsignedTinyInteger('valid_days')->nullable(); // aniversário: quantos dias vale
            $table->date('starts_on')->nullable(); // tempo limitado
            $table->date('ends_on')->nullable();
            $table->string('owner_note', 500)->nullable();
            // O estado e o que a equipa prepara
            $table->string('status', 12)->default('pending')->index(); // pending | active | rejected | paused | ended
            $table->string('headline', 80)->nullable();
            $table->string('text', 300)->nullable();
            $table->string('image_path')->nullable();
            $table->string('reject_reason', 300)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('published_at')->nullable(); // quando se avisaram os clientes
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->date('birthday')->nullable(); // dia e mês (o ano é sempre 2000)
            $table->date('birthday_greeted_on')->nullable();
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->foreignId('promotion_id')->nullable()->constrained()->nullOnDelete();
        });

        $now = now();
        DB::table('promo_types')->insert([
            ['mechanic' => 'birthday', 'name' => 'Oferta de aniversário', 'description' => 'Os seus clientes recebem os parabéns do AgendaJá com a sua oferta, na semana dos anos. Só para quem já foi ao seu negócio ou o segue.', 'example' => '10% em qualquer serviço', 'is_active' => true, 'sort' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['mechanic' => 'first_visit', 'name' => 'Oferta na primeira visita', 'description' => 'Para atrair clientes novos: aparece na sua página e no Explorar, e vale na primeira marcação de cada cliente.', 'example' => 'Lavagem grátis no primeiro corte', 'is_active' => true, 'sort' => 2, 'created_at' => $now, 'updated_at' => $now],
            ['mechanic' => 'limited', 'name' => 'Promoção por tempo limitado', 'description' => 'Uma promoção com data de início e fim. A equipa do AgendaJá prepara a publicidade e avisa os seus clientes e seguidores.', 'example' => 'Corte + barba por 4.000 Kz', 'is_active' => true, 'sort' => 3, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::table('bookings', fn (Blueprint $table) => $table->dropConstrainedForeignId('promotion_id'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['birthday', 'birthday_greeted_on']));
        Schema::dropIfExists('promotions');
        Schema::dropIfExists('promo_types');
    }
};
