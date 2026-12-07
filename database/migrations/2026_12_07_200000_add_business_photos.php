<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->string('logo_path')->nullable()->after('description');
            $table->string('cover_path')->nullable()->after('logo_path');
        });

        Schema::create('business_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->index(['business_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_photos');

        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn(['logo_path', 'cover_path']);
        });
    }
};
