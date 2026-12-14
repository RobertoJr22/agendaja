<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Promoções: a equipa do AgendaJá prepara os modelos (promo_types); o dono escolhe um, ou cria a sua,
 * preenche e publica logo. O sistema escreve o texto e calcula o desconto em cada marcação.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promo_types', function (Blueprint $table) {
            $table->id();
            $table->string('mechanic', 20); // birthday | first_visit | limited | weekdays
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
            $table->foreignId('promo_type_id')->nullable()->constrained()->nullOnDelete(); // vazio: criada fora dos modelos
            $table->string('mechanic', 20); // birthday | first_visit | limited | weekdays | custom
            // O que o cliente ganha
            $table->string('benefit', 10); // percent | amount | gift
            $table->decimal('value', 10, 2)->nullable(); // % ou Kz
            $table->string('gift', 120)->nullable(); // "Lavagem grátis"
            $table->json('service_ids')->nullable(); // vazio: todos os serviços
            // Quando vale
            $table->unsignedTinyInteger('valid_days')->nullable(); // aniversário
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->json('weekdays')->nullable(); // 0 = domingo … 6 = sábado
            $table->time('time_from')->nullable();
            $table->time('time_to')->nullable();
            // Texto (o sistema escreve um, o dono pode dar o seu título)
            $table->string('title', 80)->nullable();
            $table->string('description', 300)->nullable();
            $table->string('conditions', 255)->nullable();
            $table->string('image_path')->nullable();
            // Estado
            $table->string('status', 12)->default('active')->index(); // active | paused | ended
            $table->timestamp('published_at')->nullable(); // quando se avisaram os clientes
            $table->string('removed_reason', 300)->nullable(); // a equipa tirou do ar
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->date('birthday')->nullable(); // dia e mês (o ano é sempre 2000)
            $table->date('birthday_greeted_on')->nullable();
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->foreignId('promotion_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('promo_discount', 10, 2)->default(0);
        });

        $now = now();
        $types = [
            ['birthday', 'Oferta de aniversário', 'Na semana dos anos, os seus clientes recebem os parabéns do AgendaJá com a sua oferta.', '10% em qualquer serviço'],
            ['first_visit', 'Oferta na primeira visita', 'Para atrair clientes novos: vale na primeira marcação de cada cliente.', 'Lavagem grátis no primeiro corte'],
            ['limited', 'Promoção por tempo limitado', 'Com data de início e fim. Avisamos quem o segue e quem já lá foi.', '15% de 20 a 31 de dezembro'],
            ['weekdays', 'Dias mais calmos', 'Desconto em certos dias da semana (e horas), para encher a agenda quando há menos movimento.', '20% às terças e quartas de manhã'],
        ];
        foreach ($types as $i => [$mechanic, $name, $description, $example]) {
            DB::table('promo_types')->insert(['mechanic' => $mechanic, 'name' => $name, 'description' => $description, 'example' => $example, 'is_active' => true, 'sort' => $i + 1, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('promotion_id');
            $table->dropColumn('promo_discount');
        });
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['birthday', 'birthday_greeted_on']));
        Schema::dropIfExists('promotions');
        Schema::dropIfExists('promo_types');
    }
};
