<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('avisos_viagem', function (Blueprint $table) {
            $table->jsonb('historico')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('avisos_viagem', function (Blueprint $table) {
            $table->dropColumn('historico');
        });
    }
};
