
<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Consentimiento;
use App\Models\Paciente;
use App\Models\Tratamiento;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Carbon\Carbon;

class ConsentimientosController extends Controller
{
    public function index($id)
    {
        try {
            $paciente = Paciente::find($id);

            if (!$paciente) {
                return response()->json([
                    'mensaje' => 'El paciente no existe.'
                ], 404);
            }

            $consentimientos = Consentimiento::with([
                'paciente',
                'tratamiento',
                'cita'
            ])
                ->where('id_paciente', $paciente->id_paciente)
                ->orderByDesc('fecha_consentimiento')
                ->orderByDesc('id_consentimiento')
                ->get();

            return response()->json([
                'mensaje' => 'Consentimientos obtenidos correctamente.',
                'consentimientos' => $consentimientos
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'mensaje' => 'Ocurrió un error al consultar los consentimientos.',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function tratamientosPaciente($id)
    {
        try {
            $paciente = Paciente::find($id);

            if (!$paciente) {
                return response()->json([
                    'mensaje' => 'El paciente no existe.'
                ], 404);
            }

            $tratamientos = Tratamiento::where(
                'id_paciente',
                $paciente->id_paciente
            )
                ->orderByDesc('id_tratamiento')
                ->get([
                    'id_tratamiento',
                    'id_paciente',
                    'nombre_tratamiento',
                    'diagnostico',
                    'fecha_inicio',
                    'fecha_fin'
                ]);

            return response()->json([
                'mensaje' => 'Tratamientos obtenidos correctamente.',
                'tratamientos' => $tratamientos
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'mensaje' => 'Ocurrió un error al consultar los tratamientos.',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function store(Request $request, $id)
    {
        try {
            $paciente = Paciente::find($id);

            if (!$paciente) {
                return response()->json([
                    'mensaje' => 'El paciente no existe.'
                ], 404);
            }

            $datos = $request->validate([
                'id_tratamiento' => [
                    'nullable',
                    'integer',
                    'exists:tratamientos,id_tratamiento'
                ],

                'id_cita' => [
                    'nullable',
                    'integer',
                    'exists:citas,id_cita'
                ],

                'tipo_consentimiento' => [
                    'required',
                    'in:interrogatorio,diagnostico'
                ],

                'contenido' => [
                    'required',
                    'array'
                ],

                'firma' => [
                    'required',
                    'string',
                    'max:2000000'
                ],

                'observaciones' => [
                    'nullable',
                    'string',
                    'max:5000'
                ],

                'fecha_consentimiento' => [
                    'nullable',
                    'date',
                    'before_or_equal:today'
                ]
            ]);

            $tratamiento = null;

            if (!empty($datos['id_tratamiento'])) {
                $tratamiento = Tratamiento::where(
                    'id_tratamiento',
                    $datos['id_tratamiento']
                )
                    ->where(
                        'id_paciente',
                        $paciente->id_paciente
                    )
                    ->first();

                if (!$tratamiento) {
                    return response()->json([
                        'mensaje' => 'El tratamiento seleccionado no pertenece al paciente.'
                    ], 422);
                }
            }

            $contenido = json_encode(
                $datos['contenido'],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );

            // Si se seleccionó una fecha, se utiliza esa fecha.
            // De lo contrario, se utiliza la fecha y hora actuales.
            $fechaConsentimiento = !empty($datos['fecha_consentimiento'])
                ? Carbon::parse($datos['fecha_consentimiento'])->startOfDay()
                : now();

            $consentimiento = Consentimiento::create([
                'id_paciente' => $paciente->id_paciente,
                'id_tratamiento' => $tratamiento?->id_tratamiento,
                'id_cita' => $datos['id_cita'] ?? null,
                'tipo_consentimiento' => $datos['tipo_consentimiento'],
                'contenido' => $contenido,
                'aceptado' => true,
                'fecha_consentimiento' => $fechaConsentimiento,
                'firma' => $datos['firma'],
                'observaciones' => $datos['observaciones'] ?? null
            ]);

            $consentimiento->load([
                'paciente',
                'tratamiento',
                'cita'
            ]);

            return response()->json([
                'mensaje' => 'El consentimiento se guardó correctamente.',
                'consentimiento' => $consentimiento
            ], 201);

        } catch (ValidationException $e) {
            throw $e;

        } catch (\Exception $e) {
            return response()->json([
                'mensaje' => 'Ocurrió un error al guardar el consentimiento.',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
