<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Detecta el tipo real de la PK existente para que la FK coincida
        // tanto si contenido_web.id_contenido es INTEGER como BIGINT.
        $tipoIdContenido = strtolower(Schema::getColumnType('contenido_web', 'id_contenido'));
        $esBigInteger = str_contains($tipoIdContenido, 'bigint');

        Schema::create('contenido_web_imagenes', function (Blueprint $table) use ($esBigInteger) {
            $table->bigIncrements('id_imagen');
            if ($esBigInteger) {
                $table->unsignedBigInteger('id_contenido');
            } else {
                $table->unsignedInteger('id_contenido');
            }
            $table->string('ruta', 255);
            $table->unsignedTinyInteger('orden')->default(0);
            $table->timestamps();

            $table->foreign('id_contenido')
                ->references('id_contenido')
                ->on('contenido_web')
                ->onDelete('cascade');

            $table->index(['id_contenido', 'orden']);
        });

        // Conserva la imagen Hero que ya está registrada como primera imagen del carrusel.
        $hero = DB::table('contenido_web')->where('clave', 'hero')->first();
        if ($hero && !empty($hero->imagen)) {
            DB::table('contenido_web_imagenes')->insert([
                'id_contenido' => $hero->id_contenido,
                'ruta' => $hero->imagen,
                'orden' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('contenido_web_imagenes');
    }
};
