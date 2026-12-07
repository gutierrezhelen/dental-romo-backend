<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('servicios_web', function (Blueprint $table) {
            $table->bigIncrements('id_servicio_web');
            $table->string('categoria', 120);
            $table->string('nombre', 180);
            $table->text('descripcion')->nullable();
            $table->unsignedInteger('orden')->default(0);
            $table->boolean('visible')->default(true);
            $table->timestamps();

            $table->index(['categoria', 'orden']);
            $table->index('visible');
        });

        // Carga inicial de los tratamientos que ya estaban publicados en LoginGeneral.jsx.
        $iniciales = [
            ['Prevención y diagnóstico', 'Limpieza ultrasónica'],
            ['Prevención y diagnóstico', 'Sellador de fosetas y fisuras'],
            ['Prevención y diagnóstico', 'Aplicación de flúor'],
            ['Prevención y diagnóstico', 'Radiografías digitales periapicales'],
            ['Estética dental', 'Resinas estéticas'],
            ['Estética dental', 'Aclaramiento dental'],
            ['Estética dental', 'Carillas de resina'],
            ['Estética dental', 'Carillas E-Max'],
            ['Endodoncia', 'Endodoncia'],
            ['Endodoncia', 'Retratamiento endodóntico'],
            ['Endodoncia', 'Endopostes'],
            ['Rehabilitación oral', 'Incrustaciones de resina y E-Max'],
            ['Rehabilitación oral', 'Prótesis fija: porcelana, E-Max y zirconia'],
            ['Rehabilitación oral', 'Prótesis removible: flexibles, metálicas e híbridas'],
            ['Rehabilitación oral', 'Prótesis total'],
            ['Cirugía dental', 'Extracciones dentales'],
            ['Cirugía dental', 'Cirugías de terceros molares'],
            ['Ortodoncia y protección', 'Ortodoncia'],
            ['Ortodoncia y protección', 'Guardas de acetato'],
            ['Ortodoncia y protección', 'Guardas acrílicas'],
        ];

        $ahora = now();
        foreach ($iniciales as $orden => $item) {
            DB::table('servicios_web')->insert([
                'categoria' => $item[0],
                'nombre' => $item[1],
                'descripcion' => null,
                'orden' => $orden,
                'visible' => true,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('servicios_web');
    }
};
