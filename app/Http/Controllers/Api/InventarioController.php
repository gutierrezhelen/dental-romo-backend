<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Estatus;
use App\Models\Inventario;
use App\Models\MovimientoInventario;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventarioController extends Controller
{
    // ==========================================
    // CONSULTAR PRODUCTOS
    // ==========================================
    public function index()
    {
        $productos = Inventario::query()
            ->leftJoin(
                'estatus as e',
                'e.id_estatus',
                '=',
                'inventario.id_estatus'
            )
            ->select(
                'inventario.id_producto',
                'inventario.nombre',
                'inventario.descripcion',
                'inventario.cantidad',
                'inventario.stock_minimo',
                'inventario.unidad_medida',
                'inventario.id_estatus',
                'e.descripcion as estado'
            )
            ->orderBy('inventario.nombre')
            ->get();

        return response()->json($productos);
    }

    // ==========================================
    // OPCIONES PARA LOS FORMULARIOS
    // ==========================================
    public function opciones()
    {
        // Consultar estados.
        $estatus = Estatus::query()
            ->orderBy('id_estatus')
            ->get([
                'id_estatus',
                'clave_estatus',
                'descripcion'
            ])
            ->map(function ($e) {
                return [
                    'id' => $e->id_estatus,
                    'id_estatus' => $e->id_estatus,
                    'label' => $e->descripcion,
                    'descripcion' => $e->descripcion,
                    'clave_estatus' => $e->clave_estatus,
                ];
            });

        // Consultar productos activos.
        $productos = DB::table('inventario as i')
            ->leftJoin(
                'estatus as e',
                'e.id_estatus',
                '=',
                'i.id_estatus'
            )
            ->where(function ($query) {
                $query->whereRaw(
                    "LOWER(COALESCE(e.descripcion, '')) LIKE ?",
                    ['%activ%']
                )->orWhereRaw(
                    "LOWER(COALESCE(e.clave_estatus, '')) LIKE ?",
                    ['%activ%']
                );
            })
            ->orderBy('i.nombre')
            ->get([
                'i.id_producto',
                'i.nombre',
                'i.cantidad',
                'i.unidad_medida'
            ])
            ->map(function ($p) {
                return [
                    'id' => $p->id_producto,
                    'id_producto' => $p->id_producto,
                    'label' => $p->nombre . ' (' .
                        $p->cantidad . ' ' .
                        $p->unidad_medida . ')',
                    'nombre' => $p->nombre,
                    'cantidad' => $p->cantidad,
                    'unidad_medida' => $p->unidad_medida,
                ];
            });

        // Si no hay productos activos, consultar todos.
        if ($productos->isEmpty()) {
            $productos = DB::table('inventario')
                ->orderBy('nombre')
                ->get([
                    'id_producto',
                    'nombre',
                    'cantidad',
                    'unidad_medida'
                ])
                ->map(function ($p) {
                    return [
                        'id' => $p->id_producto,
                        'id_producto' => $p->id_producto,
                        'label' => $p->nombre . ' (' .
                            $p->cantidad . ' ' .
                            $p->unidad_medida . ')',
                        'nombre' => $p->nombre,
                        'cantidad' => $p->cantidad,
                        'unidad_medida' => $p->unidad_medida,
                    ];
                });
        }

        return response()->json([
            'estatus' => $estatus,
            'productos' => $productos,
            'tipos_movimiento' => [
                [
                    'id' => 'entrada',
                    'label' => 'Entrada'
                ],
                [
                    'id' => 'salida',
                    'label' => 'Salida'
                ],
            ],
        ]);
    }

    // ==========================================
    // REGISTRAR PRODUCTO
    // ==========================================
    public function storeProducto(Request $request)
    {
        $datos = $request->validate([
            'nombre' => [
                'required',
                'string',
                'max:150'
            ],

            'descripcion' => [
                'nullable',
                'string'
            ],

            'cantidad' => [
                'required',
                'integer',
                'min:0'
            ],

            'stock_minimo' => [
                'required',
                'integer',
                'min:0'
            ],

            'unidad_medida' => [
                'required',
                'string',
                'max:60'
            ],

            'id_estatus' => [
                'required',
                'integer',
                'exists:estatus,id_estatus'
            ],
        ]);

        $producto = Inventario::create($datos);

        return response()->json([
            'message' => 'Producto registrado correctamente.',
            'producto' => $producto,
        ], 201);
    }

    // ==========================================
    // ACTUALIZAR PRODUCTO
    // ==========================================
    public function updateProducto(Request $request, $id)
    {
        // Buscar el producto seleccionado.
        $producto = Inventario::findOrFail($id);

        // Validar los datos recibidos.
        $datos = $request->validate([
            'nombre' => [
                'required',
                'string',
                'max:150'
            ],

            'descripcion' => [
                'nullable',
                'string'
            ],

            'cantidad' => [
                'required',
                'integer',
                'min:0'
            ],

            'stock_minimo' => [
                'required',
                'integer',
                'min:0'
            ],

            'unidad_medida' => [
                'required',
                'string',
                'max:60'
            ],

            'id_estatus' => [
                'required',
                'integer',
                'exists:estatus,id_estatus'
            ],
        ]);

        // Actualizar el producto.
        $producto->update($datos);

        return response()->json([
            'message' => 'Producto actualizado correctamente.',
            'producto' => $producto->fresh()
        ], 200);
    }

    // ==========================================
    // CONSULTAR MOVIMIENTOS
    // ==========================================
    public function movimientos()
    {
        $movimientos = DB::table('movimientos_inventario as m')
            ->join(
                'inventario as i',
                'i.id_producto',
                '=',
                'm.id_producto'
            )
            ->leftJoin(
                'usuarios as u',
                'u.id_usuario',
                '=',
                'm.id_usuario'
            )
            ->select(
                'm.id_movimiento',
                'm.id_producto',
                'm.id_usuario',
                'm.tipo_movimiento',
                'm.cantidad',
                'm.fecha',
                'm.motivo',
                'm.observaciones',
                'i.nombre as producto',
                DB::raw(
                    "TRIM(
                        COALESCE(u.nombre, '') || ' ' ||
                        COALESCE(u.apellidos, '')
                    ) as responsable"
                )
            )
            ->orderByDesc('m.fecha')
            ->orderByDesc('m.id_movimiento')
            ->get();

        return response()->json($movimientos);
    }

    // ==========================================
    // REGISTRAR ENTRADA O SALIDA
    // ==========================================
    public function storeMovimiento(Request $request)
    {
        // Convertir entrada/salida a mayúsculas
        // para cumplir la restricción de PostgreSQL.
        $request->merge([
            'tipo_movimiento' => strtoupper(
                trim((string) $request->input('tipo_movimiento', ''))
            )
        ]);

        // Validar información recibida.
        $datos = $request->validate([
            'id_producto' => [
                'required',
                'integer',
                'exists:inventario,id_producto'
            ],

            'tipo_movimiento' => [
                'required',
                'in:ENTRADA,SALIDA'
            ],

            'cantidad' => [
                'required',
                'integer',
                'gt:0'
            ],

            'motivo' => [
                'required',
                'string',
                'max:255'
            ],

            'observaciones' => [
                'nullable',
                'string'
            ],
        ]);

        // ======================================
        // OBTENER USUARIO AUTENTICADO
        // ======================================
        $acceso = $request->user();

        if (!$acceso) {
            throw ValidationException::withMessages([
                'id_usuario' => [
                    'No hay una sesión autenticada.'
                ],
            ]);
        }

        // Buscar al usuario responsable.
        $usuario = Usuario::where(
            'id_acceso',
            $acceso->id_acceso
        )->first();

        if (!$usuario) {
            throw ValidationException::withMessages([
                'id_usuario' => [
                    'No se encontró el usuario responsable de esta sesión.'
                ],
            ]);
        }

        // ======================================
        // REGISTRAR MOVIMIENTO EN TRANSACCIÓN
        // ======================================
        $movimiento = DB::transaction(function () use (
            $datos,
            $usuario
        ) {

            // Bloquear el producto mientras se actualiza.
            $producto = Inventario::where(
                'id_producto',
                $datos['id_producto']
            )
                ->lockForUpdate()
                ->firstOrFail();

            $cantidadActual = (int) $producto->cantidad;

            $cantidadMovimiento = (int) $datos['cantidad'];

            // ==================================
            // VALIDAR EXISTENCIAS PARA SALIDAS
            // ==================================
            if (
                $datos['tipo_movimiento'] === 'SALIDA' &&
                $cantidadMovimiento > $cantidadActual
            ) {
                throw ValidationException::withMessages([
                    'cantidad' => [
                        'No hay existencias suficientes para registrar esta salida.'
                    ],
                ]);
            }

            // ==================================
            // ACTUALIZAR CANTIDAD DEL PRODUCTO
            // ==================================
            if ($datos['tipo_movimiento'] === 'ENTRADA') {

                $producto->cantidad =
                    $cantidadActual + $cantidadMovimiento;

            } else {

                $producto->cantidad =
                    $cantidadActual - $cantidadMovimiento;

            }

            $producto->save();

            // ==================================
            // GUARDAR MOVIMIENTO
            // ==================================
            return MovimientoInventario::create([
                'id_producto' => $producto->id_producto,
                'id_usuario' => $usuario->id_usuario,
                'tipo_movimiento' => $datos['tipo_movimiento'],
                'cantidad' => $cantidadMovimiento,
                'fecha' => now(),
                'motivo' => $datos['motivo'],
                'observaciones' =>
                    $datos['observaciones'] ?? null,
            ]);
        });

        return response()->json([
            'message' => 'Movimiento registrado correctamente.',
            'movimiento' => $movimiento,
        ], 201);
    }
}
