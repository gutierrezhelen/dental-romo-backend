<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contenido_web', function (Blueprint $table) {
            $table->id('id_contenido');

            // Identificador de la sección o contenido
            $table->string('clave')->unique();

            // Contenido editable
            $table->string('titulo')->nullable();
            $table->text('subtitulo')->nullable();
            $table->longText('contenido')->nullable();

            // Imagen asociada
            $table->string('imagen')->nullable();

            // Visibilidad de la sección
            $table->boolean('visible')->default(true);

            // Orden de aparición en HomePortal
            $table->integer('orden')->default(0);

            // Fechas de registro y actualización
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contenido_web');
    }
};