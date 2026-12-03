<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chamados_suporte', function (Blueprint $table) {
            $table->foreignId('compra_debito_id')->nullable()->unique()
                ->constrained('compras_debito_simuladas')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('chamados_suporte', function (Blueprint $table) {
            $table->dropConstrainedForeignId('compra_debito_id');
        });
    }
};
