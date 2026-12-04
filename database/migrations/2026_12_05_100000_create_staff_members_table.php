<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 1 da equipa (docs/PLANO-EQUIPA.md): cada negócio passa a ter funcionários,
 * cada um com a sua agenda. Os negócios que já existem ficam com um primeiro
 * funcionário (com o nome do dono) e as marcações antigas passam para ele.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('color', 20)->default('teal');
            $table->boolean('is_active')->default(true);
            $table->boolean('uses_business_hours')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['business_id', 'is_active']);
        });

        // Que serviços cada funcionário faz.
        Schema::create('service_staff_member', function (Blueprint $table) {
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_member_id')->constrained()->cascadeOnDelete();
            $table->primary(['service_id', 'staff_member_id']);
        });

        // Horário próprio (opcional). Fica sempre dentro do horário do negócio:
        // a disponibilidade usa a interseção dos dois.
        Schema::create('staff_working_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_member_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday');
            $table->time('starts_at');
            $table->time('ends_at');

            $table->index(['staff_member_id', 'weekday']);
        });

        // Folga de um funcionário (staff_member_id preenchido) ou do negócio todo (null).
        Schema::table('blocked_periods', function (Blueprint $table) {
            $table->foreignId('staff_member_id')->nullable()->after('business_id')->constrained()->cascadeOnDelete();
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->foreignId('staff_member_id')->nullable()->after('customer_id')->constrained()->nullOnDelete();
            $table->boolean('staff_requested')->default(false)->after('staff_member_id'); // o cliente escolheu este funcionário
            $table->index(['staff_member_id', 'starts_at']);
        });

        $this->createFirstStaffForExistingBusinesses();
    }

    private function createFirstStaffForExistingBusinesses(): void
    {
        $businesses = DB::table('businesses')
            ->join('users', 'users.id', '=', 'businesses.user_id')
            ->get(['businesses.id', 'users.name as owner_name']);

        foreach ($businesses as $business) {
            $staffId = DB::table('staff_members')->insertGetId([
                'business_id' => $business->id,
                'name' => mb_substr($business->owner_name, 0, 80),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $serviceIds = DB::table('services')->where('business_id', $business->id)->pluck('id');

            DB::table('service_staff_member')->insert(
                $serviceIds->map(fn ($id) => ['service_id' => $id, 'staff_member_id' => $staffId])->all()
            );

            DB::table('bookings')->where('business_id', $business->id)->update(['staff_member_id' => $staffId]);
        }
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropForeign(['staff_member_id']);
            $table->dropIndex(['staff_member_id', 'starts_at']);
            $table->dropColumn(['staff_member_id', 'staff_requested']);
        });

        Schema::table('blocked_periods', function (Blueprint $table) {
            $table->dropConstrainedForeignId('staff_member_id');
        });

        Schema::dropIfExists('staff_working_hours');
        Schema::dropIfExists('service_staff_member');
        Schema::dropIfExists('staff_members');
    }
};
