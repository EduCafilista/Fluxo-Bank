<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('codigos_verificacao', function (Blueprint $table) {
            // Preserva o vínculo histórico quando o token temporário é consumido.
            $table->unsignedBigInteger('token_login_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('codigos_verificacao', function (Blueprint $table) {
            $table->dropIndex(['token_login_id']);
            $table->dropColumn('token_login_id');
        });
    }
};
