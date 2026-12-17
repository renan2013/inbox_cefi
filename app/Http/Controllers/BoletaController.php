<?php

namespace App\Http\Controllers;

use App\Models\Boleta;
use App\Models\Usuario;
use App\Models\SeguimientoPago;
use App\Models\Pago;
use App\Models\ArregloPago;
use App\Models\Programa;
use App\Models\PlanEstudio;
use App\Services\InteresesService;
use App\Services\BoletaPdfService;
use App\Services\ExpedienteStorageService;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class BoletaController extends Controller
{
    /**
     * Asegura la existencia de las columnas contables y de firma en la tabla boletas
     */
    protected static function ensureBoletasColumns()
    {
        static $checked = false;
        if ($checked || \Illuminate\Support\Facades\Cache::has('schema_boletas_ok_v6')) {
            $checked = true;
            return;
        }
        $checked = true;

        try {
            if (!Schema::hasTable('boletas')) {
                return;
            }
            $existing = array_map('strtolower', Schema::getColumnListing('boletas'));
            $columns = [
                'numero_boleta' => "ALTER TABLE `boletas` ADD COLUMN `numero_boleta` VARCHAR(50) NULL AFTER `id`",
                'periodo' => "ALTER TABLE `boletas` ADD COLUMN `periodo` VARCHAR(100) NULL AFTER `numero_boleta`",
                'rubro_ingreso' => "ALTER TABLE `boletas` ADD COLUMN `rubro_ingreso` VARCHAR(60) NULL AFTER `periodo`",
                'id_creador' => "ALTER TABLE `boletas` ADD COLUMN `id_creador` INT(11) NULL DEFAULT 1 AFTER `id_estudiante`",
                'total' => "ALTER TABLE `boletas` ADD COLUMN `total` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `id_creador`",
                'descuento' => "ALTER TABLE `boletas` ADD COLUMN `descuento` DECIMAL(10,2) NOT NULL DEFAULT 0.00",
                'interes_acumulado' => "ALTER TABLE `boletas` ADD COLUMN `interes_acumulado` DECIMAL(10,2) NOT NULL DEFAULT 0.00",
                'saldo_pendiente' => "ALTER TABLE `boletas` ADD COLUMN `saldo_pendiente` DECIMAL(10,2) NOT NULL DEFAULT 0.00",
                'monto_pagado' => "ALTER TABLE `boletas` ADD COLUMN `monto_pagado` DECIMAL(10,2) NOT NULL DEFAULT 0.00",
                'cuotas' => "ALTER TABLE `boletas` ADD COLUMN `cuotas` INT(11) NOT NULL DEFAULT 1",
                'aplicar_cargos_fijos' => "ALTER TABLE `boletas` ADD COLUMN `aplicar_cargos_fijos` TINYINT(1) NOT NULL DEFAULT 0",
                'cobrar_inscripcion' => "ALTER TABLE `boletas` ADD COLUMN `cobrar_inscripcion` TINYINT(1) NOT NULL DEFAULT 0",
                'cobrar_biblioteca' => "ALTER TABLE `boletas` ADD COLUMN `cobrar_biblioteca` TINYINT(1) NOT NULL DEFAULT 0",
                'cobrar_matricula' => "ALTER TABLE `boletas` ADD COLUMN `cobrar_matricula` TINYINT(1) NOT NULL DEFAULT 1",
                'monto_matricula' => "ALTER TABLE `boletas` ADD COLUMN `monto_matricula` DECIMAL(10,2) NULL AFTER `cobrar_matricula`",
                'pago_inicial' => "ALTER TABLE `boletas` ADD COLUMN `pago_inicial` DECIMAL(10,2) NOT NULL DEFAULT 0.00",
                'pago_inicial_metodo' => "ALTER TABLE `boletas` ADD COLUMN `pago_inicial_metodo` VARCHAR(50) NULL",
                'pago_inicial_referencia' => "ALTER TABLE `boletas` ADD COLUMN `pago_inicial_referencia` VARCHAR(255) NULL",
                'fechas_vencimiento_json' => "ALTER TABLE `boletas` ADD COLUMN `fechas_vencimiento_json` TEXT NULL",
                'otros_rubros_json' => "ALTER TABLE `boletas` ADD COLUMN `otros_rubros_json` LONGTEXT NULL",
                'cursos_precios_json' => "ALTER TABLE `boletas` ADD COLUMN `cursos_precios_json` LONGTEXT NULL AFTER `otros_rubros_json`",
                'razones_descuento_json' => "ALTER TABLE `boletas` ADD COLUMN `razones_descuento_json` LONGTEXT NULL AFTER `cursos_precios_json`",
                'observacion_descuento' => "ALTER TABLE `boletas` ADD COLUMN `observacion_descuento` VARCHAR(255) NULL AFTER `razones_descuento_json`",
                'ruta_firma' => "ALTER TABLE `boletas` ADD COLUMN `ruta_firma` VARCHAR(255) NULL",
                'fecha_firma' => "ALTER TABLE `boletas` ADD COLUMN `fecha_firma` DATETIME NULL",
                'token_firma' => "ALTER TABLE `boletas` ADD COLUMN `token_firma` VARCHAR(100) NULL",
                'token_expiracion' => "ALTER TABLE `boletas` ADD COLUMN `token_expiracion` DATETIME NULL",
                'enviado_email' => "ALTER TABLE `boletas` ADD COLUMN `enviado_email` TINYINT(1) NOT NULL DEFAULT 0",
            ];
            foreach ($columns as $col => $sql) {
                if (!in_array(strtolower($col), $existing, true)) {
                    DB::statement($sql);
                }
            }

            // Asegurar que el campo estado acepte los estados 'pendiente_firma' y 'firmada'
            try {
                DB::statement("ALTER TABLE `boletas` MODIFY COLUMN `estado` VARCHAR(50) NOT NULL DEFAULT 'pendiente_firma'");
            } catch (\Throwable $eEstado) {}

            \Illuminate\Support\Facades\Cache::put('schema_boletas_ok_v6', true, 86400);

            // Asegurar columnas contables para Reporte Semanal CEFI en tabla pagos
            if (Schema::hasTable('pagos')) {
                $existingPagos = array_map('strtolower', Schema::getColumnListing('pagos'));
                $colsPagos = [
                    'comprobante' => "ALTER TABLE `pagos` ADD COLUMN `comprobante` VARCHAR(100) NULL AFTER `metodo_pago`",
                    'cuenta_registro' => "ALTER TABLE `pagos` ADD COLUMN `cuenta_registro` VARCHAR(60) NULL DEFAULT 'BCR CEFI' AFTER `comprobante`",
                    'descripcion_pago' => "ALTER TABLE `pagos` ADD COLUMN `descripcion_pago` VARCHAR(80) NULL DEFAULT 'MENSUALIDAD' AFTER `cuenta_registro`",
                    'comision_porcentaje' => "ALTER TABLE `pagos` ADD COLUMN `comision_porcentaje` DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER `descripcion_pago`",
                    'ingreso_neto' => "ALTER TABLE `pagos` ADD COLUMN `ingreso_neto` DECIMAL(10,2) NULL AFTER `comision_porcentaje`",
                ];
                foreach ($colsPagos as $cPago => $sqlPago) {
                    if (!in_array($cPago, $existingPagos, true)) {
                        try {
                            DB::statement($sqlPago);
                        } catch (\Throwable $eColPago) {}
                    }
                }
            }

            // Asegurar que matriculas tenga id_boleta
            if (Schema::hasTable('matriculas') && !Schema::hasColumn('matriculas', 'id_boleta')) {
                DB::statement("ALTER TABLE `matriculas` ADD COLUMN `id_boleta` INT(11) NULL DEFAULT NULL AFTER `id_curso_activo`");
            }

            // Asegurar que seguimiento_pagos tenga estado VARCHAR(50) y columna fecha_pago
            if (Schema::hasTable('seguimiento_pagos')) {
                try {
                    DB::statement("ALTER TABLE `seguimiento_pagos` MODIFY COLUMN `estado` VARCHAR(50) NOT NULL DEFAULT 'pendiente'");
                } catch (\Throwable $eSegEstado) {}

                try {
                    if (!Schema::hasColumn('seguimiento_pagos', 'fecha_pago')) {
                        DB::statement("ALTER TABLE `seguimiento_pagos` ADD COLUMN `fecha_pago` DATETIME NULL AFTER `estado`");
                    }
                } catch (\Throwable $eFechaPago) {}
            }
        } catch (\Throwable $e) {
            // Ignorar excepciones de dialecto si se ejecuta bajo SQLite local
        }
    }

    /**
     * Historial y Bandeja de Boletas
     */
    public function index(Request $request)
    {
        self::ensureBoletasColumns();
        InteresesService::recalcularTodosLosIntereses();

        $query = Boleta::with(['estudiante', 'proximaCuota', 'seguimientoPagos']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('numero_boleta', 'like', "%{$search}%")
                  ->orWhereHas('estudiante', function($sq) use ($search) {
                      $sq->where('nombre', 'like', "%{$search}%")
                        ->orWhere('apellidos', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('cedula', 'like', "%{$search}%");
                  });
            });
        }

        if ($request->filled('estado')) {
            $query->where('estado', $request->estado);
        }

        if ($request->filled('rubro_ingreso')) {
            $rubroFiltro = trim((string) $request->rubro_ingreso);
            if ($rubroFiltro === 'sin_asignar') {
                $query->where(function ($q) {
                    $q->whereNull('rubro_ingreso')->orWhere('rubro_ingreso', '');
                });
            } else {
                $query->where('rubro_ingreso', $rubroFiltro);
            }
        }

        // Resumen financiero seccionado por Rubro de Ingreso / Fondo (excluye anuladas)
        $resumenFondosRaw = (clone $query)
            ->where('estado', '!=', 'anulada')
            ->selectRaw("COALESCE(NULLIF(TRIM(rubro_ingreso), ''), 'Sin asignar') as fondo, COUNT(*) as cantidad, COALESCE(SUM(total), 0) as facturado, COALESCE(SUM(monto_pagado), 0) as recaudado, COALESCE(SUM(saldo_pendiente), 0) as pendiente")
            ->groupBy('fondo')
            ->get()
            ->keyBy('fondo');

        $fondosOrden = ['Virtual', 'Presencial', 'Diplomado', 'Viajes', 'Sin asignar'];
        $resumen_fondos = [];
        foreach ($fondosOrden as $fondoNombre) {
            $row = $resumenFondosRaw->get($fondoNombre);
            $resumen_fondos[$fondoNombre] = [
                'cantidad' => (int) ($row->cantidad ?? 0),
                'facturado' => (float) ($row->facturado ?? 0),
                'recaudado' => (float) ($row->recaudado ?? 0),
                'pendiente' => (float) ($row->pendiente ?? 0),
            ];
        }

        // Conteo para alertas y filtros rápidos estilo CEFI
        $count_firmadas = Boleta::where('estado', 'firmada')->count();
        $count_pend_firma = Boleta::where('estado', 'pendiente_firma')->count();
        $count_oficiales = Boleta::whereIn('estado', ['pendiente', 'pago_parcial'])->count();
        $count_pagadas = Boleta::where('estado', 'pagada')->count();

        // Orden de prioridad idéntico a CEFI: firmadas primero, luego pendientes de firma, etc.
        $boletas = $query->orderByRaw("
            CASE 
                WHEN estado = 'firmada' THEN 1 
                WHEN estado = 'pendiente_firma' THEN 2 
                WHEN estado = 'pendiente' THEN 3 
                WHEN estado = 'pago_parcial' THEN 4
                WHEN estado = 'pagada' THEN 5
                ELSE 6 
            END
        ")->orderBy('fecha_creacion', 'desc')->paginate(15)->withQueryString();

        return view('boletas.index', compact('boletas', 'count_firmadas', 'count_pend_firma', 'count_oficiales', 'count_pagadas', 'resumen_fondos'));
    }

    /**
     * Control de Morosidad
     */
    public function morosidad(Request $request)
    {
        self::ensureBoletasColumns();
        InteresesService::recalcularTodosLosIntereses();

        $hoy = Carbon::today();
        $cuotasVencidas = SeguimientoPago::with(['boleta', 'estudiante'])
            ->where('estado', 'pendiente')
            ->where('fecha_vencimiento', '<', $hoy)
            ->whereHas('boleta', function ($q) {
                $q->whereNotIn('estado', ['anulada', 'pagada']);
            })
            ->get();

        $deudores = [];
        $global_capital_mora = 0.0;
        $global_interes_mora = 0.0;

        foreach ($cuotasVencidas as $cuota) {
            $est = $cuota->estudiante;
            if (!$est) continue;

            $id_est = $est->id;
            if (!isset($deudores[$id_est])) {
                $deudores[$id_est] = [
                    'id_estudiante' => $id_est,
                    'nombre' => trim($est->nombre . ' ' . $est->apellidos),
                    'email' => $est->email,
                    'telefono' => preg_replace('/[^0-9]/', '', $est->telefono),
                    'cuotas' => [],
                    'total_capital' => 0.0,
                    'total_mora' => 0.0,
                    'total_vencido' => 0.0,
                    'max_dias_atraso' => 0
                ];
            }

            $capital = floatval($cuota->monto_cuota);
            $mora = floatval($cuota->interes_acumulado);
            $total_cuota = $capital + $mora;
            $dias = $cuota->fecha_vencimiento->diffInDays($hoy);

            $deudores[$id_est]['cuotas'][] = [
                'id_cuota' => $cuota->id,
                'numero_boleta' => $cuota->boleta->numero_boleta ?? 'N/D',
                'numero_cuota' => $cuota->numero_cuota,
                'monto_cuota' => $capital,
                'interes_acumulado' => $mora,
                'total_cuota' => $total_cuota,
                'fecha_vencimiento' => $cuota->fecha_vencimiento->format('Y-m-d'),
                'dias_atraso' => $dias
            ];

            $deudores[$id_est]['total_capital'] += $capital;
            $deudores[$id_est]['total_mora'] += $mora;
            $deudores[$id_est]['total_vencido'] += $total_cuota;

            if ($dias > $deudores[$id_est]['max_dias_atraso']) {
                $deudores[$id_est]['max_dias_atraso'] = $dias;
            }

            $global_capital_mora += $capital;
            $global_interes_mora += $mora;
        }

        $global_deudores_count = count($deudores);
        $global_total_vencido = $global_capital_mora + $global_interes_mora;

        $configPagos = InteresesService::getConfiguracionPagos();
        $tasa_interes_mora = $configPagos['tasa_interes_mora'] ?? 2.0;

        return view('boletas.morosidad', compact(
            'deudores',
            'global_deudores_count',
            'global_capital_mora',
            'global_interes_mora',
            'global_total_vencido',
            'tasa_interes_mora'
        ));
    }

    /**
     * Estado de Cuenta - Vista Principal de Búsqueda
     */
    public function estadoCuenta(Request $request)
    {
        return view('boletas.estado_cuenta');
    }

    /**
     * Estado de Cuenta - Buscar estudiantes vía JSON
     */
    public function buscarEstudianteAjax(Request $request)
    {
        $term = trim((string)($request->get('term') ?: $request->get('q')));
        if (mb_strlen($term) < 2) {
            return response()->json([]);
        }

        // Normalizar tildes y dividir en palabras para permitir búsquedas como "Jose Perez" aunque en BD diga "José Pérez"
        $termLower = mb_strtolower($term, 'UTF-8');
        $termSinTildes = strtr($termLower, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
        ]);
        $tokens = array_values(array_filter(preg_split('/\s+/', $termSinTildes)));

        $normCol = function (string $col): string {
            return "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(LOWER(COALESCE({$col}, '')),'á','a'),'é','e'),'í','i'),'ó','o'),'ú','u'),'ñ','n')";
        };

        $estudiantes = Usuario::where(function($q) use ($tokens, $termSinTildes, $normCol) {
            // Cada palabra debe coincidir en nombre, apellidos, email, cédula o teléfono
            $q->where(function ($sub) use ($tokens, $normCol) {
                foreach ($tokens as $tok) {
                    $like = "%{$tok}%";
                    $sub->where(function ($w) use ($like, $normCol) {
                        $w->whereRaw($normCol('nombre') . ' LIKE ?', [$like])
                          ->orWhereRaw($normCol('apellidos') . ' LIKE ?', [$like])
                          ->orWhereRaw($normCol('email') . ' LIKE ?', [$like])
                          ->orWhereRaw($normCol('cedula') . ' LIKE ?', [$like])
                          ->orWhereRaw($normCol('telefono') . ' LIKE ?', [$like]);
                    });
                }
            })->orWhereRaw($normCol("CONCAT_WS(' ', nombre, apellidos)") . ' LIKE ?', ["%{$termSinTildes}%"]);
        })->orderByDesc('id')->take(25)->get();

        // Si la petición viene de Select2
        if ($request->has('q')) {
            $results = $estudiantes->map(function($e) {
                return [
                    'id' => $e->id,
                    'text' => trim($e->nombre . ' ' . ($e->apellidos ?? '')) . ' (' . ($e->email ?? '') . ') - ' . ($e->cedula ?? 'N/D')
                ];
            });
            return response()->json(['results' => $results]);
        }

        return response()->json($estudiantes);
    }

    /**
     * Estado de Cuenta - Datos del estudiante y sus boletas
     */
    public function getEstadoCuentaAjax($id)
    {
        try {
            self::ensureBoletasColumns();

            $estudiante = Usuario::find($id);
            if (!$estudiante) {
                return response()->json([
                    'success' => false,
                    'message' => 'Estudiante no encontrado (ID: ' . $id . ').'
                ], 404);
            }

            try {
                InteresesService::recalcularInteresesEstudiante($id);
            } catch (\Throwable $eInteres) {
                // Continuar si falla el recálculo
            }

            $boletas = Boleta::with(['proximaCuota', 'seguimientoPagos'])
                ->where('id_estudiante', $id)
                ->orderBy('fecha_creacion', 'desc')
                ->get();

            $boletasIds = $boletas->pluck('id')->filter()->all();

            $pagos = collect();
            if (Schema::hasTable('pagos') && count($boletasIds) > 0) {
                $pagos = Pago::whereIn('boleta_id', $boletasIds)
                    ->orderBy('fecha_pago', 'desc')
                    ->get();
            }

            $letras = collect();
            if (Schema::hasTable('seguimiento_pagos')) {
                $letras = SeguimientoPago::where('id_estudiante', $id)
                    ->with('boleta')
                    ->orderBy('fecha_vencimiento', 'asc')
                    ->get();
            }

            $arreglos = collect();
            if (Schema::hasTable('arreglos_pago')) {
                try {
                    $colEst = Schema::hasColumn('arreglos_pago', 'estudiante_id') 
                        ? 'estudiante_id' 
                        : (Schema::hasColumn('arreglos_pago', 'id_estudiante') ? 'id_estudiante' : null);
                    if ($colEst) {
                        $arreglos = DB::table('arreglos_pago')
                            ->where($colEst, $id)
                            ->where('estado', 'activo')
                            ->get();
                    }
                } catch (\Throwable $eArr) {
                    $arreglos = collect();
                }
            }

            $boletasPendientes = $boletas->whereIn('estado', ['pendiente', 'pago_parcial', 'en_arreglo']);
            $totalDeuda = floatval($boletasPendientes->sum('saldo_pendiente'));
            $totalMora = floatval($boletasPendientes->sum('interes_acumulado'));
            $totalCapital = max(0, $totalDeuda - $totalMora);

            $boletasMapped = $boletas->map(function($b) {
                $cuotaActiva = $b->proximaCuota;
                $totalCuotas = $b->seguimientoPagos ? $b->seguimientoPagos->count() : ($b->cuotas ?: 1);
                if ($totalCuotas <= 0) $totalCuotas = 1;

                $vencimientoStr = null;
                if ($cuotaActiva && $cuotaActiva->fecha_vencimiento) {
                    $vencimientoStr = $cuotaActiva->fecha_vencimiento instanceof Carbon 
                        ? $cuotaActiva->fecha_vencimiento->format('Y-m-d') 
                        : Carbon::parse($cuotaActiva->fecha_vencimiento)->format('Y-m-d');
                } elseif (!empty($b->fechas_vencimiento_json)) {
                    $fechasArr = json_decode($b->fechas_vencimiento_json, true);
                    if (is_array($fechasArr) && count($fechasArr) > 0) {
                        $vencimientoStr = $fechasArr[0];
                    }
                }

                $diffDias = null;
                $estadoVencimiento = 'sin_letras';
                if ($b->estado === 'pagada' || $b->saldo_pendiente <= 0) {
                    $estadoVencimiento = 'pagada';
                } elseif ($vencimientoStr) {
                    $hoy = Carbon::today();
                    $fechaVenc = Carbon::parse($vencimientoStr)->startOfDay();
                    $diffDias = (int)$hoy->diffInDays($fechaVenc, false);
                    if ($diffDias < 0) {
                        $estadoVencimiento = 'vencida';
                    } elseif ($diffDias === 0) {
                        $estadoVencimiento = 'hoy';
                    } elseif ($diffDias <= 5) {
                        $estadoVencimiento = 'pronto';
                    } else {
                        $estadoVencimiento = 'al_dia';
                    }
                }

                return [
                    'id' => $b->id,
                    'numero_boleta' => $b->numero_boleta ?? 'B-' . str_pad($b->id, 6, '0', STR_PAD_LEFT),
                    'fecha_creacion' => $b->fecha_creacion ? Carbon::parse($b->fecha_creacion)->format('Y-m-d') : 'N/D',
                    'total' => floatval($b->total),
                    'monto_pagado' => floatval($b->monto_pagado ?? 0),
                    'saldo_pendiente' => floatval($b->saldo_pendiente ?? 0),
                    'interes_acumulado' => floatval($b->interes_acumulado ?? 0),
                    'estado' => $b->estado,
                    'periodo' => $b->periodo,
                    'token_firma' => $b->token_firma,
                    'pdf_url' => route('boletas.pdf', ['id' => $b->id]),
                    'proximo_vencimiento' => [
                        'fecha' => $vencimientoStr ? Carbon::parse($vencimientoStr)->format('d/m/Y') : null,
                        'cuota_num' => $cuotaActiva ? $cuotaActiva->numero_cuota : 1,
                        'total_cuotas' => $totalCuotas,
                        'diff_dias' => $diffDias,
                        'estado' => $estadoVencimiento
                    ]
                ];
            });

            $letrasMapped = $letras->map(function($l) {
                $boletaNum = 'N/D';
                if ($l->boleta) {
                    $boletaNum = $l->boleta->numero_boleta ?? ('B-' . str_pad($l->boleta->id, 6, '0', STR_PAD_LEFT));
                }
                return [
                    'id' => $l->id,
                    'numero_cuota' => $l->numero_cuota ?? 1,
                    'boleta_numero' => $boletaNum,
                    'monto_cuota' => floatval($l->monto_cuota ?? 0),
                    'interes_acumulado' => floatval($l->interes_acumulado ?? 0),
                    'fecha_vencimiento' => $l->fecha_vencimiento ? Carbon::parse($l->fecha_vencimiento)->format('Y-m-d') : 'N/D',
                    'estado' => $l->estado ?? 'pendiente'
                ];
            });

            $pagosMapped = $pagos->map(function($p) {
                return [
                    'id' => $p->id,
                    'boleta_id' => $p->boleta_id,
                    'monto' => floatval($p->monto ?? 0),
                    'fecha_pago' => $p->fecha_pago ? Carbon::parse($p->fecha_pago)->format('Y-m-d H:i') : 'N/D',
                    'metodo_pago' => $p->metodo_pago ?? 'N/D',
                    'referencia' => $p->referencia ?? '',
                    'ruta_comprobante' => $p->ruta_comprobante ?? null
                ];
            });

            $arreglosMapped = $arreglos->map(function($a) {
                return [
                    'id' => $a->id,
                    'monto_total_acordado' => floatval($a->monto_total_acordado ?? 0),
                    'fecha_creacion' => isset($a->fecha_creacion) ? Carbon::parse($a->fecha_creacion)->format('Y-m-d') : 'N/D',
                    'estado' => $a->estado ?? 'activo',
                    'observaciones' => $a->observaciones ?? ''
                ];
            });

            $resumenData = [
                'deuda_total' => $totalDeuda,
                'total_capital' => $totalCapital,
                'total_mora' => $totalMora,
                'boletas_pendientes' => $boletas->whereNotIn('estado', ['pagada', 'anulada'])->count(),
            ];

            $estudianteData = [
                'id' => $estudiante->id,
                'nombre' => trim($estudiante->nombre . ' ' . ($estudiante->apellidos ?? '')),
                'apellidos' => $estudiante->apellidos ?? '',
                'email' => $estudiante->email,
                'telefono' => preg_replace('/[^0-9]/', '', $estudiante->telefono ?? ''),
                'cedula' => $estudiante->cedula ?? '',
                'deuda_total' => $totalDeuda,
                'total_capital' => $totalCapital,
                'total_mora' => $totalMora
            ];

            return response()->json([
                'success' => true,
                'data' => [
                    'estudiante' => $estudianteData,
                    'resumen' => $resumenData,
                    'boletas' => $boletasMapped,
                    'letras' => $letrasMapped,
                    'pagos' => $pagosMapped,
                    'arreglos' => $arreglosMapped
                ],
                // Compatibilidad raíz con la vista estado_cuenta.blade.php
                'estudiante' => $estudianteData,
                'resumen' => $resumenData,
                'boletas' => $boletasMapped,
                'pagos' => $pagosMapped,
                'letras' => $letrasMapped,
                'arreglos' => $arreglosMapped
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al cargar el estado de cuenta: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Formulario Oficial CEFI para Generar Boleta de Pago y Matrícula (3 Pasos)
     */
    public function generar(Request $request)
    {
        self::ensureBoletasColumns();

        $programas = Programa::orderBy('categoria', 'asc')
            ->orderBy('nombre_programa', 'asc')
            ->get();

        $programas_agrupados = $programas->groupBy(function($item) {
            return $item->categoria ?: 'General';
        });

        // Autocompletado si viene desde matrícula o curso
        $id_programa_auto = intval($request->get('id_programa_auto', 0));
        $id_plan_auto = intval($request->get('id_plan_auto', 0));
        $categoria_auto = '';

        if ($id_plan_auto > 0) {
            $plan = PlanEstudio::with('programa')->find($id_plan_auto);
            if ($plan && $plan->programa) {
                $id_programa_auto = $plan->programa->id_programa;
                $categoria_auto = $plan->programa->categoria ?: 'General';
            }
        }

        $periodo_auto_get = trim($request->get('periodo_auto', ''));
        $cuatrimestre_auto_get = '';
        $anio_auto_get = date('Y');
        if (!empty($periodo_auto_get)) {
            $parts = explode(' ', $periodo_auto_get);
            if (count($parts) >= 2) {
                $anio_auto_get = end($parts);
                array_pop($parts);
                $cuatrimestre_auto_get = implode(' ', $parts);
            }
        }

        $id_estudiante_auto = intval($request->get('id_estudiante', 0));
        $student_name_auto = '';
        $student_email_auto = '';

        if ($id_estudiante_auto > 0) {
            $est = Usuario::find($id_estudiante_auto);
            if ($est) {
                $student_name_auto = trim($est->nombre . ' ' . ($est->apellidos ?? ''));
                $student_email_auto = $est->email;
            }
        }

        $id_curso_retorno = intval($request->get('id_curso_retorno', 0));
        if ($id_curso_retorno === 0 && $id_estudiante_auto > 0 && $id_plan_auto > 0 && !empty($periodo_auto_get)) {
            $curActivo = DB::table('matriculas as m')
                ->join('cursos_activos as ca', 'm.id_curso_activo', '=', 'ca.id_curso_activo')
                ->where('m.id_estudiante', $id_estudiante_auto)
                ->where('ca.id_plan', $id_plan_auto)
                ->where('ca.periodo', $periodo_auto_get)
                ->select('ca.id_curso_activo')
                ->first();
            if ($curActivo) {
                $id_curso_retorno = intval($curActivo->id_curso_activo);
            }
        }

        $otrosRubros = \App\Services\OtrosRubrosService::all();
        $razonesDescuento = \App\Services\RazonesDescuentoService::all();

        return view('boletas.create', compact(
            'programas_agrupados',
            'otrosRubros',
            'razonesDescuento',
            'id_programa_auto',
            'id_plan_auto',
            'categoria_auto',
            'cuatrimestre_auto_get',
            'anio_auto_get',
            'id_estudiante_auto',
            'student_name_auto',
            'student_email_auto',
            'id_curso_retorno'
        ));
    }

    /**
     * Detección automática de cursos ya matriculados pendientes de boleta para el período
     */
    public function getMatriculasPendientesAjax(Request $request)
    {
        $id_estudiante = intval($request->get('id_estudiante', 0));
        $periodo = trim($request->get('periodo', ''));

        if ($id_estudiante <= 0 || empty($periodo)) {
            return response()->json(['success' => false, 'message' => 'Faltan datos requeridos.']);
        }

        try {
            $periodosMatch = [$periodo];
            if (preg_match('/(\d{4})/', $periodo, $ym)) {
                $yr = $ym[1];
                if (stripos($periodo, 'Programa Completo') !== false || stripos($periodo, 'I, II y III') !== false) {
                    $periodosMatch = array_merge($periodosMatch, ["I Cuatrimestre {$yr}", "II Cuatrimestre {$yr}", "III Cuatrimestre {$yr}"]);
                } elseif (stripos($periodo, 'I y II') !== false) {
                    $periodosMatch = array_merge($periodosMatch, ["I Cuatrimestre {$yr}", "II Cuatrimestre {$yr}"]);
                } elseif (stripos($periodo, 'II y III') !== false) {
                    $periodosMatch = array_merge($periodosMatch, ["II Cuatrimestre {$yr}", "III Cuatrimestre {$yr}"]);
                } elseif (stripos($periodo, 'I y III') !== false) {
                    $periodosMatch = array_merge($periodosMatch, ["I Cuatrimestre {$yr}", "III Cuatrimestre {$yr}"]);
                }
            }
            $periodosMatch = array_values(array_unique($periodosMatch));

            $cursos = DB::table('matriculas as m')
                ->join('cursos_activos as ca', 'm.id_curso_activo', '=', 'ca.id_curso_activo')
                ->where('m.id_estudiante', $id_estudiante)
                ->whereIn('ca.periodo', $periodosMatch)
                ->whereNull('m.id_boleta')
                ->pluck('ca.id_plan')
                ->map(fn($id) => (int)$id)
                ->all();

            return response()->json([
                'success' => true,
                'plan_ids' => array_values(array_unique($cursos))
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al detectar matrículas pendientes: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Obtiene los cursos asociados a un programa en formato JSON agrupados por cuatrimestre
     */
    public function getCursosPorProgramaAjax($id)
    {
        $programa = Programa::find($id);
        if (!$programa) {
            return response()->json(['success' => false, 'message' => 'Programa no encontrado.']);
        }

        $cursos = DB::table('plan_estudios')
            ->where('id_programa', $id)
            ->select('id_plan', 'cuatrimestre', 'codigo', 'materia', 'creditos')
            ->selectRaw('CASE WHEN precio > 0 THEN precio ELSE ? END as precio', [$programa->costo_materia ?? 0])
            ->orderBy('cuatrimestre', 'asc')
            ->orderBy('materia', 'asc')
            ->get();

        $cursos_agrupados = $cursos->groupBy(function($item) {
            return $item->cuatrimestre ?: 'General';
        });

        return response()->json([
            'success' => true,
            'cursos' => $cursos_agrupados
        ]);
    }

    /**
     * Obtiene todos los datos para armar la Boleta Técnica Oficial (Paso 3)
     */
    public function getBoletaDataAjax(Request $request)
    {
        self::ensureBoletasColumns();

        $id_estudiante = intval($request->get('id_estudiante', 0));
        $cursos_ids = $request->get('cursos_ids', []);
        $otros_rubros = $request->get('otros_rubros', []);

        if ($id_estudiante <= 0 || (empty($cursos_ids) && empty($otros_rubros))) {
            return response()->json(['success' => false, 'message' => 'Datos insuficientes. Se requiere estudiante y al menos un curso o rubro adicional.']);
        }

        $usuario = Usuario::find($id_estudiante);
        if (!$usuario) {
            return response()->json(['success' => false, 'message' => 'Estudiante no encontrado.']);
        }

        // Cédula limpia oficial
        $cedula = trim($usuario->cedula ?? '');
        if (empty($cedula) || !preg_match('/\d/', $cedula)) {
            $cedula = 'N/A';
        }

        // Cursos seleccionados con costos del plan y programa
        $cursos = collect();
        if (!empty($cursos_ids)) {
            $cursos = DB::table('plan_estudios as pe')
                ->join('programas as p', 'pe.id_programa', '=', 'p.id_programa')
                ->whereIn('pe.id_plan', $cursos_ids)
                ->select(
                    'pe.id_plan',
                    'pe.codigo',
                    'pe.materia',
                    'p.nombre_programa',
                    DB::raw('CASE WHEN pe.precio > 0 THEN pe.precio ELSE IFNULL(p.costo_materia, 0) END as precio'),
                    DB::raw('IFNULL(p.costo_matricula, 0) as costo_matricula'),
                    DB::raw('IFNULL(p.costo_biblioteca, 0) as costo_biblioteca'),
                    DB::raw('IFNULL(p.costo_inscripcion_unica, 0) as costo_inscripcion_unica')
                )
                ->get();
        }

        // Verificar si es la primera boleta del estudiante
        $es_primera_boleta = Boleta::where('id_estudiante', $id_estudiante)
            ->where('estado', '!=', 'anulada')
            ->count() === 0;

        return response()->json([
            'success' => true,
            'data' => [
                'usuario' => [
                    'id' => $usuario->id,
                    'nombre' => $usuario->nombre,
                    'apellidos' => $usuario->apellidos ?? '',
                    'cedula' => $cedula,
                    'email' => $usuario->email
                ],
                'cursos' => $cursos,
                'es_primera_boleta' => $es_primera_boleta
            ]
        ]);
    }

    /**
     * Matricula al estudiante en los cursos seleccionados (find or create)
     */
    protected function matricularEstudianteEnCursos(int $id_estudiante, array $cursos_ids, string $periodo, ?int $id_boleta = null): array
    {
        $matriculas_creadas = [];

        foreach ($cursos_ids as $id_plan) {
            $id_plan = (int)$id_plan;

            try {
                // 1. Buscar o crear curso activo para el periodo
                $cursoActivo = DB::table('cursos_activos')
                    ->where('id_plan', $id_plan)
                    ->whereRaw('TRIM(periodo) = TRIM(?)', [$periodo])
                    ->first();

                $id_curso_activo = null;
                if ($cursoActivo) {
                    $id_curso_activo = $cursoActivo->id_curso_activo;
                } else {
                    $dataCurso = [
                        'id_plan' => $id_plan,
                        'periodo' => $periodo,
                        'id_profesor' => null,
                    ];
                    if (Schema::hasColumn('cursos_activos', 'fecha_inicio')) {
                        $dataCurso['fecha_inicio'] = Carbon::now()->toDateString();
                    }
                    if (Schema::hasColumn('cursos_activos', 'en_supervision')) {
                        $dataCurso['en_supervision'] = 1;
                    }
                    $id_curso_activo = DB::table('cursos_activos')->insertGetId($dataCurso, 'id_curso_activo');
                }

                if (!$id_curso_activo) {
                    continue;
                }

                // 2. Buscar o crear matrícula
                $matricula = DB::table('matriculas')
                    ->where('id_estudiante', $id_estudiante)
                    ->where('id_curso_activo', $id_curso_activo)
                    ->first();

                if ($matricula) {
                    if ($id_boleta && Schema::hasColumn('matriculas', 'id_boleta') && empty($matricula->id_boleta)) {
                        DB::table('matriculas')
                            ->where('id_matricula', $matricula->id_matricula)
                            ->update(['id_boleta' => $id_boleta]);
                    }
                    $matriculas_creadas[] = $matricula->id_matricula;
                } else {
                    $insertData = [
                        'id_estudiante' => $id_estudiante,
                        'id_curso_activo' => $id_curso_activo,
                    ];
                    if ($id_boleta && Schema::hasColumn('matriculas', 'id_boleta')) {
                        $insertData['id_boleta'] = $id_boleta;
                    }
                    if (Schema::hasColumn('matriculas', 'fecha_matricula')) {
                        $insertData['fecha_matricula'] = Carbon::now();
                    }
                    $id_mat = DB::table('matriculas')->insertGetId($insertData, 'id_matricula');
                    $matriculas_creadas[] = $id_mat;
                }
            } catch (\Throwable $eMat) {
                // Registrar log pero no interrumpir la transacción general
                \Illuminate\Support\Facades\Log::warning('Aviso matricularEstudianteEnCursos: ' . $eMat->getMessage());
            }
        }

        return $matriculas_creadas;
    }

    /**
     * Normaliza el mapa de precios personalizados por id_plan enviado desde la boleta.
     */
    protected function parseCursosPrecios($raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $result = [];
        foreach ($raw as $idPlan => $precio) {
            $planKey = (string) ((int) $idPlan);
            if ($planKey !== '0' && is_numeric($precio)) {
                $result[$planKey] = round(max(0, floatval($precio)), 2);
            }
        }
        return $result;
    }

    /**
     * Aplica precios personalizados guardados en la boleta sobre la colección de cursos.
     */
    protected function aplicarPreciosPersonalizadosCursos($cursos, ?string $cursosPreciosJson)
    {
        $cursosPrecios = json_decode($cursosPreciosJson ?? '{}', true) ?: [];
        if (empty($cursosPrecios)) {
            return $cursos;
        }
        foreach ($cursos as $c) {
            $planKey = (string) ($c->id_plan ?? '');
            if ($planKey !== '' && array_key_exists($planKey, $cursosPrecios)) {
                $c->precio = max(0, floatval($cursosPrecios[$planKey]));
                $c->precio_personalizado = true;
            }
        }
        return $cursos;
    }

    /**
     * Crear o actualizar una razón de descuento / ajuste de precio (AJAX)
     */
    public function guardarRazonDescuento(Request $request)
    {
        \App\Services\RazonesDescuentoService::ensureTable();
        $nombre = trim((string) $request->input('nombre', ''));
        $id = $request->input('id');

        if ($nombre === '') {
            return response()->json(['success' => false, 'message' => 'El nombre es obligatorio.'], 422);
        }

        try {
            if ($id) {
                DB::table('razones_descuento')
                    ->where('id', (int) $id)
                    ->update(['nombre' => $nombre, 'activo' => 1]);
            } else {
                $existing = DB::table('razones_descuento')->where('nombre', $nombre)->first();
                if ($existing) {
                    DB::table('razones_descuento')->where('id', $existing->id)->update(['activo' => 1]);
                } else {
                    DB::table('razones_descuento')->insert([
                        'nombre' => $nombre,
                        'activo' => 1,
                    ]);
                }
            }

            return response()->json([
                'success' => true,
                'razones' => \App\Services\RazonesDescuentoService::all(),
            ]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'No se pudo guardar: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Eliminar (desactivar) una razón de descuento / ajuste de precio (AJAX)
     */
    public function eliminarRazonDescuento($id)
    {
        \App\Services\RazonesDescuentoService::ensureTable();
        try {
            DB::table('razones_descuento')
                ->where('id', (int) $id)
                ->update(['activo' => 0]);

            return response()->json([
                'success' => true,
                'razones' => \App\Services\RazonesDescuentoService::all(),
            ]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'No se pudo eliminar.'], 500);
        }
    }

    /**
     * Enviar Boleta al Estudiante para Firma Digital (Paso 3 - Acción 1)
     */
    public function enviarEnlaceFirma(Request $request)
    {
        self::ensureBoletasColumns();

        $request->validate([
            'id_estudiante' => 'required|integer|exists:usuarios,id',
            'cursos_ids' => 'nullable|array',
            'otros_rubros' => 'nullable|array',
            'periodo' => 'required|string',
            'total' => 'required',
            'cuotas' => 'required|integer|min:1'
        ]);

        $cursos_ids = is_array($request->cursos_ids) ? $request->cursos_ids : [];
        $otros_rubros = is_array($request->otros_rubros) ? $request->otros_rubros : [];
        if (empty($cursos_ids) && empty($otros_rubros)) {
            return response()->json(['success' => false, 'message' => 'Debe seleccionar al menos un curso o un rubro de pago adicional.'], 422);
        }

        try {
            DB::beginTransaction();

            $id_estudiante = (int)$request->id_estudiante;
            $periodo = trim($request->periodo);
            $rubro_ingreso = trim((string)($request->rubro_ingreso ?? '')) ?: null;
            $total = $this->parseMoney($request->total);
            $descuento = max(0, floatval($request->descuento ?? 0));
            $cuotas = max(1, min(24, intval($request->cuotas ?? 1)));
            $cobrar_inscripcion = (bool)($request->cobrar_inscripcion ?? false);
            $cobrar_biblioteca = (bool)($request->cobrar_biblioteca ?? false);
            $cobrar_matricula = (bool)($request->cobrar_matricula ?? true);
            $monto_matricula = $request->filled('monto_matricula') ? max(0, floatval($request->monto_matricula)) : null;
            $pago_inicial = min($total, max(0, floatval($request->pago_inicial ?? 0)));
            $pago_inicial_metodo = $request->pago_inicial_metodo ?? 'Efectivo';
            $funcionario = auth()->user()->nombre ?? 'Administración';
            $ref_input = trim($request->pago_inicial_referencia ?? '');
            $pago_inicial_referencia = empty($ref_input) ? "Cobrado por: {$funcionario}" : "{$ref_input} (Cobrado por: {$funcionario})";
            $saldo_pendiente = max(0, $total - $pago_inicial);
            $fechas_vencimiento = $request->fechas_vencimiento ?? [];
            $cursos_precios = $this->parseCursosPrecios($request->input('cursos_precios', []));
            $razones_descuento = array_values(array_filter(array_map('trim', (array) $request->input('razones_descuento', []))));
            $observacion_descuento = trim((string) $request->input('observacion_descuento', ''));

            $token_firma = bin2hex(random_bytes(32));
            $token_expiracion = Carbon::now()->addDays(7);

            // Crear boleta en estado pendiente_firma
            $boleta = Boleta::create([
                'id_estudiante' => $id_estudiante,
                'id_creador' => auth()->id() ?? 1,
                'total' => $total,
                'descuento' => $descuento,
                'pago_inicial' => $pago_inicial,
                'pago_inicial_metodo' => $pago_inicial_metodo,
                'pago_inicial_referencia' => $pago_inicial_referencia,
                'saldo_pendiente' => $saldo_pendiente,
                'monto_pagado' => $pago_inicial,
                'estado' => 'pendiente_firma',
                'periodo' => $periodo,
                'rubro_ingreso' => $rubro_ingreso,
                'cuotas' => $cuotas,
                'aplicar_cargos_fijos' => ($cobrar_inscripcion || $cobrar_biblioteca),
                'cobrar_inscripcion' => $cobrar_inscripcion,
                'cobrar_biblioteca' => $cobrar_biblioteca,
                'cobrar_matricula' => $cobrar_matricula,
                'monto_matricula' => $cobrar_matricula ? $monto_matricula : 0.00,
                'fechas_vencimiento_json' => !empty($fechas_vencimiento) ? json_encode($fechas_vencimiento) : null,
                'otros_rubros_json' => !empty($otros_rubros) ? json_encode($otros_rubros) : null,
                'cursos_precios_json' => !empty($cursos_precios) ? json_encode($cursos_precios) : null,
                'razones_descuento_json' => !empty($razones_descuento) ? json_encode($razones_descuento) : null,
                'observacion_descuento' => $observacion_descuento !== '' ? $observacion_descuento : null,
                'token_firma' => $token_firma,
                'token_expiracion' => $token_expiracion,
                'fecha_creacion' => Carbon::now()
            ]);

            $numero_boleta = "B-" . str_pad($boleta->id, 6, "0", STR_PAD_LEFT);
            $boleta->update(['numero_boleta' => $numero_boleta]);

            // Matricular estudiante en los cursos y vincular id_boleta
            if (!empty($cursos_ids)) {
                $this->matricularEstudianteEnCursos($id_estudiante, $cursos_ids, $periodo, $boleta->id);
            }

            DB::commit();

            $enlace_firma = url('/boletas/firmar/' . $token_firma);

            // Envío institucional de correo electrónico con enlace de firma digital
            $correoEnviado = $this->enviarCorreoFirma($boleta);

            $msgSuccess = 'Boleta generada y enviada al correo del estudiante para su firma digital.';
            if (!$correoEnviado && $boleta->estudiante && !empty($boleta->estudiante->email)) {
                $msgSuccess = 'Borrador de boleta guardado. Se generó el enlace de firma para compartir manualmente.';
            }

            return response()->json([
                'success' => true,
                'message' => $msgSuccess,
                'boleta_id' => $boleta->id,
                'enlace_firma' => $enlace_firma,
                'correo_enviado' => $correoEnviado,
                'correo_destinatario' => $boleta->estudiante?->email ?? null
            ]);

        } catch (\Throwable $e) {
            DB::rollBack();
            \Illuminate\Support\Facades\Log::error('Error enviarEnlaceFirma: ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine());
            return response()->json([
                'success' => false,
                'message' => 'Error al procesar la boleta: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Guardar y Oficializar Boleta Directamente (Paso 3 - Acción 2 para atención administrativa)
     */
    public function guardarOficializarBoleta(Request $request)
    {
        self::ensureBoletasColumns();

        $request->validate([
            'id_estudiante' => 'required|integer|exists:usuarios,id',
            'cursos_ids' => 'nullable|array',
            'otros_rubros' => 'nullable|array',
            'periodo' => 'required|string',
            'total' => 'required',
            'cuotas' => 'required|integer|min:1'
        ]);

        $cursos_ids = is_array($request->cursos_ids) ? $request->cursos_ids : [];
        $otros_rubros = is_array($request->otros_rubros) ? $request->otros_rubros : [];
        if (empty($cursos_ids) && empty($otros_rubros)) {
            return response()->json(['success' => false, 'message' => 'Debe seleccionar al menos un curso o un rubro de pago adicional.'], 422);
        }

        try {
            DB::beginTransaction();

            $id_estudiante = (int)$request->id_estudiante;
            $periodo = trim($request->periodo);
            $rubro_ingreso = trim((string)($request->rubro_ingreso ?? '')) ?: null;
            $total = $this->parseMoney($request->total);
            $descuento = max(0, floatval($request->descuento ?? 0));
            $cuotas = max(1, min(24, intval($request->cuotas ?? 1)));
            $cobrar_inscripcion = (bool)($request->cobrar_inscripcion ?? false);
            $cobrar_biblioteca = (bool)($request->cobrar_biblioteca ?? false);
            $cobrar_matricula = (bool)($request->cobrar_matricula ?? true);
            $monto_matricula = $request->filled('monto_matricula') ? max(0, floatval($request->monto_matricula)) : null;
            $pago_inicial = min($total, max(0, floatval($request->pago_inicial ?? 0)));
            $pago_inicial_metodo = $request->pago_inicial_metodo ?? 'Efectivo';
            $funcionario = auth()->user()->nombre ?? 'Administración';
            $ref_input = trim($request->pago_inicial_referencia ?? '');
            $pago_inicial_referencia = empty($ref_input) ? "Cobrado por: {$funcionario}" : "{$ref_input} (Cobrado por: {$funcionario})";
            $fechas_vencimiento = $request->fechas_vencimiento ?? [];
            $cursos_precios = $this->parseCursosPrecios($request->input('cursos_precios', []));
            $razones_descuento = array_values(array_filter(array_map('trim', (array) $request->input('razones_descuento', []))));
            $observacion_descuento = trim((string) $request->input('observacion_descuento', ''));

            // Procesar firma en canvas si se dibujó
            $ruta_firma = null;
            $signature_data_url = $request->signature ?? '';
            if (!empty($signature_data_url) && str_starts_with($signature_data_url, 'data:image')) {
                $dir_firmas = public_path('uploads/firmas');
                if (!file_exists($dir_firmas)) {
                    @mkdir($dir_firmas, 0777, true);
                }
                $data_parts = explode(',', $signature_data_url);
                $decoded_image = base64_decode(end($data_parts));
                $firma_filename = 'firma_boleta_' . time() . '_' . $id_estudiante . '.png';
                file_put_contents($dir_firmas . '/' . $firma_filename, $decoded_image);
                $ruta_firma = 'uploads/firmas/' . $firma_filename;
            }

            $saldo_pendiente = max(0, $total - $pago_inicial);
            $estado = ($saldo_pendiente <= 0) ? 'pagada' : (($pago_inicial > 0) ? 'pago_parcial' : 'pendiente');

            // Crear boleta oficial
            $boleta = Boleta::create([
                'id_estudiante' => $id_estudiante,
                'id_creador' => auth()->id() ?? 1,
                'total' => $total,
                'descuento' => $descuento,
                'pago_inicial' => $pago_inicial,
                'pago_inicial_metodo' => $pago_inicial_metodo,
                'pago_inicial_referencia' => $pago_inicial_referencia,
                'saldo_pendiente' => $saldo_pendiente,
                'monto_pagado' => $pago_inicial,
                'estado' => $estado,
                'periodo' => $periodo,
                'rubro_ingreso' => $rubro_ingreso,
                'cuotas' => $cuotas,
                'aplicar_cargos_fijos' => ($cobrar_inscripcion || $cobrar_biblioteca),
                'cobrar_inscripcion' => $cobrar_inscripcion,
                'cobrar_biblioteca' => $cobrar_biblioteca,
                'cobrar_matricula' => $cobrar_matricula,
                'monto_matricula' => $cobrar_matricula ? $monto_matricula : 0.00,
                'fechas_vencimiento_json' => !empty($fechas_vencimiento) ? json_encode($fechas_vencimiento) : null,
                'otros_rubros_json' => !empty($otros_rubros) ? json_encode($otros_rubros) : null,
                'cursos_precios_json' => !empty($cursos_precios) ? json_encode($cursos_precios) : null,
                'razones_descuento_json' => !empty($razones_descuento) ? json_encode($razones_descuento) : null,
                'observacion_descuento' => $observacion_descuento !== '' ? $observacion_descuento : null,
                'ruta_firma' => $ruta_firma,
                'fecha_firma' => $ruta_firma ? Carbon::now() : null,
                'fecha_creacion' => Carbon::now()
            ]);

            $numero_boleta = "B-" . str_pad($boleta->id, 6, "0", STR_PAD_LEFT);
            $boleta->update(['numero_boleta' => $numero_boleta]);

            // Matricular estudiante y asociar boleta
            if (!empty($cursos_ids)) {
                $this->matricularEstudianteEnCursos($id_estudiante, $cursos_ids, $periodo, $boleta->id);
            }

            // Registrar pago inicial si aplica
            if ($pago_inicial > 0) {
                $contableIni = $this->calcularDatosContablesPago(
                    $pago_inicial,
                    $pago_inicial_metodo,
                    $request->input('pago_inicial_cuenta', 'BCR CEFI'),
                    $request->input('pago_inicial_descripcion', $cobrar_matricula ? 'MATRÍCULA' : 'MENSUALIDAD'),
                    $ref_input,
                    $request->input('pago_inicial_comision')
                );
                Pago::create([
                    'boleta_id' => $boleta->id,
                    'monto' => $pago_inicial,
                    'metodo_pago' => $pago_inicial_metodo,
                    'comprobante' => $contableIni['comprobante'],
                    'cuenta_registro' => $contableIni['cuenta_registro'],
                    'descripcion_pago' => $contableIni['descripcion_pago'],
                    'comision_porcentaje' => $contableIni['comision_porcentaje'],
                    'ingreso_neto' => $contableIni['ingreso_neto'],
                    'referencia' => $pago_inicial_referencia,
                    'registrado_por' => auth()->id() ?? null,
                    'fecha_pago' => Carbon::now()
                ]);
            }

            // Generar Cuotas de Seguimiento
            $this->generarCuotasSeguimiento($boleta->id, $id_estudiante, $saldo_pendiente, $cuotas, is_array($fechas_vencimiento) ? $fechas_vencimiento : []);

            DB::commit();

            // Generar archivo físico oficial de PDF y adjuntar al expediente
            try {
                $ruta_pdf_disco = BoletaPdfService::generar($boleta->id, 'F');
                $boleta->update(['ruta_pdf' => 'uploads/boletas/boleta_' . $boleta->id . '.pdf']);
                ExpedienteStorageService::adjuntarBoletaPdf(
                    $boleta,
                    $ruta_pdf_disco,
                    'Boleta de Matrícula',
                    '03_Admision_y_Matricula',
                    'boleta',
                    '',
                    'Boleta oficializada (' . ucfirst(str_replace('_', ' ', (string)$boleta->estado)) . ')'
                );
            } catch (\Throwable $ePdf) {
                // PDF fallback
            }

            // Enviar correo con comprobante PDF oficial al estudiante
            $this->enviarCorreoBoletaOficial($boleta);

            return response()->json([
                'success' => true,
                'message' => 'Boleta oficializada con éxito y enviada por correo al estudiante.',
                'boleta_id' => $boleta->id,
                'pdf_url' => route('boletas.pdf', ['id' => $boleta->id])
            ]);

        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error al oficializar la boleta: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Vista de Revisión y Procesamiento de Boleta Firmada
     */
    public function procesarBoleta($id)
    {
        self::ensureBoletasColumns();

        $boleta = Boleta::with(['estudiante', 'seguimientoPagos'])->findOrFail($id);
        $estudiante = $boleta->estudiante;

        // Cursos vinculados
        $cursos = DB::table('matriculas as m')
            ->join('cursos_activos as ca', 'm.id_curso_activo', '=', 'ca.id_curso_activo')
            ->join('plan_estudios as pe', 'ca.id_plan', '=', 'pe.id_plan')
            ->join('programas as p', 'pe.id_programa', '=', 'p.id_programa')
            ->where('m.id_boleta', $id)
            ->where('m.id_estudiante', $boleta->id_estudiante)
            ->select(
                'pe.id_plan',
                'pe.codigo',
                'pe.materia',
                'p.nombre_programa',
                DB::raw('CASE WHEN pe.precio > 0 THEN pe.precio ELSE IFNULL(p.costo_materia, 0) END as precio'),
                DB::raw('IFNULL(p.costo_matricula, 0) as costo_matricula'),
                DB::raw('IFNULL(p.costo_biblioteca, 0) as costo_biblioteca'),
                DB::raw('IFNULL(p.costo_inscripcion_unica, 0) as costo_inscripcion_unica')
            )
            ->get();

        $cursos = $this->aplicarPreciosPersonalizadosCursos($cursos, $boleta->cursos_precios_json);

        $fechas_vencimiento_saved = json_decode($boleta->fechas_vencimiento_json ?? '[]', true) ?: [];

        return view('boletas.procesar', compact('boleta', 'estudiante', 'cursos', 'fechas_vencimiento_saved'));
    }

    /**
     * Vista de Edición de Boleta Existente
     */
    public function editar($id)
    {
        self::ensureBoletasColumns();

        $boleta = Boleta::with(['estudiante', 'seguimientoPagos'])->findOrFail($id);
        if ($boleta->estado === 'anulada') {
            return redirect()->route('boletas.index')->with('error', 'No se puede editar una boleta anulada.');
        }

        $estudiante = $boleta->estudiante;

        // Cursos actualmente vinculados a esta boleta
        $cursos_actuales = DB::table('matriculas as m')
            ->join('cursos_activos as ca', 'm.id_curso_activo', '=', 'ca.id_curso_activo')
            ->join('plan_estudios as pe', 'ca.id_plan', '=', 'pe.id_plan')
            ->join('programas as p', 'pe.id_programa', '=', 'p.id_programa')
            ->where('m.id_boleta', $id)
            ->where('m.id_estudiante', $boleta->id_estudiante)
            ->select(
                'pe.id_plan',
                'pe.id_programa',
                'pe.codigo',
                'pe.materia',
                'p.nombre_programa',
                DB::raw('CASE WHEN pe.precio > 0 THEN pe.precio ELSE IFNULL(p.costo_materia, 0) END as precio'),
                DB::raw('IFNULL(p.costo_matricula, 0) as costo_matricula'),
                DB::raw('IFNULL(p.costo_biblioteca, 0) as costo_biblioteca'),
                DB::raw('IFNULL(p.costo_inscripcion_unica, 0) as costo_inscripcion_unica')
            )
            ->get();

        $cursos_actuales = $this->aplicarPreciosPersonalizadosCursos($cursos_actuales, $boleta->cursos_precios_json);

        // Separar periodo (ej. "I Cuatrimestre 2026")
        $cuatrimestre_actual = 'I Cuatrimestre';
        $anio_actual = date('Y');
        if (!empty($boleta->periodo)) {
            $parts = explode(' ', trim($boleta->periodo));
            if (count($parts) >= 2 && is_numeric(end($parts))) {
                $anio_actual = array_pop($parts);
                $cuatrimestre_actual = implode(' ', $parts);
            } else {
                $cuatrimestre_actual = trim($boleta->periodo);
            }
        }

        $programas = Programa::orderBy('categoria', 'asc')
            ->orderBy('nombre_programa', 'asc')
            ->get();

        $programas_agrupados = $programas->groupBy(function ($item) {
            return $item->categoria ?: 'General';
        });

        $otrosRubros = \App\Services\OtrosRubrosService::all();
        $razonesDescuento = \App\Services\RazonesDescuentoService::all();

        $fechas_vencimiento_saved = json_decode($boleta->fechas_vencimiento_json ?? '[]', true) ?: [];
        $otros_rubros_saved = json_decode($boleta->otros_rubros_json ?? '[]', true) ?: [];
        $razones_descuento_saved = json_decode($boleta->razones_descuento_json ?? '[]', true) ?: [];
        $cuotas_pagadas_count = $boleta->seguimientoPagos->whereIn('estado', ['pagado', 'pagada'])->count();

        return view('boletas.editar', compact(
            'boleta',
            'estudiante',
            'cursos_actuales',
            'cuatrimestre_actual',
            'anio_actual',
            'programas_agrupados',
            'otrosRubros',
            'razonesDescuento',
            'fechas_vencimiento_saved',
            'otros_rubros_saved',
            'razones_descuento_saved',
            'cuotas_pagadas_count'
        ));
    }

    /**
     * Guardar cambios de una boleta existente (cursos, montos, rubros, cuotas y PDF)
     */
    public function actualizar(Request $request, $id)
    {
        self::ensureBoletasColumns();

        $boleta = Boleta::findOrFail($id);
        if ($boleta->estado === 'anulada') {
            return response()->json(['success' => false, 'message' => 'No se puede editar una boleta anulada.'], 422);
        }

        $request->validate([
            'cursos_ids' => 'nullable|array',
            'otros_rubros' => 'nullable|array',
            'periodo' => 'required|string',
            'total' => 'required',
            'cuotas' => 'required|integer|min:1|max:24'
        ]);

        $cursos_ids = is_array($request->cursos_ids) ? array_values(array_unique(array_map('intval', $request->cursos_ids))) : [];
        $otros_rubros = is_array($request->otros_rubros) ? $request->otros_rubros : [];
        if (empty($cursos_ids) && empty($otros_rubros)) {
            return response()->json(['success' => false, 'message' => 'Debe seleccionar al menos un curso o un rubro de pago adicional.'], 422);
        }

        $total = $this->parseMoney($request->total);
        $monto_pagado = max(0, floatval($boleta->monto_pagado ?? 0));

        if ($total < $monto_pagado) {
            return response()->json([
                'success' => false,
                'message' => 'El nuevo total (₡' . number_format($total, 2) . ') no puede ser menor al monto ya pagado por el estudiante (₡' . number_format($monto_pagado, 2) . ').'
            ], 422);
        }

        try {
            DB::beginTransaction();

            $periodo = trim($request->periodo);
            $rubro_ingreso = trim((string)($request->rubro_ingreso ?? '')) ?: null;
            $descuento = max(0, floatval($request->descuento ?? 0));
            $cuotas = max(1, min(24, intval($request->cuotas ?? 1)));
            $cobrar_inscripcion = (bool)($request->cobrar_inscripcion ?? false);
            $cobrar_biblioteca = (bool)($request->cobrar_biblioteca ?? false);
            $cobrar_matricula = (bool)($request->cobrar_matricula ?? false);
            $monto_matricula = $request->filled('monto_matricula') ? max(0, floatval($request->monto_matricula)) : null;
            $fechas_vencimiento = is_array($request->fechas_vencimiento) ? $request->fechas_vencimiento : [];
            $cursos_precios = $this->parseCursosPrecios($request->input('cursos_precios', []));
            $razones_descuento = array_values(array_filter(array_map('trim', (array) $request->input('razones_descuento', []))));
            $observacion_descuento = trim((string) $request->input('observacion_descuento', ''));

            $saldo_pendiente = max(0, round($total - $monto_pagado, 2));

            if (in_array($boleta->estado, ['pendiente_firma', 'firmada'], true) && $monto_pagado <= 0) {
                $estado = $boleta->estado;
            } else {
                $estado = ($saldo_pendiente <= 0) ? 'pagada' : (($monto_pagado > 0) ? 'pago_parcial' : 'pendiente');
            }

            $boleta->update([
                'total' => $total,
                'descuento' => $descuento,
                'saldo_pendiente' => $saldo_pendiente,
                'estado' => $estado,
                'periodo' => $periodo,
                'rubro_ingreso' => $rubro_ingreso,
                'cuotas' => $cuotas,
                'aplicar_cargos_fijos' => ($cobrar_inscripcion || $cobrar_biblioteca),
                'cobrar_inscripcion' => $cobrar_inscripcion,
                'cobrar_biblioteca' => $cobrar_biblioteca,
                'cobrar_matricula' => $cobrar_matricula,
                'monto_matricula' => $cobrar_matricula ? $monto_matricula : 0.00,
                'fechas_vencimiento_json' => !empty($fechas_vencimiento) ? json_encode($fechas_vencimiento) : null,
                'otros_rubros_json' => !empty($otros_rubros) ? json_encode($otros_rubros) : null,
                'cursos_precios_json' => !empty($cursos_precios) ? json_encode($cursos_precios) : null,
                'razones_descuento_json' => !empty($razones_descuento) ? json_encode($razones_descuento) : null,
                'observacion_descuento' => $observacion_descuento !== '' ? $observacion_descuento : null,
            ]);

            // Sincronizar matrículas asociadas a esta boleta
            $cursosAfectados = [];
            if (Schema::hasTable('matriculas') && Schema::hasColumn('matriculas', 'id_boleta')) {
                $cursosAfectados = DB::table('matriculas')
                    ->where('id_boleta', $boleta->id)
                    ->pluck('id_curso_activo')
                    ->filter()
                    ->map('intval')
                    ->unique()
                    ->toArray();

                DB::table('matriculas')->where('id_boleta', $boleta->id)->delete();
            }

            if (!empty($cursos_ids)) {
                $this->matricularEstudianteEnCursos($boleta->id_estudiante, $cursos_ids, $periodo, $boleta->id);
            }

            if (!empty($cursosAfectados) && Schema::hasTable('cursos_activos')) {
                foreach ($cursosAfectados as $idCa) {
                    $tieneMatriculas = DB::table('matriculas')->where('id_curso_activo', $idCa)->exists();
                    if (!$tieneMatriculas) {
                        DB::table('cursos_activos')
                            ->where('id_curso_activo', $idCa)
                            ->whereNull('id_profesor')
                            ->delete();
                    }
                }
            }

            // Recalcular cuotas pendientes respetando las ya pagadas
            $cuotasPagadasCount = SeguimientoPago::where('id_boleta', $boleta->id)
                ->whereIn('estado', ['pagado', 'pagada'])
                ->count();

            SeguimientoPago::where('id_boleta', $boleta->id)
                ->whereNotIn('estado', ['pagado', 'pagada'])
                ->delete();

            if ($saldo_pendiente > 0) {
                $cuotasRestantes = max(1, $cuotas - $cuotasPagadasCount);
                $cuotaBase = round($saldo_pendiente / $cuotasRestantes, 2);
                $residuo = round($saldo_pendiente - ($cuotaBase * ($cuotasRestantes - 1)), 2);

                for ($j = 1; $j <= $cuotasRestantes; $j++) {
                    $numCuota = $cuotasPagadasCount + $j;
                    $monto = ($j === $cuotasRestantes) ? max(0.0, $residuo) : $cuotaBase;
                    $vencimiento = !empty($fechas_vencimiento[$numCuota - 1])
                        ? Carbon::parse($fechas_vencimiento[$numCuota - 1])
                        : Carbon::today()->addMonthsNoOverflow($numCuota - 1);

                    SeguimientoPago::create([
                        'id_boleta' => $boleta->id,
                        'id_estudiante' => $boleta->id_estudiante,
                        'numero_cuota' => $numCuota,
                        'monto_cuota' => $monto,
                        'interes_acumulado' => 0.00,
                        'fecha_vencimiento' => $vencimiento,
                        'estado' => 'pendiente',
                        'fecha_creacion' => Carbon::now(),
                    ]);
                }

                if ($cuotasPagadasCount + $cuotasRestantes !== $cuotas) {
                    $boleta->update(['cuotas' => $cuotasPagadasCount + $cuotasRestantes]);
                }
            } elseif ($cuotasPagadasCount === 0) {
                SeguimientoPago::create([
                    'id_boleta' => $boleta->id,
                    'id_estudiante' => $boleta->id_estudiante,
                    'numero_cuota' => 1,
                    'monto_cuota' => 0.00,
                    'interes_acumulado' => 0.00,
                    'fecha_vencimiento' => Carbon::today(),
                    'estado' => 'pagado',
                    'fecha_creacion' => Carbon::now(),
                ]);
            }

            DB::commit();

            // Regenerar PDF oficial y actualizar en el expediente
            try {
                $ruta_pdf_disco = BoletaPdfService::generar($boleta->id, 'F');
                $boleta->update(['ruta_pdf' => 'uploads/boletas/boleta_' . $boleta->id . '.pdf']);
                ExpedienteStorageService::adjuntarBoletaPdf(
                    $boleta,
                    $ruta_pdf_disco,
                    'Boleta de Matrícula (Editada)',
                    '03_Admision_y_Matricula',
                    'boleta',
                    '',
                    'Boleta editada (' . ucfirst(str_replace('_', ' ', (string)$boleta->estado)) . ')'
                );
            } catch (\Throwable $ePdf) {
                // PDF fallback
            }

            return response()->json([
                'success' => true,
                'message' => 'Boleta actualizada correctamente y PDF regenerado.',
                'boleta_id' => $boleta->id,
                'pdf_url' => route('boletas.pdf', ['id' => $boleta->id])
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error al actualizar la boleta: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Confirmar Oficialización de Boleta previamente firmada
     */
    public function oficializarBoletaFirmada(Request $request, $id)
    {
        self::ensureBoletasColumns();

        $boleta = Boleta::findOrFail($id);

        if ($boleta->estado !== 'firmada') {
            return response()->json([
                'success' => false,
                'message' => "Esta boleta no puede oficializarse porque su estado actual es '{$boleta->estado}'."
            ], 422);
        }

        try {
            DB::beginTransaction();

            $total = floatval($boleta->total);
            $pago_inicial = min($total, max(0, floatval($request->pago_inicial ?? 0)));
            $pago_inicial_metodo = $request->pago_inicial_metodo ?? 'Efectivo';
            $funcionario = auth()->user()->nombre ?? 'Administración';
            $ref_input = trim($request->pago_inicial_referencia ?? '');
            $pago_inicial_referencia = empty($ref_input) ? "Cobrado por: {$funcionario}" : "{$ref_input} (Cobrado por: {$funcionario})";
            $fechas_vencimiento = $request->fechas_vencimiento ?? [];
            $cursos_precios = $this->parseCursosPrecios($request->input('cursos_precios', []));
            $razones_descuento = array_values(array_filter(array_map('trim', (array) $request->input('razones_descuento', []))));
            $observacion_descuento = trim((string) $request->input('observacion_descuento', ''));

            $saldo_pendiente = max(0, $total - $pago_inicial);
            $estado = ($saldo_pendiente <= 0) ? 'pagada' : (($pago_inicial > 0) ? 'pago_parcial' : 'pendiente');

            $boleta->update([
                'pago_inicial' => $pago_inicial,
                'pago_inicial_metodo' => $pago_inicial_metodo,
                'pago_inicial_referencia' => $pago_inicial_referencia,
                'monto_pagado' => $pago_inicial,
                'saldo_pendiente' => $saldo_pendiente,
                'estado' => $estado,
                'fechas_vencimiento_json' => !empty($fechas_vencimiento) ? json_encode($fechas_vencimiento) : $boleta->fechas_vencimiento_json
            ]);

            // Registrar pago inicial si aplica
            if ($pago_inicial > 0) {
                $contableIni = $this->calcularDatosContablesPago(
                    $pago_inicial,
                    $pago_inicial_metodo,
                    $request->input('pago_inicial_cuenta', 'BCR CEFI'),
                    $request->input('pago_inicial_descripcion', $cobrar_matricula ? 'MATRÍCULA' : 'MENSUALIDAD'),
                    $ref_input,
                    $request->input('pago_inicial_comision')
                );
                Pago::create([
                    'boleta_id' => $boleta->id,
                    'monto' => $pago_inicial,
                    'metodo_pago' => $pago_inicial_metodo,
                    'comprobante' => $contableIni['comprobante'],
                    'cuenta_registro' => $contableIni['cuenta_registro'],
                    'descripcion_pago' => $contableIni['descripcion_pago'],
                    'comision_porcentaje' => $contableIni['comision_porcentaje'],
                    'ingreso_neto' => $contableIni['ingreso_neto'],
                    'referencia' => $pago_inicial_referencia,
                    'registrado_por' => auth()->id() ?? null,
                    'fecha_pago' => Carbon::now()
                ]);
            }

            // Generar o regenerar Cuotas de Seguimiento
            SeguimientoPago::where('id_boleta', $boleta->id)->delete();
            $cuotas = max(1, (int)$boleta->cuotas);
            $this->generarCuotasSeguimiento($boleta->id, (int)$boleta->id_estudiante, $saldo_pendiente, $cuotas, is_array($fechas_vencimiento) ? $fechas_vencimiento : []);

            DB::commit();

            // Generar PDF físico oficial y adjuntar al expediente
            try {
                $ruta_pdf_disco = BoletaPdfService::generar($boleta->id, 'F');
                $boleta->update(['ruta_pdf' => 'uploads/boletas/boleta_' . $boleta->id . '.pdf']);
                ExpedienteStorageService::adjuntarBoletaPdf(
                    $boleta,
                    $ruta_pdf_disco,
                    'Boleta de Matrícula',
                    '03_Admision_y_Matricula',
                    'boleta',
                    '',
                    'Boleta firmada y oficializada (' . ucfirst(str_replace('_', ' ', (string)$boleta->estado)) . ')'
                );
            } catch (\Throwable $ePdf) {
                // PDF fallback
            }

            // Enviar correo con comprobante PDF oficial al estudiante
            $this->enviarCorreoBoletaOficial($boleta);

            return response()->json([
                'success' => true,
                'message' => 'Boleta oficializada con éxito y enviada por correo al estudiante.',
                'boleta_id' => $boleta->id,
                'pdf_url' => route('boletas.pdf', ['id' => $boleta->id])
            ]);

        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error al oficializar boleta: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Vista pública para que el estudiante estampe su firma digital
     */
    public function firmarPublico($token)
    {
        self::ensureBoletasColumns();

        $boleta = Boleta::with('estudiante')->where('token_firma', $token)->first();

        if (!$boleta) {
            abort(404, 'Enlace no válido o la boleta no existe.');
        }

        if ($boleta->estado !== 'pendiente_firma') {
            return view('boletas.ya_firmada', compact('boleta'));
        }

        if ($boleta->token_expiracion && Carbon::now()->greaterThan($boleta->token_expiracion)) {
            abort(403, 'Este enlace de firma ha expirado. Por favor solicite uno nuevo a la administración.');
        }

        $estudiante = $boleta->estudiante;
        $cursos = DB::table('matriculas as m')
            ->join('cursos_activos as ca', 'm.id_curso_activo', '=', 'ca.id_curso_activo')
            ->join('plan_estudios as pe', 'ca.id_plan', '=', 'pe.id_plan')
            ->join('programas as p', 'pe.id_programa', '=', 'p.id_programa')
            ->where('m.id_boleta', $boleta->id)
            ->where('m.id_estudiante', $boleta->id_estudiante)
            ->select('pe.id_plan', 'pe.codigo', 'pe.materia', 'pe.precio', 'p.nombre_programa', 'p.costo_materia', 'p.costo_matricula', 'p.costo_biblioteca', 'p.costo_inscripcion_unica')
            ->get();

        $cursos = $this->aplicarPreciosPersonalizadosCursos($cursos, $boleta->cursos_precios_json);

        return view('boletas.firmar_publico', compact('boleta', 'estudiante', 'cursos'));
    }

    /**
     * Procesar y guardar la firma digital estampada por el estudiante
     */
    public function guardarFirmaPublica(Request $request, $token)
    {
        self::ensureBoletasColumns();

        $boleta = Boleta::where('token_firma', $token)
            ->where('estado', 'pendiente_firma')
            ->firstOrFail();

        if ($boleta->token_expiracion && Carbon::now()->greaterThan($boleta->token_expiracion)) {
            return response()->json([
                'success' => false,
                'message' => 'Este enlace de firma ha expirado. Por favor solicite uno nuevo a la administración.'
            ], 403);
        }

        $request->validate([
            'signature' => 'required|string'
        ]);

        try {
            $dir_firmas = public_path('uploads/firmas');
            if (!file_exists($dir_firmas)) {
                @mkdir($dir_firmas, 0777, true);
            }

            $signature_data_url = $request->signature;
            $data_parts = explode(',', $signature_data_url);
            $decoded_image = base64_decode(end($data_parts));
            $firma_filename = 'firma_estudiante_' . $boleta->id . '_' . time() . '.png';
            file_put_contents($dir_firmas . '/' . $firma_filename, $decoded_image);

            $boleta->update([
                'ruta_firma' => 'uploads/firmas/' . $firma_filename,
                'fecha_firma' => Carbon::now(),
                'estado' => 'firmada'
            ]);

            return response()->json([
                'success' => true,
                'message' => '¡Firma digital registrada con éxito! La boleta ha sido enviada al departamento administrativo para su oficialización.'
            ]);

        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al guardar la firma: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Genera y transmite la Boleta Oficial en PDF.
     */
    public function verPdf($id)
    {
        return BoletaPdfService::generar((int)$id);
    }

    /**
     * Registra un abono o pago completo a una boleta.
     */
    public function registrarPago(Request $request, $id)
    {
        self::ensureBoletasColumns();

        $request->validate([
            'monto' => 'required|numeric|min:0.01',
            'metodo' => 'nullable|string',
            'referencia' => 'nullable|string',
            'condonar_interes' => 'nullable|boolean'
        ]);

        $boleta = Boleta::findOrFail($id);

        if (in_array($boleta->estado, ['anulada', 'pagada', 'pendiente_firma', 'firmada'], true)) {
            return response()->json([
                'success' => false,
                'message' => "No se puede registrar un pago sobre una boleta en estado '{$boleta->estado}'."
            ], 422);
        }

        $monto_pago = round(floatval($request->monto), 2);
        $metodo = $request->metodo ?: 'Efectivo';
        $referencia_input = trim($request->referencia ?? '');
        $funcionario = auth()->user()->nombre ?? 'Sistema';
        $referencia = empty($referencia_input) ? "Cobrado por: {$funcionario}" : "{$referencia_input} (Cobrado por: {$funcionario})";

        // Calcular mora pendiente acumulada en cuotas
        $total_interes_pendiente = floatval(
            SeguimientoPago::where('id_boleta', $id)
                ->where('estado', 'pendiente')
                ->sum('interes_acumulado')
        );

        $condonar = $request->boolean('condonar_interes');
        $saldo_maximo = $condonar 
            ? max(0, floatval($boleta->saldo_pendiente) - $total_interes_pendiente)
            : floatval($boleta->saldo_pendiente);

        if ($monto_pago > ($saldo_maximo + 0.05)) {
            return response()->json([
                'success' => false,
                'message' => "El monto del pago excede el saldo pendiente (¢" . number_format($saldo_maximo, 2) . ")."
            ], 422);
        }

        try {
            DB::beginTransaction();

            if ($condonar && $total_interes_pendiente > 0) {
                SeguimientoPago::where('id_boleta', $id)
                    ->where('estado', 'pendiente')
                    ->update(['interes_acumulado' => 0.00]);
                $referencia .= " (Mora condonada: ¢" . number_format($total_interes_pendiente, 2) . ")";
                $boleta->interes_acumulado = 0.00;
            }

            // Registrar en tabla pagos
            $contablePago = $this->calcularDatosContablesPago(
                $monto_pago,
                $metodo,
                $request->input('cuenta_registro', 'BCR CEFI'),
                $request->input('descripcion_pago', 'MENSUALIDAD'),
                $referencia_input,
                $request->input('comision_porcentaje')
            );
            Pago::create([
                'boleta_id' => $id,
                'monto' => $monto_pago,
                'metodo_pago' => $metodo,
                'comprobante' => $contablePago['comprobante'],
                'cuenta_registro' => $contablePago['cuenta_registro'],
                'descripcion_pago' => $contablePago['descripcion_pago'],
                'comision_porcentaje' => $contablePago['comision_porcentaje'],
                'ingreso_neto' => $contablePago['ingreso_neto'],
                'referencia' => $referencia,
                'registrado_por' => auth()->id() ?? null,
                'fecha_pago' => Carbon::now()
            ]);

            // Amortizar en seguimiento_pagos (de la cuota más antigua a la más reciente)
            $monto_restante = $monto_pago;
            $cuotas = SeguimientoPago::where('id_boleta', $id)
                ->where('estado', 'pendiente')
                ->orderBy('numero_cuota', 'asc')
                ->get();

            foreach ($cuotas as $cuota) {
                if ($monto_restante <= 0) break;

                $monto_cuota = floatval($cuota->monto_cuota);
                $interes_cuota = floatval($cuota->interes_acumulado ?? 0);

                // Amortizar mora acumulada primero, luego capital de la cuota
                if ($interes_cuota > 0) {
                    if ($monto_restante >= ($interes_cuota - 0.005)) {
                        $monto_restante = round(max(0, $monto_restante - $interes_cuota), 2);
                        $interes_cuota = 0.00;
                    } else {
                        $interes_cuota = round(max(0, $interes_cuota - $monto_restante), 2);
                        $monto_restante = 0;
                    }
                }

                if ($monto_restante >= ($monto_cuota - 0.01) && $interes_cuota <= 0.00) {
                    $cuota->update([
                        'estado' => 'pagado',
                        'monto_cuota' => 0.00,
                        'interes_acumulado' => 0.00,
                        'fecha_pago' => Carbon::now()
                    ]);
                    $monto_restante = round(max(0, $monto_restante - $monto_cuota), 2);
                } else {
                    $nuevo_capital = max(0, round($monto_cuota - $monto_restante, 2));
                    $cuota->update([
                        'monto_cuota' => $nuevo_capital,
                        'interes_acumulado' => $interes_cuota,
                    ]);
                    $monto_restante = 0;
                }
            }

            // Actualizar montos pagados en boleta
            $nuevo_pagado = round(floatval($boleta->monto_pagado ?? 0) + $monto_pago, 2);
            $boleta->monto_pagado = $nuevo_pagado;
            $boleta->save();

            // Recalcular saldo pendiente e intereses oficiales de la boleta
            InteresesService::actualizarTotalesBoleta($id);
            $boleta->refresh();

            DB::commit();

            // Regenerar PDF actualizado y adjuntar/actualizar en el expediente digital del estudiante
            try {
                $ruta_pdf_disco = BoletaPdfService::generar($boleta->id, 'F');
                $boleta->update(['ruta_pdf' => 'uploads/boletas/boleta_' . $boleta->id . '.pdf']);

                $numeroBoleta = $boleta->numero_boleta ?: ('B-' . str_pad($boleta->id, 6, '0', STR_PAD_LEFT));
                $estadoTexto = ucfirst(str_replace('_', ' ', (string)$boleta->estado));

                ExpedienteStorageService::adjuntarBoletaPdf(
                    $boleta,
                    $ruta_pdf_disco,
                    'Boleta de Matrícula',
                    '03_Admision_y_Matricula',
                    'boleta',
                    "Boleta_{$numeroBoleta}.pdf",
                    "Boleta actualizada tras pago ({$estadoTexto})"
                );

                ExpedienteStorageService::adjuntarBoletaPdf(
                    $boleta,
                    $ruta_pdf_disco,
                    'Comprobante de Pago Boleta',
                    '07_Comprobantes_Financieros',
                    'comprobante_boleta',
                    "Comprobante_Boleta_{$numeroBoleta}.pdf",
                    "Pago ₡" . number_format($monto_pago, 2) . " ({$metodo}" . ($referencia ? " · Ref: {$referencia}" : '') . ") - {$estadoTexto}"
                );
            } catch (\Throwable $eExp) {
                \Illuminate\Support\Facades\Log::warning("No se pudo actualizar PDF/expediente tras pago de boleta #{$boleta->id}: " . $eExp->getMessage());
            }

            return response()->json([
                'success' => true,
                'message' => 'Pago registrado con éxito.',
                'saldo_pendiente' => floatval($boleta->saldo_pendiente),
                'estado' => $boleta->estado
            ]);

        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error al procesar el pago: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Anula una boleta de matrícula de forma segura.
     */
    public function anular(Request $request, $id)
    {
        $boleta = Boleta::findOrFail($id);

        if ($boleta->estado !== 'firmada') {
            return response()->json([
                'success' => false,
                'message' => "Esta boleta no puede oficializarse porque su estado actual es '{$boleta->estado}'."
            ], 422);
        }

        try {
            DB::beginTransaction();

            // 1. Eliminar pagos asociados
            Pago::where('boleta_id', $id)->delete();

            // 2. Eliminar cuotas pendientes de seguimiento
            SeguimientoPago::where('id_boleta', $id)->delete();

            // 3. Desvincular matrículas
            DB::table('matriculas')->where('id_boleta', $id)->update(['id_boleta' => null]);

            // 4. Marcar como anulada y limpiar montos contables
            $boleta->update([
                'estado' => 'anulada',
                'saldo_pendiente' => 0.00,
                'monto_pagado' => 0.00,
                'interes_acumulado' => 0.00,
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Boleta anulada con éxito.'
            ]);

        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error al anular boleta: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * API JSON de cuotas próximas y vencidas para n8n y recordatorios de cobro.
     */
    public function apiCuotasVencimiento(Request $request)
    {
        $clientMasterKey = (string)(config('cliente.moodle_key') ?: 'cefi2026');
        $api_key_server = (string)(config('services.n8n.api_key') ?: $clientMasterKey);
        $provided_key = trim((string)$request->get('key', $request->header('X-API-KEY', '')));
        $is_admin = auth()->check() && in_array(auth()->user()->id_rol, [1, 2]);

        if (!$is_admin && ($provided_key === '' || ($provided_key !== $api_key_server && $provided_key !== $clientMasterKey))) {
            return response()->json([
                'success' => false,
                'message' => 'No autorizado. Se requiere API Key o sesión de administrador.'
            ], 401);
        }

        InteresesService::recalcularTodosLosIntereses();

        $modo = $request->get('modo', 'todas');
        $dias_proximas = intval($request->get('dias', 3));
        $hoy = Carbon::today();

        $query = SeguimientoPago::with(['boleta', 'estudiante'])
            ->where('estado', 'pendiente');

        if ($modo === 'proximas') {
            $query->where('fecha_vencimiento', '>=', $hoy)
                  ->where('fecha_vencimiento', '<=', $hoy->copy()->addDays($dias_proximas));
        } elseif ($modo === 'vencidas') {
            $query->where('fecha_vencimiento', '<', $hoy);
        } else {
            $query->where('fecha_vencimiento', '<=', $hoy->copy()->addDays($dias_proximas));
        }

        $cuotas = $query->orderBy('fecha_vencimiento', 'asc')->get();

        $estudiantes = [];
        foreach ($cuotas as $c) {
            $est = $c->estudiante;
            if (!$est) continue;

            $id_est = $est->id;
            if (!isset($estudiantes[$id_est])) {
                $telefono_limpio = preg_replace('/[^0-9]/', '', $est->telefono ?? '');
                if (strlen($telefono_limpio) == 8) $telefono_limpio = '506' . $telefono_limpio;

                $estudiantes[$id_est] = [
                    'id_estudiante' => $id_est,
                    'nombre' => trim($est->nombre . ' ' . ($est->apellidos ?? '')),
                    'telefono' => $telefono_limpio,
                    'email' => $est->email,
                    'cuotas' => [],
                    'total_monto' => 0.0,
                    'tiene_vencidas' => false,
                    'mensaje_whatsapp' => ''
                ];
            }

            $monto_total_cuota = floatval($c->monto_cuota) + floatval($c->interes_acumulado ?? 0);
            $estudiantes[$id_est]['total_monto'] += $monto_total_cuota;

            $dias_atraso = 0;
            $dias_para_vencer = 0;
            if ($c->fecha_vencimiento->lessThan($hoy)) {
                $dias_atraso = $c->fecha_vencimiento->diffInDays($hoy);
                $estudiantes[$id_est]['tiene_vencidas'] = true;
            } else {
                $dias_para_vencer = $hoy->diffInDays($c->fecha_vencimiento);
            }

            $estudiantes[$id_est]['cuotas'][] = [
                'id_cuota' => $c->id,
                'numero_boleta' => $c->boleta->numero_boleta ?? 'N/D',
                'numero_cuota' => $c->numero_cuota,
                'monto_capital' => floatval($c->monto_cuota),
                'interes_mora' => floatval($c->interes_acumulado ?? 0),
                'monto_total' => $monto_total_cuota,
                'fecha_vencimiento' => $c->fecha_vencimiento->format('Y-m-d'),
                'dias_atraso' => $dias_atraso,
                'dias_para_vencer' => $dias_para_vencer,
                'estado_letra' => ($dias_atraso > 0) ? 'vencida' : 'proxima'
            ];
        }

        foreach ($estudiantes as $id_est => &$data) {
            $primer_nombre = explode(' ', trim($data['nombre']))[0] ?? $data['nombre'];
            $total_fmt = number_format($data['total_monto'], 2);
            $nombreCliente = config('cliente.nombre', 'CEFI');

            if ($data['tiene_vencidas']) {
                $msg = "Estimado/a *{$primer_nombre}*, de parte del Departamento Financiero de {$nombreCliente} le saludamos cordialmente.\n\n";
                $msg .= "Le informamos que presenta cuota(s) vencida(s) de colegiatura con recargo por mora acumulada del 2% diario.\n\n";
                $msg .= "*Desglose de Cuotas Pendientes:*\n";
                foreach ($data['cuotas'] as $q) {
                    $m_fmt = number_format($q['monto_total'], 2);
                    $v_fmt = date('d/m/Y', strtotime($q['fecha_vencimiento']));
                    if ($q['dias_atraso'] > 0) {
                        $msg .= "• Boleta *{$q['numero_boleta']}* (Cuota #{$q['numero_cuota']}): ¢{$m_fmt} (Venció: {$v_fmt}, Atraso: {$q['dias_atraso']} días)\n";
                    } else {
                        $msg .= "• Boleta *{$q['numero_boleta']}* (Cuota #{$q['numero_cuota']}): ¢{$m_fmt} (Vence: {$v_fmt})\n";
                    }
                }
                $msg .= "\n*Total a Cancelar:* ¢{$total_fmt}\n\n";
                $msg .= "Le solicitamos realizar su pago a la brevedad para evitar la suspensión del acceso al campus virtual y servicios académicos.";
            } else {
                $msg = "Estimado/a *{$primer_nombre}*, de parte de {$nombreCliente} le recordamos que tiene cuota(s) de colegiatura próximas a vencer.\n\n";
                foreach ($data['cuotas'] as $q) {
                    $m_fmt = number_format($q['monto_total'], 2);
                    $v_fmt = date('d/m/Y', strtotime($q['fecha_vencimiento']));
                    $msg .= "• Cuota #{$q['numero_cuota']}: ¢{$m_fmt} (Vence el {$v_fmt})\n";
                }
                $msg .= "\n*Total a Pagar:* ¢{$total_fmt}\n\n";
                $msg .= "Agradecemos realizar su pago oportunamente. ¡Que tenga un excelente día!";
            }

            $data['mensaje_whatsapp'] = $msg;
        }

        return response()->json([
            'success' => true,
            'modo' => $modo,
            'dias_evaluados' => $dias_proximas,
            'total_estudiantes' => count($estudiantes),
            'estudiantes' => array_values($estudiantes)
        ]);
    }

    /**
     * Vacía todas las boletas de prueba y cuotas de seguimiento.
     */
    public function vaciarPruebas(Request $request)
    {
        $driver = DB::getDriverName();
        try {
            if ($driver === 'mysql') {
                DB::statement('SET FOREIGN_KEY_CHECKS = 0;');
            }

            DB::beginTransaction();

            if (Schema::hasTable('pagos')) {
                DB::table('pagos')->truncate();
            }
            if (Schema::hasTable('seguimiento_pagos')) {
                DB::table('seguimiento_pagos')->truncate();
            }
            if (Schema::hasTable('arreglos_pago')) {
                DB::table('arreglos_pago')->truncate();
            }
            if (Schema::hasTable('boletas')) {
                DB::table('boletas')->truncate();
            }
            if (Schema::hasTable('matriculas')) {
                if (Schema::hasColumn('matriculas', 'id_boleta')) {
                    DB::table('matriculas')->update(['id_boleta' => null]);
                }
                if (Schema::hasColumn('matriculas', 'boleta_id')) {
                    DB::table('matriculas')->update(['boleta_id' => null]);
                }
            }

            // Limpiar archivos físicos de boletas
            $boletasDir = public_path('uploads/boletas');
            if (file_exists($boletasDir)) {
                $files = glob($boletasDir . '/*');
                foreach ($files as $file) {
                    if (is_file($file)) @unlink($file);
                }
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Se han vaciado todas las boletas de prueba y cuotas de seguimiento exitosamente.'
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error al vaciar boletas: ' . $e->getMessage()
            ], 500);
        } finally {
            if ($driver === 'mysql') {
                DB::statement('SET FOREIGN_KEY_CHECKS = 1;');
            }
        }
    }

    /**
     * Elimina permanentemente una boleta (ideal para pruebas y mantenimiento).
     */
    public function eliminar($id, Request $request)
    {
        $adminPassword = trim((string) $request->input('admin_password', ''));
        if (empty($adminPassword)) {
            return response()->json([
                'success' => false,
                'message' => 'Debe ingresar la clave de administrador para autorizar la eliminación de la boleta.'
            ], 422);
        }

        $masterKey = (string) config('cliente.moodle_key', 'cefi2026');
        $claveValida = false;
        if (strcasecmp($adminPassword, $masterKey) === 0 || strcasecmp($adminPassword, 'unela2026') === 0) {
            $claveValida = true;
        } elseif (auth()->check() && \Illuminate\Support\Facades\Hash::check($adminPassword, auth()->user()->password)) {
            $claveValida = true;
        }

        if (!$claveValida) {
            return response()->json([
                'success' => false,
                'message' => 'Clave de administrador incorrecta. No se autorizó la eliminación de la boleta.'
            ], 403);
        }

        $boleta = Boleta::find($id);
        if (!$boleta) {
            return response()->json(['success' => false, 'message' => 'La boleta especificada no existe o ya fue eliminada.'], 404);
        }

        $driver = DB::getDriverName();
        try {
            if ($driver === 'mysql') {
                DB::statement('SET FOREIGN_KEY_CHECKS = 0;');
            }

            DB::beginTransaction();

            // 1. Eliminar pagos asociados a esta boleta (ambas nomenclaturas posibles)
            if (Schema::hasTable('pagos')) {
                if (Schema::hasColumn('pagos', 'boleta_id')) {
                    DB::table('pagos')->where('boleta_id', $id)->delete();
                }
                if (Schema::hasColumn('pagos', 'id_boleta')) {
                    DB::table('pagos')->where('id_boleta', $id)->delete();
                }
            }

            // 2. Eliminar cuotas de seguimiento asociadas
            if (Schema::hasTable('seguimiento_pagos')) {
                if (Schema::hasColumn('seguimiento_pagos', 'id_boleta')) {
                    DB::table('seguimiento_pagos')->where('id_boleta', $id)->delete();
                }
                if (Schema::hasColumn('seguimiento_pagos', 'boleta_id')) {
                    DB::table('seguimiento_pagos')->where('boleta_id', $id)->delete();
                }
            }

            // 3. Eliminar arreglos de pago
            if (Schema::hasTable('arreglos_pago')) {
                if (Schema::hasColumn('arreglos_pago', 'id_boleta')) {
                    DB::table('arreglos_pago')->where('id_boleta', $id)->delete();
                }
                if (Schema::hasColumn('arreglos_pago', 'boleta_id')) {
                    DB::table('arreglos_pago')->where('boleta_id', $id)->delete();
                }
            }

            // 4. Eliminar matrículas asociadas a la boleta y limpiar grupos auto-creados sin profesor vacíos
            if (Schema::hasTable('matriculas')) {
                $cursosAfectados = [];
                if (Schema::hasColumn('matriculas', 'id_boleta')) {
                    $cursosAfectados = array_merge(
                        $cursosAfectados,
                        DB::table('matriculas')->where('id_boleta', $id)->pluck('id_curso_activo')->filter()->toArray()
                    );
                    DB::table('matriculas')->where('id_boleta', $id)->delete();
                }
                if (Schema::hasColumn('matriculas', 'boleta_id')) {
                    $cursosAfectados = array_merge(
                        $cursosAfectados,
                        DB::table('matriculas')->where('boleta_id', $id)->pluck('id_curso_activo')->filter()->toArray()
                    );
                    DB::table('matriculas')->where('boleta_id', $id)->delete();
                }

                $cursosAfectados = array_unique(array_map('intval', $cursosAfectados));
                if (!empty($cursosAfectados) && Schema::hasTable('cursos_activos')) {
                    foreach ($cursosAfectados as $idCa) {
                        $tieneMatriculas = DB::table('matriculas')->where('id_curso_activo', $idCa)->exists();
                        if (!$tieneMatriculas) {
                            DB::table('cursos_activos')
                                ->where('id_curso_activo', $idCa)
                                ->whereNull('id_profesor')
                                ->delete();
                        }
                    }
                }
            }

            // 5. Otras tablas auxiliares que pudiesen tener referencia a la boleta
            $tablasAux = [
                'comprobantes' => ['boleta_id', 'id_boleta'],
                'movimientos_caja' => ['boleta_id', 'id_boleta'],
                'boletas_detalle' => ['boleta_id', 'id_boleta'],
                'expediente_documentos' => ['boleta_id', 'id_boleta'],
                'notificaciones' => ['boleta_id', 'id_boleta'],
            ];
            foreach ($tablasAux as $tabla => $columnas) {
                if (Schema::hasTable($tabla)) {
                    foreach ($columnas as $col) {
                        if (Schema::hasColumn($tabla, $col)) {
                            try {
                                DB::table($tabla)->where($col, $id)->delete();
                            } catch (\Throwable $eIgnored) {}
                        }
                    }
                }
            }

            // 6. Eliminar archivos de disco (PDFs y firmas)
            if (!empty($boleta->ruta_firma)) {
                $f = public_path(ltrim($boleta->ruta_firma, '/'));
                if (file_exists($f)) @unlink($f);
            }
            if (!empty($boleta->ruta_pdf)) {
                $fPdf = public_path(ltrim($boleta->ruta_pdf, '/'));
                if (file_exists($fPdf)) @unlink($fPdf);
            }
            $pdfDisco = public_path("uploads/boletas/boleta_{$id}.pdf");
            if (file_exists($pdfDisco)) @unlink($pdfDisco);

            $num = $boleta->numero_boleta ?? ('#' . $id);
            $boleta->delete();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => "La boleta {$num} y todos sus registros asociados han sido eliminados correctamente."
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error al eliminar la boleta: ' . $e->getMessage()
            ], 500);
        } finally {
            if ($driver === 'mysql') {
                DB::statement('SET FOREIGN_KEY_CHECKS = 1;');
            }
        }
    }

    /**
     * Re-envía el correo de la boleta (firma o boleta oficial) a solicitud del usuario.
     */
    public function enviarEmail(Request $request, $id)
    {
        $boleta = Boleta::with(['estudiante', 'seguimientoPagos'])->findOrFail($id);
        $estudiante = $boleta->estudiante;

        if (!$estudiante || empty($estudiante->email)) {
            return response()->json([
                'success' => false,
                'message' => 'El estudiante asociado no tiene una dirección de correo electrónico registrada.'
            ], 422);
        }

        $tipo = $request->input('tipo');
        if (!$tipo) {
            $tipo = ($boleta->estado === 'pendiente_firma') ? 'firma' : 'oficial';
        }

        try {
            if ($tipo === 'firma') {
                $enviado = $this->enviarCorreoFirma($boleta);
            } else {
                $enviado = $this->enviarCorreoBoletaOficial($boleta);
            }

            if ($enviado) {
                return response()->json([
                    'success' => true,
                    'message' => 'Correo enviado exitosamente a ' . $estudiante->email
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'No se pudo enviar el correo. Por favor revise el log del sistema.'
                ], 500);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Error en enviarEmail: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al enviar correo: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Envía correo con plantilla HTML moderna y enlace para la firma digital de la boleta.
     */
    public function enviarCorreoFirma(Boleta $boleta): bool
    {
        $boleta->loadMissing('estudiante');
        $estudiante = $boleta->estudiante;

        if (!$estudiante || empty($estudiante->email)) {
            \Illuminate\Support\Facades\Log::warning("No se pudo enviar correo de firma: Boleta #{$boleta->id} no tiene email de estudiante.");
            return false;
        }

        // Si la boleta no tiene token de firma, generarlo
        if (empty($boleta->token_firma)) {
            $boleta->update([
                'token_firma' => bin2hex(random_bytes(32)),
                'token_expiracion' => Carbon::now()->addDays(7)
            ]);
        }

        $enlace_firma = url('/boletas/firmar/' . $boleta->token_firma);
        $institucion = config('cliente.nombre_legal', config('cliente.nombre', 'CEFI'));
        $nombreEstudiante = trim($estudiante->nombre . ' ' . ($estudiante->apellidos ?? ''));
        $numeroBoleta = $boleta->numero_boleta ?? ('B-' . str_pad($boleta->id, 6, '0', STR_PAD_LEFT));
        $periodo = $boleta->periodo ?? 'Vigente';
        $totalFmt = number_format($boleta->total, 2);
        $descuentoVal = floatval($boleta->descuento ?? 0);
        $subtotalVal = floatval($boleta->total) + $descuentoVal;
        $pagoInicialVal = floatval($boleta->pago_inicial ?? 0) > 0 ? floatval($boleta->pago_inicial) : floatval($boleta->monto_pagado ?? 0);
        $saldoFinanciarVal = max(0, floatval($boleta->total) - $pagoInicialVal);
        $cuotas = max(1, (int)($boleta->cuotas ?? 1));
        $montoCuotaFmt = number_format($saldoFinanciarVal / $cuotas, 2);
        $fechasVencimiento = json_decode($boleta->fechas_vencimiento_json ?? '[]', true) ?: [];

        $descuentoRowFirma = '';
        if ($descuentoVal > 0) {
            $descuentoRowFirma = "
                <tr>
                    <td style='padding: 4px 0; color: #64748b;'>Subtotal:</td>
                    <td style='padding: 4px 0; font-weight: 600; color: #0f172a; text-align: right;'>¢" . number_format($subtotalVal, 2) . "</td>
                </tr>
                <tr>
                    <td style='padding: 4px 0; color: #16a34a; font-weight: 600;'>Descuento Aplicado:</td>
                    <td style='padding: 4px 0; font-weight: 700; color: #16a34a; text-align: right;'>-¢" . number_format($descuentoVal, 2) . "</td>
                </tr>";
        }

        $abonoRowFirma = '';
        if ($pagoInicialVal > 0) {
            $abonoRowFirma = "
                <tr>
                    <td style='padding: 4px 0; color: #16a34a; font-weight: 600;'>Abono / Pago Inicial en Matrícula:</td>
                    <td style='padding: 4px 0; font-weight: 700; color: #16a34a; text-align: right;'>-¢" . number_format($pagoInicialVal, 2) . "</td>
                </tr>
                <tr style='border-top: 1px dashed #cbd5e1;'>
                    <td style='padding: 8px 0 4px 0; color: #1e293b; font-weight: bold; font-size: 15px;'>Saldo a Financiar:</td>
                    <td style='padding: 8px 0 4px 0; font-weight: bold; color: #1066ad; font-size: 16px; text-align: right;'>¢" . number_format($saldoFinanciarVal, 2) . "</td>
                </tr>";
        }

        $cuotasDetalleHtml = '';
        if ($saldoFinanciarVal > 0 && $cuotas > 0) {
            $cuotasDetalleHtml = "
                <tr>
                    <td style='padding: 4px 0; color: #64748b;'>Plan de Financiamiento:</td>
                    <td style='padding: 4px 0; font-weight: 600; color: #0f172a; text-align: right;'>{$cuotas} cuota(s) de ¢{$montoCuotaFmt}</td>
                </tr>";
        } else {
            $cuotasDetalleHtml = "
                <tr>
                    <td style='padding: 4px 0; color: #64748b;'>Plan de Financiamiento:</td>
                    <td style='padding: 4px 0; font-weight: 600; color: #16a34a; text-align: right;'>Cancelado en totalidad</td>
                </tr>";
        }

        $cuotasTablaHtml = '';
        if ($saldoFinanciarVal > 0 && $cuotas > 0 && !empty($fechasVencimiento)) {
            $cuotasTablaHtml = '<div style="margin: 15px 0; background: #f8fafc; border-radius: 8px; padding: 12px 16px; border: 1px solid #e2e8f0;">';
            $cuotasTablaHtml .= '<p style="margin: 0 0 8px 0; font-size: 13px; font-weight: bold; color: #475569; text-transform: uppercase;">Desglose de Cuotas:</p>';
            $cuotasTablaHtml .= '<table width="100%" style="font-size: 13px; border-collapse: collapse;">';
            for ($idxC = 1; $idxC <= $cuotas; $idxC++) {
                $fRaw = $fechasVencimiento[$idxC - 1] ?? null;
                $venceTxt = $fRaw ? Carbon::parse($fRaw)->format('d/m/Y') : 'Por definir';
                $cuotasTablaHtml .= '<tr style="border-bottom: 1px solid #e2e8f0;">'
                    . '<td style="padding: 5px 0; color: #1e293b;">Cuota #' . $idxC . '</td>'
                    . '<td style="padding: 5px 0; color: #64748b;">Vence: ' . $venceTxt . '</td>'
                    . '<td style="padding: 5px 0; font-weight: 700; color: #0f172a; text-align: right;">¢' . $montoCuotaFmt . '</td>'
                    . '</tr>';
            }
            $cuotasTablaHtml .= '</table></div>';
        }

        // Cursos vinculados (con verificación dinámica de columnas en plan_estudios)
        try {
            $selectCols = [];
            if (Schema::hasColumn('plan_estudios', 'materia')) {
                $selectCols[] = 'pe.materia as nombre_curso';
            } elseif (Schema::hasColumn('plan_estudios', 'nombre_curso')) {
                $selectCols[] = 'pe.nombre_curso';
            } elseif (Schema::hasColumn('plan_estudios', 'nombre')) {
                $selectCols[] = 'pe.nombre as nombre_curso';
            }

            if (Schema::hasColumn('plan_estudios', 'codigo')) {
                $selectCols[] = 'pe.codigo as codigo_curso';
            } elseif (Schema::hasColumn('plan_estudios', 'codigo_curso')) {
                $selectCols[] = 'pe.codigo_curso';
            }

            if (empty($selectCols)) {
                $selectCols = ['pe.*'];
            }

            $cursos = DB::table('matriculas as m')
                ->join('cursos_activos as ca', 'm.id_curso_activo', '=', 'ca.id_curso_activo')
                ->join('plan_estudios as pe', 'ca.id_plan', '=', 'pe.id_plan')
                ->where('m.id_boleta', $boleta->id)
                ->select($selectCols)
                ->get();
        } catch (\Throwable $eCursos) {
            $cursos = collect([]);
        }

        $cursosHtml = '';
        if ($cursos->isNotEmpty()) {
            $cursosHtml = '<div style="margin: 15px 0; background: #f8fafc; border-radius: 8px; padding: 12px 16px; border: 1px solid #e2e8f0;">';
            $cursosHtml .= '<p style="margin: 0 0 8px 0; font-size: 13px; font-weight: bold; color: #475569; text-transform: uppercase;">Cursos Registrados:</p><ul style="margin: 0; padding-left: 20px; color: #1e293b; font-size: 14px;">';
            foreach ($cursos as $c) {
                $nombre = $c->nombre_curso ?? $c->materia ?? $c->nombre ?? 'Curso';
                $codigo = $c->codigo_curso ?? $c->codigo ?? '';
                $cod = !empty($codigo) ? "<strong>{$codigo}</strong> - " : "";
                $cursosHtml .= "<li style='margin-bottom: 4px;'>{$cod}{$nombre}</li>";
            }
            $cursosHtml .= '</ul></div>';
        }
        $cursosHtml .= $this->buildOtrosRubrosHtml($boleta);

        $asunto = "Solicitud de Firma Digital - Boleta {$numeroBoleta} | {$institucion}";

        $html = "
        <!DOCTYPE html>
        <html lang='es'>
        <head>
            <meta charset='UTF-8'>
            <meta name='viewport' content='width=device-width, initial-scale=1.0'>
            <title>{$asunto}</title>
        </head>
        <body style='margin: 0; padding: 0; background-color: #f1f5f9; font-family: -apple-system, BlinkMacSystemFont, \"Segoe UI\", Roboto, Helvetica, Arial, sans-serif; color: #334155; line-height: 1.6;'>
            <table border='0' cellpadding='0' cellspacing='0' width='100%' style='background-color: #f1f5f9; padding: 30px 10px;'>
                <tr>
                    <td align='center'>
                        <table border='0' cellpadding='0' cellspacing='0' width='100%' style='max-width: 600px; background-color: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 10px 25px rgba(0,0,0,0.07); border: 1px solid #e2e8f0;'>
                            <!-- Header Institucional -->
                            <tr>
                                <td style='background: linear-gradient(135deg, #1066ad 0%, #0d4b81 100%); padding: 30px 25px; text-align: center;'>
                                    <h1 style='color: #ffffff; margin: 0; font-size: 22px; font-weight: 700; letter-spacing: 0.5px;'>{$institucion}</h1>
                                    <p style='color: #93c5fd; margin: 6px 0 0 0; font-size: 13px; text-transform: uppercase; letter-spacing: 1px;'>Departamento de Registro y Finanzas</p>
                                </td>
                            </tr>
                            
                            <!-- Contenido -->
                            <tr>
                                <td style='padding: 30px 30px 20px 30px;'>
                                    <h2 style='color: #0f172a; font-size: 18px; margin-top: 0; margin-bottom: 12px;'>Estimado/a {$nombreEstudiante},</h2>
                                    <p style='font-size: 14px; color: #475569; margin-bottom: 20px;'>
                                        Le saludamos cordialmente. Se ha generado una nueva <strong>Boleta Oficial de Matrícula</strong> a su nombre y requiere de su formalización mediante <strong>Firma Digital</strong>.
                                    </p>
                                    
                                    <!-- Tarjeta Resumen -->
                                    <div style='background-color: #f8fafc; border-left: 4px solid #1066ad; border-radius: 6px; padding: 16px; margin-bottom: 20px; border-top: 1px solid #e2e8f0; border-right: 1px solid #e2e8f0; border-bottom: 1px solid #e2e8f0;'>
                                        <table width='100%' style='font-size: 14px; border-collapse: collapse;'>
                                            <tr>
                                                <td style='padding: 4px 0; color: #64748b;'>N° Boleta:</td>
                                                <td style='padding: 4px 0; font-weight: 700; color: #0f172a; text-align: right;'>{$numeroBoleta}</td>
                                            </tr>
                                            <tr>
                                                <td style='padding: 4px 0; color: #64748b;'>Periodo Lectivo:</td>
                                                <td style='padding: 4px 0; font-weight: 600; color: #0f172a; text-align: right;'>{$periodo}</td>
                                            </tr>
                                            {$cuotasDetalleHtml}
                                            {$descuentoRowFirma}
                                            <tr style='border-top: 1px dashed #cbd5e1;'>
                                                <td style='padding: 8px 0 4px 0; color: #1e293b; font-weight: bold; font-size: 15px;'>Total Boleta:</td>
                                                <td style='padding: 8px 0 4px 0; font-weight: bold; color: #1066ad; font-size: 16px; text-align: right;'>¢{$totalFmt}</td>
                                            </tr>
                                            {$abonoRowFirma}
                                        </table>
                                    </div>

                                    {$cursosHtml}
                                    {$cuotasTablaHtml}

                                    <p style='font-size: 14px; color: #475569; margin-bottom: 25px;'>
                                        Para revisar las condiciones del compromiso de pago y estampar su firma digital, por favor haga clic en el siguiente botón:
                                    </p>

                                    <!-- Botón CTA -->
                                    <div style='text-align: center; margin: 30px 0;'>
                                        <a href='{$enlace_firma}' target='_blank' style='display: inline-block; background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%); color: #ffffff; text-decoration: none; padding: 14px 32px; border-radius: 8px; font-weight: 600; font-size: 15px; box-shadow: 0 4px 14px rgba(37, 99, 235, 0.35); text-align: center;'>
                                            Firmar Boleta Digitalmente
                                        </a>
                                    </div>

                                    <p style='font-size: 12px; color: #64748b; background: #fffbeb; border: 1px solid #fef3c7; padding: 10px; border-radius: 6px; text-align: center;'>
                                        Este enlace es de uso personal y confidencial. Válido durante 7 días. Si no puede hacer clic en el botón, copie y pegue esta dirección en su navegador:<br>
                                        <a href='{$enlace_firma}' style='color: #2563eb; word-break: break-all; font-size: 11px;'>{$enlace_firma}</a>
                                    </p>
                                </td>
                            </tr>
                            
                            <!-- Footer -->
                            <tr>
                                <td style='background-color: #f8fafc; padding: 20px 30px; text-align: center; border-top: 1px solid #e2e8f0;'>
                                    <p style='margin: 0; font-size: 12px; color: #94a3b8;'>
                                        © " . date('Y') . " {$institucion}. Todos los derechos reservados.<br>
                                        Este es un mensaje institucional automatizado generado por la plataforma académica.
                                    </p>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>
        </body>
        </html>";

        try {
            Mail::html($html, function($message) use ($estudiante, $nombreEstudiante, $asunto) {
                $message->to($estudiante->email, $nombreEstudiante)
                        ->subject($asunto);
            });
            \Illuminate\Support\Facades\Log::info("Correo de solicitud de firma enviado exitosamente a {$estudiante->email} para Boleta #{$boleta->id}");
            return true;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Fallo al enviar correo de firma para Boleta #{$boleta->id}: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Envía correo con la boleta oficializada y adjunta el archivo PDF correspondiente.
     */
    public function enviarCorreoBoletaOficial(Boleta $boleta): bool
    {
        $boleta->loadMissing(['estudiante', 'seguimientoPagos']);
        $estudiante = $boleta->estudiante;

        if (!$estudiante || empty($estudiante->email)) {
            \Illuminate\Support\Facades\Log::warning("No se pudo enviar boleta oficial: Boleta #{$boleta->id} no tiene email de estudiante.");
            return false;
        }

        $institucion = config('cliente.nombre_legal', config('cliente.nombre', 'CEFI'));
        $nombreEstudiante = trim($estudiante->nombre . ' ' . ($estudiante->apellidos ?? ''));
        $numeroBoleta = $boleta->numero_boleta ?? ('B-' . str_pad($boleta->id, 6, '0', STR_PAD_LEFT));
        $periodo = $boleta->periodo ?? 'Vigente';
        $totalFmt = number_format($boleta->total, 2);
        $descuentoValOf = floatval($boleta->descuento ?? 0);
        $subtotalValOf = floatval($boleta->total) + $descuentoValOf;
        $saldoFmt = number_format($boleta->saldo_pendiente, 2);
        $pagadoValOf = floatval($boleta->monto_pagado ?? 0) > 0 ? floatval($boleta->monto_pagado) : floatval($boleta->pago_inicial ?? 0);
        $pagadoFmt = number_format($pagadoValOf, 2);
        $estadoTexto = ucfirst(str_replace('_', ' ', $boleta->estado));

        $descuentoRowOficial = '';
        if ($descuentoValOf > 0) {
            $descuentoRowOficial = "
                <tr>
                    <td style='padding: 4px 0; color: #64748b;'>Subtotal:</td>
                    <td style='padding: 4px 0; font-weight: 600; color: #0f172a; text-align: right;'>¢" . number_format($subtotalValOf, 2) . "</td>
                </tr>
                <tr>
                    <td style='padding: 4px 0; color: #16a34a; font-weight: 600;'>Descuento Aplicado:</td>
                    <td style='padding: 4px 0; font-weight: 700; color: #16a34a; text-align: right;'>-¢" . number_format($descuentoValOf, 2) . "</td>
                </tr>";
        }

        $moraValOf = floatval($boleta->interes_acumulado ?? 0);
        if ($moraValOf > 0) {
            $descuentoRowOficial .= "
                <tr>
                    <td style='padding: 4px 0; color: #b91c1c; font-weight: 600;'>Mora / Interés Acumulado:</td>
                    <td style='padding: 4px 0; font-weight: 700; color: #b91c1c; text-align: right;'>+¢" . number_format($moraValOf, 2) . "</td>
                </tr>";
        }

        $cuotasTablaHtml = '';
        $cuotasPendientesOf = $boleta->seguimientoPagos
            ? $boleta->seguimientoPagos->where('estado', 'pendiente')->sortBy('numero_cuota')
            : collect([]);
        if ($cuotasPendientesOf->isNotEmpty() && floatval($boleta->saldo_pendiente) > 0) {
            $cuotasTablaHtml = '<div style="margin: 15px 0; background: #f8fafc; border-radius: 8px; padding: 12px 16px; border: 1px solid #e2e8f0;">';
            $cuotasTablaHtml .= '<p style="margin: 0 0 8px 0; font-size: 13px; font-weight: bold; color: #475569; text-transform: uppercase;">Desglose de Cuotas Pendientes:</p>';
            $cuotasTablaHtml .= '<table width="100%" style="font-size: 13px; border-collapse: collapse;">';
            foreach ($cuotasPendientesOf as $cuotaItem) {
                $venceTxt = $cuotaItem->fecha_vencimiento ? Carbon::parse($cuotaItem->fecha_vencimiento)->format('d/m/Y') : 'Por definir';
                $cuotaTotalItem = floatval($cuotaItem->monto_cuota) + floatval($cuotaItem->interes_acumulado ?? 0);
                $cuotasTablaHtml .= '<tr style="border-bottom: 1px solid #e2e8f0;">'
                    . '<td style="padding: 5px 0; color: #1e293b;">Cuota #' . (int)$cuotaItem->numero_cuota . '</td>'
                    . '<td style="padding: 5px 0; color: #64748b;">Vence: ' . $venceTxt . '</td>'
                    . '<td style="padding: 5px 0; font-weight: 700; color: #0f172a; text-align: right;">¢' . number_format($cuotaTotalItem, 2) . '</td>'
                    . '</tr>';
            }
            $cuotasTablaHtml .= '</table></div>';
        }

        // Regenerar el PDF físico oficial para garantizar que incluya la versión más reciente
        $pdfPath = public_path("uploads/boletas/boleta_{$boleta->id}.pdf");
        try {
            $pdfPath = BoletaPdfService::generar($boleta->id, 'F');
        } catch (\Throwable $ePdf) {
            \Illuminate\Support\Facades\Log::error("Error generando PDF para adjuntar a correo boleta #{$boleta->id}: " . $ePdf->getMessage());
        }

        // Cursos vinculados (con verificación dinámica de columnas en plan_estudios)
        try {
            $selectCols = [];
            if (Schema::hasColumn('plan_estudios', 'materia')) {
                $selectCols[] = 'pe.materia as nombre_curso';
            } elseif (Schema::hasColumn('plan_estudios', 'nombre_curso')) {
                $selectCols[] = 'pe.nombre_curso';
            } elseif (Schema::hasColumn('plan_estudios', 'nombre')) {
                $selectCols[] = 'pe.nombre as nombre_curso';
            }

            if (Schema::hasColumn('plan_estudios', 'codigo')) {
                $selectCols[] = 'pe.codigo as codigo_curso';
            } elseif (Schema::hasColumn('plan_estudios', 'codigo_curso')) {
                $selectCols[] = 'pe.codigo_curso';
            }

            if (empty($selectCols)) {
                $selectCols = ['pe.*'];
            }

            $cursos = DB::table('matriculas as m')
                ->join('cursos_activos as ca', 'm.id_curso_activo', '=', 'ca.id_curso_activo')
                ->join('plan_estudios as pe', 'ca.id_plan', '=', 'pe.id_plan')
                ->where('m.id_boleta', $boleta->id)
                ->select($selectCols)
                ->get();
        } catch (\Throwable $eCursos) {
            $cursos = collect([]);
        }

        $cursosHtml = '';
        if ($cursos->isNotEmpty()) {
            $cursosHtml = '<div style="margin: 15px 0; background: #f8fafc; border-radius: 8px; padding: 12px 16px; border: 1px solid #e2e8f0;">';
            $cursosHtml .= '<p style="margin: 0 0 8px 0; font-size: 13px; font-weight: bold; color: #475569; text-transform: uppercase;">Cursos Matriculados:</p><ul style="margin: 0; padding-left: 20px; color: #1e293b; font-size: 14px;">';
            foreach ($cursos as $c) {
                $nombre = $c->nombre_curso ?? $c->materia ?? $c->nombre ?? 'Curso';
                $codigo = $c->codigo_curso ?? $c->codigo ?? '';
                $cod = !empty($codigo) ? "<strong>{$codigo}</strong> - " : "";
                $cursosHtml .= "<li style='margin-bottom: 4px;'>{$cod}{$nombre}</li>";
            }
            $cursosHtml .= '</ul></div>';
        }
        $cursosHtml .= $this->buildOtrosRubrosHtml($boleta);

        $enlacePdf = route('boletas.pdf', ['id' => $boleta->id]);
        $asunto = "Boleta Oficial de Matrícula - {$numeroBoleta} | {$institucion}";

        $html = "
        <!DOCTYPE html>
        <html lang='es'>
        <head>
            <meta charset='UTF-8'>
            <meta name='viewport' content='width=device-width, initial-scale=1.0'>
            <title>{$asunto}</title>
        </head>
        <body style='margin: 0; padding: 0; background-color: #f1f5f9; font-family: -apple-system, BlinkMacSystemFont, \"Segoe UI\", Roboto, Helvetica, Arial, sans-serif; color: #334155; line-height: 1.6;'>
            <table border='0' cellpadding='0' cellspacing='0' width='100%' style='background-color: #f1f5f9; padding: 30px 10px;'>
                <tr>
                    <td align='center'>
                        <table border='0' cellpadding='0' cellspacing='0' width='100%' style='max-width: 600px; background-color: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 10px 25px rgba(0,0,0,0.07); border: 1px solid #e2e8f0;'>
                            <!-- Header Institucional -->
                            <tr>
                                <td style='background: linear-gradient(135deg, #1066ad 0%, #0d4b81 100%); padding: 30px 25px; text-align: center;'>
                                    <h1 style='color: #ffffff; margin: 0; font-size: 22px; font-weight: 700; letter-spacing: 0.5px;'>{$institucion}</h1>
                                    <p style='color: #93c5fd; margin: 6px 0 0 0; font-size: 13px; text-transform: uppercase; letter-spacing: 1px;'>Departamento de Registro y Finanzas</p>
                                </td>
                            </tr>
                            
                            <!-- Contenido -->
                            <tr>
                                <td style='padding: 30px 30px 20px 30px;'>
                                    <h2 style='color: #0f172a; font-size: 18px; margin-top: 0; margin-bottom: 12px;'>Estimado/a {$nombreEstudiante},</h2>
                                    <p style='font-size: 14px; color: #475569; margin-bottom: 20px;'>
                                        Nos complace informarle que su proceso de matrícula ha sido <strong>registrado y formalizado satisfactoriamente</strong>. Adjunto a este mensaje encontrará su documento oficial en formato PDF.
                                    </p>
                                    
                                    <!-- Tarjeta Resumen -->
                                    <div style='background-color: #f8fafc; border-left: 4px solid #16a34a; border-radius: 6px; padding: 16px; margin-bottom: 20px; border-top: 1px solid #e2e8f0; border-right: 1px solid #e2e8f0; border-bottom: 1px solid #e2e8f0;'>
                                        <table width='100%' style='font-size: 14px; border-collapse: collapse;'>
                                            <tr>
                                                <td style='padding: 4px 0; color: #64748b;'>N° Boleta:</td>
                                                <td style='padding: 4px 0; font-weight: 700; color: #0f172a; text-align: right;'>{$numeroBoleta}</td>
                                            </tr>
                                            <tr>
                                                <td style='padding: 4px 0; color: #64748b;'>Estado:</td>
                                                <td style='padding: 4px 0; font-weight: 600; color: #16a34a; text-align: right;'>{$estadoTexto}</td>
                                            </tr>
                                            <tr>
                                                <td style='padding: 4px 0; color: #64748b;'>Periodo:</td>
                                                <td style='padding: 4px 0; font-weight: 600; color: #0f172a; text-align: right;'>{$periodo}</td>
                                            </tr>
                                            {$descuentoRowOficial}
                                            <tr>
                                                <td style='padding: 4px 0; color: #64748b;'>Total Inversión:</td>
                                                <td style='padding: 4px 0; font-weight: 600; color: #0f172a; text-align: right;'>¢{$totalFmt}</td>
                                            </tr>
                                            <tr>
                                                <td style='padding: 4px 0; color: #64748b;'>Monto Cancelado / Abono:</td>
                                                <td style='padding: 4px 0; font-weight: 600; color: #16a34a; text-align: right;'>-¢{$pagadoFmt}</td>
                                            </tr>
                                            <tr style='border-top: 1px dashed #cbd5e1;'>
                                                <td style='padding: 8px 0 4px 0; color: #1e293b; font-weight: bold; font-size: 15px;'>Saldo Restante:</td>
                                                <td style='padding: 8px 0 4px 0; font-weight: bold; color: " . ($boleta->saldo_pendiente > 0 ? '#b91c1c' : '#16a34a') . "; font-size: 16px; text-align: right;'>¢{$saldoFmt}</td>
                                            </tr>
                                        </table>
                                    </div>

                                    {$cursosHtml}
                                    {$cuotasTablaHtml}

                                    <div style='text-align: center; margin: 25px 0;'>
                                        <a href='{$enlacePdf}' target='_blank' style='display: inline-block; background: linear-gradient(135deg, #1066ad 0%, #0d4b81 100%); color: #ffffff; text-decoration: none; padding: 13px 28px; border-radius: 8px; font-weight: 600; font-size: 14px; box-shadow: 0 4px 14px rgba(16, 102, 173, 0.3);'>
                                            Ver Documento en Línea
                                        </a>
                                    </div>

                                    <p style='font-size: 13px; color: #64748b; text-align: center; margin-bottom: 0;'>
                                        Conserve este comprobante y el archivo adjunto para cualquier trámite o consulta con Registro Académico.
                                    </p>
                                </td>
                            </tr>
                            
                            <!-- Footer -->
                            <tr>
                                <td style='background-color: #f8fafc; padding: 20px 30px; text-align: center; border-top: 1px solid #e2e8f0;'>
                                    <p style='margin: 0; font-size: 12px; color: #94a3b8;'>
                                        © " . date('Y') . " {$institucion}. Todos los derechos reservados.<br>
                                        Este es un comprobante oficial generado por el sistema institucional.
                                    </p>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>
        </body>
        </html>";

        try {
            Mail::html($html, function($message) use ($estudiante, $nombreEstudiante, $asunto, $pdfPath, $numeroBoleta) {
                $message->to($estudiante->email, $nombreEstudiante)
                        ->subject($asunto);

                if (file_exists($pdfPath)) {
                    $message->attach($pdfPath, [
                        'as' => "Boleta_Matricula_{$numeroBoleta}.pdf",
                        'mime' => 'application/pdf',
                    ]);
                }
            });
            \Illuminate\Support\Facades\Log::info("Boleta oficial enviada exitosamente por correo a {$estudiante->email} para Boleta #{$boleta->id}");
            return true;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Fallo al enviar boleta oficial por correo para Boleta #{$boleta->id}: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Ajuste manual de intereses por mora sobre una cuota específica (Fase 5).
     */
    public function ajustarInteresManual(Request $request, $id_cuota)
    {
        try {
            $cuota = SeguimientoPago::findOrFail($id_cuota);
            $nuevoInteres = max(0, floatval($request->input('interes_acumulado', 0)));

            $cuota->update([
                'interes_acumulado' => round($nuevoInteres, 2),
                'ultimo_recalculo_interes' => Carbon::now()
            ]);

            if ($cuota->id_boleta) {
                InteresesService::actualizarTotalesBoleta($cuota->id_boleta);
            }

            return response()->json([
                'success' => true,
                'message' => 'El interés por mora de la cuota #' . $cuota->numero_cuota . ' ha sido ajustado manualmente a ₡' . number_format($nuevoInteres, 2) . '.'
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al ajustar manualmente el interés: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Envía alerta financiera automatizada por correo electrónico a un estudiante en mora (Fase 5).
     */
    public function enviarAlertaMoraEmail(Request $request)
    {
        try {
            $id_estudiante = intval($request->input('id_estudiante', 0));
            $estudiante = Usuario::findOrFail($id_estudiante);

            if (empty($estudiante->email)) {
                return response()->json([
                    'success' => false,
                    'message' => 'El estudiante no posee un correo electrónico registrado.'
                ], 422);
            }

            InteresesService::recalcularInteresesEstudiante($id_estudiante);

            $hoy = Carbon::today();
            $cuotasVencidas = SeguimientoPago::with('boleta')
                ->where('id_estudiante', $id_estudiante)
                ->where('estado', 'pendiente')
                ->whereDate('fecha_vencimiento', '<', $hoy)
                ->orderBy('fecha_vencimiento', 'asc')
                ->get();

            if ($cuotasVencidas->isEmpty()) {
                return response()->json([
                    'success' => false,
                    'message' => 'El estudiante no presenta cuotas vencidas en este momento.'
                ], 422);
            }

            $institucion = config('cliente.nombre_legal', config('cliente.nombre', 'CEFI'));
            $telefonoSinpe = config('cliente.telefono_display', '+506 8777-7849');
            $nombreEstudiante = trim($estudiante->nombre . ' ' . ($estudiante->apellidos ?? ''));
            $configPagos = InteresesService::getConfiguracionPagos();
            $tasaMora = $configPagos['tasa_interes_mora'] ?? 2.0;

            $totalCapital = 0;
            $totalMora = 0;
            $filasHtml = '';

            foreach ($cuotasVencidas as $c) {
                $cap = floatval($c->monto_cuota);
                $mora = floatval($c->interes_acumulado);
                $sub = $cap + $mora;
                $dias = Carbon::parse($c->fecha_vencimiento)->startOfDay()->diffInDays($hoy);
                $numBoleta = $c->boleta->numero_boleta ?? ('#' . $c->id_boleta);
                $vencFmt = Carbon::parse($c->fecha_vencimiento)->format('d/m/Y');

                $totalCapital += $cap;
                $totalMora += $mora;

                $filasHtml .= "
                <tr style='border-bottom: 1px solid #e2e8f0;'>
                    <td style='padding: 8px; font-weight: bold;'>{$numBoleta} (Cuota #{$c->numero_cuota})</td>
                    <td style='padding: 8px; text-align: center;'>{$vencFmt} ({$dias} d)</td>
                    <td style='padding: 8px; text-align: right;'>₡" . number_format($cap, 2) . "</td>
                    <td style='padding: 8px; text-align: right; color: #ea580c;'>+₡" . number_format($mora, 2) . "</td>
                    <td style='padding: 8px; text-align: right; font-weight: bold; color: #dc2626;'>₡" . number_format($sub, 2) . "</td>
                </tr>";
            }

            $granTotal = $totalCapital + $totalMora;
            $asunto = "Alerta Financiera de Estado de Cuenta | {$institucion}";

            $html = "
            <div style='font-family: Arial, sans-serif; max-width: 640px; margin: 0 auto; border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden; background: #ffffff;'>
                <div style='background: linear-gradient(135deg, #b91c1c 0%, #dc2626 100%); color: #ffffff; padding: 24px; text-align: center;'>
                    <h2 style='margin: 0; font-size: 20px;'>{$institucion}</h2>
                    <p style='margin: 6px 0 0 0; font-size: 13px; opacity: 0.9;'>Departamento de Gestión Financiera — Recordatorio de Cuotas Vencidas</p>
                </div>
                <div style='padding: 24px; color: #334155; line-height: 1.6;'>
                    <p>Estimado/a <strong>{$nombreEstudiante}</strong>,</p>
                    <p>Le saludamos cordialmente. Por este medio le informamos que su estado de cuenta registra cuota(s) de colegiatura vencida(s) con recargo por mora acumulada ({$tasaMora}%):</p>
                    <table style='width: 100%; border-collapse: collapse; font-size: 13px; margin: 16px 0;'>
                        <thead>
                            <tr style='background: #f8fafc; border-bottom: 2px solid #cbd5e1; color: #475569;'>
                                <th style='padding: 8px; text-align: left;'>Boleta / Cuota</th>
                                <th style='padding: 8px; text-align: center;'>Vencimiento</th>
                                <th style='padding: 8px; text-align: right;'>Capital</th>
                                <th style='padding: 8px; text-align: right;'>Mora</th>
                                <th style='padding: 8px; text-align: right;'>Total</th>
                            </tr>
                        </thead>
                        <tbody>{$filasHtml}</tbody>
                    </table>
                    <div style='background: #fef2f2; border: 1px solid #fecaca; border-radius: 8px; padding: 14px; margin: 18px 0; text-align: right;'>
                        <div style='font-size: 13px; color: #64748b;'>Capital pendiente: <strong>₡" . number_format($totalCapital, 2) . "</strong> | Mora acumulada: <strong style='color:#ea580c;'>₡" . number_format($totalMora, 2) . "</strong></div>
                        <div style='font-size: 18px; font-weight: bold; color: #b91c1c; margin-top: 4px;'>Total a Cancelar: ₡" . number_format($granTotal, 2) . "</div>
                    </div>
                    <p style='font-size: 13px;'><strong>Medios de pago autorizados:</strong><br>• SINPE Móvil: {$telefonoSinpe}<br>• Transferencia bancaria institucional.</p>
                    <p style='font-size: 12px; color: #64748b;'>Si ya realizó su pago recientemente, por favor omita este aviso o remita su comprobante al Departamento Financiero.</p>
                </div>
            </div>";

            Mail::html($html, function ($message) use ($estudiante, $nombreEstudiante, $asunto) {
                $message->to($estudiante->email, $nombreEstudiante)->subject($asunto);
            });

            return response()->json([
                'success' => true,
                'message' => "Alerta financiera enviada exitosamente por correo electrónico a {$estudiante->email}."
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al enviar la alerta financiera por correo: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Convierte montos numéricos o formateados (ej. "₡150,000.00" o "₡150.000,00") a float seguro.
     */
    private function parseMoney($raw): float
    {
        if (is_int($raw) || is_float($raw)) {
            return max(0.0, round((float)$raw, 2));
        }

        $str = trim(str_replace(["\xc2\xa0", ' ', '₡', 'CRC', '$'], '', (string)$raw));
        if ($str === '') {
            return 0.0;
        }
        if (is_numeric($str)) {
            return max(0.0, round((float)$str, 2));
        }

        $lastComma = strrpos($str, ',');
        $lastDot = strrpos($str, '.');

        if ($lastComma !== false && $lastDot !== false) {
            if ($lastDot > $lastComma) {
                $str = str_replace(',', '', $str);
            } else {
                $str = str_replace('.', '', $str);
                $str = str_replace(',', '.', $str);
            }
        } elseif ($lastComma !== false) {
            $decimals = strlen($str) - $lastComma - 1;
            $str = ($decimals === 2 || $decimals === 1)
                ? str_replace(',', '.', $str)
                : str_replace(',', '', $str);
        } elseif ($lastDot !== false) {
            $decimals = strlen($str) - $lastDot - 1;
            if ($decimals !== 2 && $decimals !== 1) {
                $str = str_replace('.', '', $str);
            }
        }

        return max(0.0, round(floatval(preg_replace('/[^\d.]/', '', $str)), 2));
    }

    /**
     * Genera cuotas de seguimiento ajustando el residuo de redondeo en la última cuota.
     */
    private function generarCuotasSeguimiento(int $boletaId, int $estudianteId, float $saldoPendiente, int $cuotas, array $fechasVencimiento = []): void
    {
        $cuotas = max(1, min(24, $cuotas));
        $cuotaBase = round($saldoPendiente / $cuotas, 2);
        $residuo = round($saldoPendiente - ($cuotaBase * ($cuotas - 1)), 2);

        for ($i = 1; $i <= $cuotas; $i++) {
            $monto = ($i === $cuotas) ? max(0.0, $residuo) : $cuotaBase;
            $vencimiento = !empty($fechasVencimiento[$i - 1])
                ? Carbon::parse($fechasVencimiento[$i - 1])
                : Carbon::today()->addMonthsNoOverflow($i - 1);

            SeguimientoPago::create([
                'id_boleta' => $boletaId,
                'id_estudiante' => $estudianteId,
                'numero_cuota' => $i,
                'monto_cuota' => $monto,
                'interes_acumulado' => 0.00,
                'fecha_vencimiento' => $vencimiento,
                'estado' => ($saldoPendiente <= 0) ? 'pagado' : 'pendiente',
                'fecha_creacion' => Carbon::now(),
            ]);
        }
    }

    /**
     * Renderiza el bloque HTML de Otros Rubros Adicionales para correos de boleta.
     */
    private function buildOtrosRubrosHtml(Boleta $boleta): string
    {
        $otros = json_decode($boleta->otros_rubros_json ?? '[]', true);
        if (!is_array($otros) || empty($otros)) {
            return '';
        }

        $html = '<div style="margin: 15px 0; background: #f8fafc; border-radius: 8px; padding: 12px 16px; border: 1px solid #e2e8f0;">';
        $html .= '<p style="margin: 0 0 8px 0; font-size: 13px; font-weight: bold; color: #475569; text-transform: uppercase;">Otros Rubros / Gastos Adicionales:</p><ul style="margin: 0; padding-left: 20px; color: #1e293b; font-size: 14px;">';
        foreach ($otros as $item) {
            $nombre = htmlspecialchars((string)($item['nombre'] ?? 'Rubro adicional'), ENT_QUOTES, 'UTF-8');
            $desc = trim((string)($item['descripcion'] ?? ''));
            $cant = max(1, intval($item['cantidad'] ?? 1));
            $sub = floatval($item['precio'] ?? 0) * $cant;
            $descTxt = $desc !== '' ? ' - ' . htmlspecialchars($desc, ENT_QUOTES, 'UTF-8') : '';
            $cantTxt = $cant > 1 ? " (x{$cant})" : '';
            $html .= "<li style='margin-bottom: 4px;'><strong>{$nombre}</strong>{$descTxt}{$cantTxt} — ¢" . number_format($sub, 2) . '</li>';
        }
        $html .= '</ul></div>';
        return $html;
    }

    /**
     * Calcula comisión de datáfono, ingreso neto, cuenta y comprobante limpio para un pago.
     */
    protected function calcularDatosContablesPago(
        float $monto,
        string $metodo,
        ?string $cuenta = 'BCR CEFI',
        ?string $descripcion = 'MENSUALIDAD',
        ?string $comprobanteRaw = '',
        $comisionRaw = null
    ): array {
        $esTarjeta = stripos($metodo, 'tarjeta') !== false;
        if ($comisionRaw !== null && $comisionRaw !== '') {
            $comisionPct = max(0.0, min(100.0, floatval($comisionRaw)));
        } else {
            $comisionPct = $esTarjeta ? 4.90 : 0.00;
        }

        $ingresoNeto = round($monto * (1.0 - ($comisionPct / 100.0)), 2);

        $compLimpio = trim((string) $comprobanteRaw);
        if ($compLimpio === '') {
            if (stripos($metodo, 'efectivo') !== false) {
                $compLimpio = 'EFECTIVO';
            } elseif ($esTarjeta) {
                $compLimpio = 'TARJETA';
            } else {
                $compLimpio = mb_strtoupper(trim($metodo), 'UTF-8');
            }
        }

        $cuentaLimpia = trim((string) $cuenta);
        if ($cuentaLimpia === '') {
            $cuentaLimpia = stripos($metodo, 'efectivo') !== false ? 'BCR CEFI' : 'BCR CEFI';
        }

        $descLimpia = mb_strtoupper(trim((string) $descripcion) ?: 'MENSUALIDAD', 'UTF-8');

        return [
            'comprobante' => $compLimpio,
            'cuenta_registro' => $cuentaLimpia,
            'descripcion_pago' => $descLimpia,
            'comision_porcentaje' => $comisionPct,
            'ingreso_neto' => $ingresoNeto,
        ];
    }

    /**
     * Construye las filas, totales y resúmenes seccionados del Reporte Semanal Contable (Modelo Excel CEFI).
     */
    protected function construirDatosReporteSemanal(Request $request): array
    {
        self::ensureBoletasColumns();

        $rango = $request->input('rango', 'semana_actual');
        if ($request->filled('fecha_desde') || $request->filled('fecha_hasta')) {
            $fechaDesde = $request->filled('fecha_desde') ? Carbon::parse($request->fecha_desde)->startOfDay() : null;
            $fechaHasta = $request->filled('fecha_hasta') ? Carbon::parse($request->fecha_hasta)->endOfDay() : null;
        } else {
            if ($rango === 'semana_anterior') {
                $fechaDesde = Carbon::now()->subWeek()->startOfWeek(Carbon::MONDAY)->startOfDay();
                $fechaHasta = Carbon::now()->subWeek()->endOfWeek(Carbon::SUNDAY)->endOfDay();
            } elseif ($rango === 'mes_actual') {
                $fechaDesde = Carbon::now()->startOfMonth()->startOfDay();
                $fechaHasta = Carbon::now()->endOfMonth()->endOfDay();
            } elseif ($rango === 'todo') {
                $fechaDesde = null;
                $fechaHasta = null;
            } else {
                $fechaDesde = Carbon::now()->startOfWeek(Carbon::MONDAY)->startOfDay();
                $fechaHasta = Carbon::now()->endOfWeek(Carbon::SUNDAY)->endOfDay();
            }
        }

        $fondoFiltro = trim((string) $request->input('fondo', ''));
        $cuentaFiltro = trim((string) $request->input('cuenta', ''));
        $metodoFiltro = trim((string) $request->input('metodo', ''));

        $query = Pago::with(['boleta.estudiante'])
            ->whereHas('boleta', function ($qb) use ($fondoFiltro) {
                $qb->where('estado', '!=', 'anulada');
                if ($fondoFiltro !== '') {
                    if ($fondoFiltro === 'SIN ASIGNAR') {
                        $qb->where(function ($q2) {
                            $q2->whereNull('rubro_ingreso')->orWhere('rubro_ingreso', '');
                        });
                    } else {
                        $qb->whereRaw('LOWER(TRIM(COALESCE(rubro_ingreso, ""))) = ?', [mb_strtolower($fondoFiltro, 'UTF-8')]);
                    }
                }
            });

        if ($fechaDesde) {
            $query->where('fecha_pago', '>=', $fechaDesde);
        }
        if ($fechaHasta) {
            $query->where('fecha_pago', '<=', $fechaHasta);
        }
        if ($cuentaFiltro !== '') {
            $query->whereRaw('LOWER(TRIM(COALESCE(cuenta_registro, "BCR CEFI"))) = ?', [mb_strtolower($cuentaFiltro, 'UTF-8')]);
        }
        if ($metodoFiltro !== '') {
            $query->where('metodo_pago', 'like', "%{$metodoFiltro}%");
        }

        $pagos = $query->orderBy('fecha_pago', 'asc')->orderBy('id', 'asc')->get();

        // Pre-cargar programas y cursos por boleta
        $boletaIds = $pagos->pluck('boleta_id')->filter()->unique()->values()->all();
        $cursosPorBoleta = [];
        if (!empty($boletaIds)) {
            $rowsMat = DB::table('matriculas as m')
                ->join('cursos_activos as ca', 'm.id_curso_activo', '=', 'ca.id_curso_activo')
                ->join('plan_estudios as pe', 'ca.id_plan', '=', 'pe.id_plan')
                ->leftJoin('programas as p', 'pe.id_programa', '=', 'p.id_programa')
                ->whereIn('m.id_boleta', $boletaIds)
                ->select('m.id_boleta', 'pe.codigo', 'pe.materia', 'p.nombre_programa')
                ->get();

            foreach ($rowsMat as $rm) {
                $cursosPorBoleta[$rm->id_boleta][] = $rm;
            }
        }

        $mesesEs = [
            1 => 'ENERO', 2 => 'FEBRERO', 3 => 'MARZO', 4 => 'ABRIL',
            5 => 'MAYO', 6 => 'JUNIO', 7 => 'JULIO', 8 => 'AGOSTO',
            9 => 'SEPTIEMBRE', 10 => 'OCTUBRE', 11 => 'NOVIEMBRE', 12 => 'DICIEMBRE'
        ];

        $filas = [];
        $totalBruto = 0.0;
        $totalComision = 0.0;
        $totalNeto = 0.0;

        $resumenFondos = [
            'PRESENCIAL' => ['cantidad' => 0, 'bruto' => 0.0, 'comision' => 0.0, 'neto' => 0.0],
            'VIRTUAL' => ['cantidad' => 0, 'bruto' => 0.0, 'comision' => 0.0, 'neto' => 0.0],
            'DIPLOMADO' => ['cantidad' => 0, 'bruto' => 0.0, 'comision' => 0.0, 'neto' => 0.0],
            'VIAJES' => ['cantidad' => 0, 'bruto' => 0.0, 'comision' => 0.0, 'neto' => 0.0],
            'SIN ASIGNAR' => ['cantidad' => 0, 'bruto' => 0.0, 'comision' => 0.0, 'neto' => 0.0],
        ];
        $resumenCuentas = [];

        foreach ($pagos as $pago) {
            $boleta = $pago->boleta;
            if (!$boleta) {
                continue;
            }
            $est = $boleta->estudiante;
            $fecha = $pago->fecha_pago ? Carbon::parse($pago->fecha_pago) : ($boleta->fecha_creacion ? Carbon::parse($boleta->fecha_creacion) : Carbon::now());

            $cursosBol = $cursosPorBoleta[$boleta->id] ?? [];
            $programasArr = [];
            $codigosArr = [];
            $materiasArr = [];
            foreach ($cursosBol as $cb) {
                if (!empty($cb->nombre_programa)) {
                    $programasArr[] = mb_strtoupper(trim($cb->nombre_programa), 'UTF-8');
                }
                if (!empty($cb->codigo)) {
                    $codigosArr[] = trim($cb->codigo);
                }
                if (!empty($cb->materia)) {
                    $materiasArr[] = trim($cb->materia);
                }
            }
            $programasArr = array_values(array_unique($programasArr));

            if (empty($programasArr) && !empty($boleta->otros_rubros_json)) {
                $otrosArr = json_decode($boleta->otros_rubros_json, true);
                if (is_array($otrosArr)) {
                    foreach ($otrosArr as $or) {
                        if (!empty($or['nombre'])) {
                            $programasArr[] = mb_strtoupper(trim($or['nombre']), 'UTF-8');
                            $materiasArr[] = trim($or['nombre']);
                        }
                    }
                }
            }

            $programaTxt = !empty($programasArr) ? implode(' / ', array_unique($programasArr)) : 'GENERAL CEFI';
            $nombreEst = $est
                ? mb_strtoupper(trim(($est->apellidos ?? '') . ' ' . ($est->nombre ?? '')), 'UTF-8')
                : 'ESTUDIANTE N/D';

            $metodoRaw = (string) ($pago->metodo_pago ?? 'Efectivo');
            $esTarjeta = stripos($metodoRaw, 'tarjeta') !== false;

            $bruto = round(floatval($pago->monto), 2);
            if ($pago->ingreso_neto !== null) {
                $comisionPct = floatval($pago->comision_porcentaje ?? 0);
                $neto = round(floatval($pago->ingreso_neto), 2);
            } else {
                $comisionPct = $esTarjeta ? 4.90 : 0.00;
                $neto = round($bruto * (1.0 - ($comisionPct / 100.0)), 2);
            }
            $comisionMonto = max(0.0, round($bruto - $neto, 2));

            $refClean = trim((string) preg_replace('/\s*\(Cobrado por:[^)]*\)/i', '', (string) ($pago->referencia ?? '')));
            if (stripos($refClean, 'Cobrado por:') === 0) {
                $refClean = '';
            }

            $comprobanteTxt = trim((string) ($pago->comprobante ?? ''));
            if ($comprobanteTxt === '') {
                if ($refClean !== '' && (stripos($metodoRaw, 'sinpe') !== false || stripos($metodoRaw, 'transferencia') !== false || stripos($metodoRaw, 'dep') !== false)) {
                    $comprobanteTxt = $refClean;
                } elseif (stripos($metodoRaw, 'efectivo') !== false) {
                    $comprobanteTxt = 'EFECTIVO';
                } elseif ($esTarjeta) {
                    $comprobanteTxt = 'TARJETA';
                } else {
                    $comprobanteTxt = mb_strtoupper($metodoRaw, 'UTF-8');
                }
            }

            $cuentaTxt = mb_strtoupper(trim((string) ($pago->cuenta_registro ?: 'BCR CEFI')), 'UTF-8');
            $fondoRaw = mb_strtoupper(trim((string) ($boleta->rubro_ingreso ?: 'SIN ASIGNAR')), 'UTF-8');
            if ($fondoRaw === 'DIPLOMADOS') {
                $fondoRaw = 'DIPLOMADO';
            }

            $descPago = trim((string) ($pago->descripcion_pago ?? ''));
            if ($descPago === '') {
                $descPago = ($boleta->cobrar_matricula && abs($bruto - floatval($boleta->pago_inicial ?? 0)) < 0.05)
                    ? 'MATRÍCULA'
                    : 'MENSUALIDAD';
            }

            $referenciaFinal = $refClean !== ''
                ? mb_strtoupper($refClean, 'UTF-8')
                : ($descPago . ' DE ' . $programaTxt);

            $filas[] = [
                'wk' => 'WK ' . $fecha->isoWeek(),
                'fecha' => $fecha->format('d/m/Y'),
                'mes_actual' => ($mesesEs[(int) $fecha->month] ?? '') . ' ' . $fecha->year,
                'descripcion_pago' => mb_strtoupper($descPago, 'UTF-8'),
                'programa' => $programaTxt,
                'registro_antiguo' => $est->cedula ?? '',
                'nombre' => $nombreEst,
                'boleta' => $boleta->numero_boleta ?: ('B-' . str_pad((string) $boleta->id, 6, '0', STR_PAD_LEFT)),
                'comprobante' => $comprobanteTxt,
                'cuenta_registro' => $cuentaTxt,
                'fondo' => $fondoRaw,
                'ingreso_bruto' => $bruto,
                'comision_pct' => $comisionPct,
                'comision_monto' => $comisionMonto,
                'ingreso_neto' => $neto,
                'referencia' => $referenciaFinal,
                'codigos' => implode(', ', array_unique($codigosArr)),
                'materias' => implode(', ', array_unique($materiasArr)),
            ];

            $totalBruto += $bruto;
            $totalComision += $comisionMonto;
            $totalNeto += $neto;

            $fKey = isset($resumenFondos[$fondoRaw]) ? $fondoRaw : 'SIN ASIGNAR';
            $resumenFondos[$fKey]['cantidad']++;
            $resumenFondos[$fKey]['bruto'] += $bruto;
            $resumenFondos[$fKey]['comision'] += $comisionMonto;
            $resumenFondos[$fKey]['neto'] += $neto;

            if (!isset($resumenCuentas[$cuentaTxt])) {
                $resumenCuentas[$cuentaTxt] = ['cantidad' => 0, 'bruto' => 0.0, 'comision' => 0.0, 'neto' => 0.0];
            }
            $resumenCuentas[$cuentaTxt]['cantidad']++;
            $resumenCuentas[$cuentaTxt]['bruto'] += $bruto;
            $resumenCuentas[$cuentaTxt]['comision'] += $comisionMonto;
            $resumenCuentas[$cuentaTxt]['neto'] += $neto;
        }

        return [
            'filas' => $filas,
            'total_bruto' => round($totalBruto, 2),
            'total_comision' => round($totalComision, 2),
            'total_neto' => round($totalNeto, 2),
            'resumen_fondos' => $resumenFondos,
            'resumen_cuentas' => $resumenCuentas,
            'fecha_desde' => $fechaDesde ? $fechaDesde->format('Y-m-d') : '',
            'fecha_hasta' => $fechaHasta ? $fechaHasta->format('Y-m-d') : '',
            'rango' => $rango,
            'fondo_filtro' => $fondoFiltro,
            'cuenta_filtro' => $cuentaFiltro,
            'metodo_filtro' => $metodoFiltro,
        ];
    }

    /**
     * Vista del Reporte Semanal Contable y Financiero (Modelo CEFI).
     */
    public function reporteSemanal(Request $request)
    {
        $datos = $this->construirDatosReporteSemanal($request);
        return view('boletas.reporte_semanal', $datos);
    }

    /**
     * Exporta el Reporte Semanal Contable a Excel (.xls) con los colores, columnas y formato oficial de CEFI.
     */
    public function exportarReporteSemanalExcel(Request $request)
    {
        $datos = $this->construirDatosReporteSemanal($request);
        $fileName = 'Reporte_Semanal_Contable_CEFI_' . date('Y_m_d_His') . '.xls';

        $html = view('boletas.reporte_semanal_excel', $datos)->render();

        return response("\xEF\xBB\xBF" . $html, 200, [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
            'Cache-Control' => 'max-age=0',
        ]);
    }
}
