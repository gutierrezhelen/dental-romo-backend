<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('contenido_web', 'titulo_secundario')) {
            Schema::table('contenido_web', function (Blueprint $table) {
                $table->string('titulo_secundario', 255)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('contenido_web', 'titulo_secundario')) {
            Schema::table('contenido_web', function (Blueprint $table) {
                $table->dropColumn('titulo_secundario');
            });
        }
    }
};
