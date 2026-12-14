<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Denúncias com o motivo «Outro»: o que a pessoa escreveu. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['post_reports', 'comment_reports'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->string('note', 300)->nullable()->after('reason'));
        }
    }

    public function down(): void
    {
        foreach (['post_reports', 'comment_reports'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('note'));
        }
    }
};
