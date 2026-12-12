<?php

namespace App\Http\Controllers;

use App\Models\ExpedienteDigital;
use App\Models\ExpedienteArchivo;
use App\Models\ExpedienteObservacion;
use App\Models\Usuario;
use App\Models\Programa;
use App\Models\Boleta;
use App\Services\ExpedienteStorageService;
use App\Services\RecordAcademicoPdfService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Carbon\Carbon;

class ExpedienteController extends Controller
{
    /**
     * Asegura que la tabla expediente_archivos tenga columnas de vigencia (fecha_emision y fecha_vencimiento).
     */
    protected static function ensureExpedienteArchivosColumns(): void
    {
        static $checked = false;
        if ($checked || \Illuminate\Support\Facades\Cache::has('schema_expediente_archivos_ok_v1')) {
            $checked = true;
            return;
        }
        $checked = true;

        try {
            if (!Schema::hasTable('expediente_archivos')) {
                return;
            }
            $existing = array_map('strtolower', Schema::getColumnListing('expediente_archivos'));
            if (!in_array('fecha_emision', $existing, true)) {
                DB::statement("ALTER TABLE `expediente_archivos` ADD COLUMN `fecha_emision` DATE NULL AFTER `fecha_subida`");
            }
            if (!in_array('fecha_vencimiento', $existing, true)) {
                DB::statement("ALTER TABLE `expediente_archivos` ADD COLUMN `fecha_vencimiento` DATE NULL AFTER `fecha_emision`");
            }
            \Illuminate\Support\Facades\Cache::put('schema_expediente_archivos_ok_v1', true, 86400);
        } catch (\Throwable $e) {
            // Ignorar si no aplica en entorno local
        }
    }
    /**
     * Listado principal de Expedientes Digitales 360° con filtros y métricas KPI.
     */
    public function index(Request $request)
    {
        $estadoFiltro = $request->get('estado', '');
        $busqueda = $request->get('q', '');

        $query = ExpedienteDigital::with('usuario');

        if (!empty($estadoFiltro)) {
            $query->where('estado', $estadoFiltro);
        }

        if (!empty($busqueda)) {
            $terms = array_values(array_filter(preg_split('/\s+/', trim($busqueda))));
            $normalize = static function (string $text): string {
                return str_replace(
                    ['á', 'é', 'í', 'ó', 'ú', 'ñ', 'ü', 'Á', 'É', 'Í', 'Ó', 'Ú', 'Ñ', 'Ü'],
                    ['a', 'e', 'i', 'o', 'u', 'n', 'u', 'a', 'e', 'i', 'o', 'u', 'n', 'u'],
                    mb_strtolower($text, 'UTF-8')
                );
            };
            $sqlNorm = static function (string $col): string {
                return "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(LOWER({$col}),'á','a'),'é','e'),'í','i'),'ó','o'),'ú','u'),'ñ','n')";
            };

            foreach ($terms as $term) {
                $tNorm = $normalize($term);
                $like = "%{$tNorm}%";
                $query->where(function ($q) use ($like, $sqlNorm) {
                    $q->whereRaw($sqlNorm('grado_a_matricular') . ' LIKE ?', [$like])
                      ->orWhereRaw($sqlNorm('especialidad_deseada') . ' LIKE ?', [$like])
                      ->orWhereRaw($sqlNorm('cedula_residencia') . ' LIKE ?', [$like])
                      ->orWhereRaw($sqlNorm('pasaporte') . ' LIKE ?', [$like])
                      ->orWhereHas('usuario', function ($u) use ($like, $sqlNorm) {
                          $u->whereRaw($sqlNorm('nombre') . ' LIKE ?', [$like])
                            ->orWhereRaw($sqlNorm('apellidos') . ' LIKE ?', [$like])
                            ->orWhereRaw($sqlNorm('email') . ' LIKE ?', [$like])
                            ->orWhereRaw($sqlNorm('cedula') . ' LIKE ?', [$like]);
                      });
                });
            }
        }

        $expedientes = $query->orderBy('id_expediente', 'desc')->paginate(20);

        // Contadores KPI
        $totalExpedientes = ExpedienteDigital::count();
        $totalAprobados = ExpedienteDigital::where('estado', 'Aprobado')->count();
        $totalPendientes = ExpedienteDigital::where('estado', 'Pendiente')->count();
        $totalRechazados = ExpedienteDigital::where('estado', 'Rechazado')->count();

        return view('expedientes.index', compact(
            'expedientes',
            'totalExpedientes',
            'totalAprobados',
            'totalPendientes',
            'totalRechazados',
            'estadoFiltro',
            'busqueda'
        ));
    }

    /**
     * Vista 360° integral de un estudiante con las 5 pestañas interactivas.
     */
    public function ver($id)
    {
        self::ensureExpedienteArchivosColumns();
        $expediente = ExpedienteDigital::with(['usuario', 'archivos', 'observaciones.autor'])->findOrFail($id);
        $usuario = $expediente->usuario;
        $idUsuario = $usuario ? $usuario->id : $expediente->id_usuario;

        // 1. Fotografía y Firma digital (resueltas desde la bóveda)
        $fotoArchivo = $expediente->archivos->where('tipo_documento', 'fotografia')->first();
        $fotoUrl = $fotoArchivo ? ExpedienteStorageService::resolveFilePath($fotoArchivo->nombre_servidor)['web_url'] : null;

        $firmaArchivo = $expediente->archivos->where('tipo_documento', 'firma')->first();
        $firmaUrl = $firmaArchivo ? ExpedienteStorageService::resolveFilePath($firmaArchivo->nombre_servidor)['web_url'] : null;

        // 2. Kardex en Vivo / Historial Académico
        $cursos = DB::table('matriculas as m')
            ->join('cursos_activos as ca', 'm.id_curso_activo', '=', 'ca.id_curso_activo')
            ->join('plan_estudios as pe', 'ca.id_plan', '=', 'pe.id_plan')
            ->leftJoin('programas as p', 'pe.id_programa', '=', 'p.id_programa')
            ->leftJoin('usuarios as u_prof', 'ca.id_profesor', '=', 'u_prof.id')
            ->where('m.id_estudiante', $idUsuario)
            ->where(function ($q) {
                $q->whereNull('m.estado')->orWhere('m.estado', '!=', 'Retirado');
            })
            ->select(
                'm.id_matricula', 'm.calificacion', 'm.comentarios',
                'ca.id_curso_activo', 'ca.periodo', 'ca.fecha_inicio', 'ca.fecha_final', 'ca.check_acta',
                'ca.modalidad as ca_modalidad', 'ca.horario', 'ca.hora_inicio', 'ca.hora_final', 'ca.nombre_grupo',
                'pe.materia', 'pe.codigo', 'pe.modalidad as pe_modalidad', 'pe.duracion',
                DB::raw('IFNULL(pe.creditos, 0) as creditos'),
                'p.nombre_programa',
                'p.categoria as programa_categoria',
                'u_prof.nombre as prof_nombre', 'u_prof.apellidos as prof_apellidos'
            )
            ->orderBy('ca.fecha_inicio', 'desc')
            ->orderBy('pe.codigo', 'asc')
            ->get();

        $cursosHistorial = [];
        $totalCreditosAprobados = 0;
        $totalCreditosCursados = 0;
        $sumaPonderada = 0;
        $sumaSimple = 0;
        $cntNotasEvaluadas = 0;
        $cntAprobados = 0;
        $cntReprobados = 0;
        $cntEnCurso = 0;

        foreach ($cursos as $c) {
            $nota = $c->calificacion;
            $esUniv = Programa::esCategoriaUniversitaria($c->programa_categoria ?? '');
            $cred = $esUniv ? ((float)$c->creditos > 0 ? (float)$c->creditos : 3) : 0;

            if ($nota !== null && $nota !== '') {
                $notaNum = (float)$nota;
                $sumaSimple += $notaNum;
                $cntNotasEvaluadas++;
                if ($cred > 0) {
                    $totalCreditosCursados += $cred;
                    $sumaPonderada += ($notaNum * $cred);
                }

                if ($notaNum >= 70.0) {
                    $estadoCurso = 'Aprobado';
                    if ($cred > 0) {
                        $totalCreditosAprobados += $cred;
                    }
                    $cntAprobados++;
                } else {
                    $estadoCurso = 'Reprobado';
                    $cntReprobados++;
                }
            } else {
                $estadoCurso = 'En Curso';
                $cntEnCurso++;
            }

            $horarioCurso = trim((string) ($c->horario ?? ''));
            if ($horarioCurso === '' && ($c->hora_inicio || $c->hora_final)) {
                $horarioCurso = trim(($c->hora_inicio ?? '') . ($c->hora_inicio && $c->hora_final ? ' - ' : '') . ($c->hora_final ?? ''));
            }

            $cursosHistorial[] = [
                'id_matricula'   => $c->id_matricula,
                'nombre_programa'=> $c->nombre_programa ?: 'Programa General',
                'codigo'         => $c->codigo,
                'materia'        => $c->materia,
                'periodo'        => $c->periodo,
                'fecha_inicio'   => $c->fecha_inicio,
                'fecha_final'    => $c->fecha_final,
                'modalidad'      => $c->ca_modalidad ?: ($c->pe_modalidad ?: 'N/D'),
                'horario'        => $horarioCurso ?: 'N/D',
                'duracion'       => $c->duracion ?: 'N/D',
                'grupo'          => $c->nombre_grupo ?: 'N/D',
                'creditos_calc'  => $cred,
                'calificacion'   => $c->calificacion,
                'estado_calc'    => $estadoCurso,
                'prof_nombre'    => $c->prof_nombre ? "{$c->prof_nombre} {$c->prof_apellidos}" : 'Docente Asignado',
                'check_acta'     => $c->check_acta,
                'id_curso_activo'=> $c->id_curso_activo,
                'comentarios'    => $c->comentarios,
            ];
        }

        $promedioGpa = ($totalCreditosCursados > 0)
            ? round($sumaPonderada / $totalCreditosCursados, 2)
            : (($cntNotasEvaluadas > 0) ? round($sumaSimple / $cntNotasEvaluadas, 2) : 0.00);

        // 3. Finanzas / Boletas y Cuotas (excluyendo boletas anuladas)
        $boletas = Boleta::where('id_estudiante', $idUsuario)
            ->whereRaw("LOWER(COALESCE(estado, '')) != 'anulada'")
            ->orderBy('fecha_creacion', 'desc')
            ->get();

        $totalFacturado = 0;
        $totalPagado = 0;
        $cuotasPendientesCount = 0;
        $cuotasMoraCount = 0;
        $fechaHoy = date('Y-m-d');
        $boletasHistorial = [];

        foreach ($boletas as $b) {
            $totalFacturado += (float)($b->total ?? 0);
            $totalPagado += (float)($b->monto_pagado ?? 0);

            $cuotas = DB::table('seguimiento_pagos as sp')
                ->where('sp.id_boleta', $b->id)
                ->select('sp.*')
                ->orderBy('sp.numero_cuota', 'asc')
                ->get();

            foreach ($cuotas as $sp) {
                $spEstado = $sp->estado ?? 'pendiente';
                if ($spEstado !== 'pagado') {
                    $cuotasPendientesCount++;
                    if (!empty($sp->fecha_vencimiento) && $sp->fecha_vencimiento < $fechaHoy) {
                        $cuotasMoraCount++;
                    }
                }
            }

            $boletasHistorial[] = [
                'boleta' => $b,
                'cuotas' => $cuotas,
            ];
        }

        $saldoPendiente = max(0, $totalFacturado - $totalPagado);

        // 4. WhatsApp Directo
        $phoneWa = preg_replace('/[^0-9]/', '', $expediente->contacto_tel_celular ?: ($usuario->telefono ?? ''));
        if (strlen($phoneWa) === 8) {
            $phoneWa = "506" . $phoneWa;
        }
        $linkWa = !empty($phoneWa) ? "https://wa.me/{$phoneWa}?text=" . urlencode("Hola " . ($usuario->nombre ?? 'Estudiante') . ", le saludamos de Registro Académico de " . config('cliente.nombre', 'CEFI') . ".") : "#";

        // Categorías para bóveda
        $categoriasBoveda = ExpedienteStorageService::CATEGORIAS;
        $documentoIns = $expediente->archivos
            ->where('tipo_documento', 'documento_ins')
            ->sortByDesc('id_archivo')
            ->first();

        return view('expedientes.ver', compact(
            'expediente',
            'usuario',
            'fotoUrl',
            'firmaUrl',
            'cursosHistorial',
            'promedioGpa',
            'totalCreditosAprobados',
            'cntAprobados',
            'cntReprobados',
            'cntEnCurso',
            'boletasHistorial',
            'totalFacturado',
            'totalPagado',
            'saldoPendiente',
            'cuotasPendientesCount',
            'cuotasMoraCount',
            'linkWa',
            'categoriasBoveda',
            'documentoIns'
        ));
    }

    /**
     * Muestra el formulario para crear un nuevo expediente digital.
     */
    public function create(Request $request)
    {
        self::ensureExpedienteArchivosColumns();
        $programas = Programa::orderBy('nombre_programa', 'asc')->get();
        
        $pendientes = ExpedienteDigital::with('usuario')
            ->where('estado', 'Pendiente')
            ->orderBy('fecha_registro', 'desc')
            ->get();

        $usuarioPreseleccionado = null;
        if ($request->filled('id_usuario')) {
            $usuarioPreseleccionado = Usuario::with(['expediente.archivos'])->find($request->id_usuario);
        } elseif ($request->filled('id_expediente')) {
            $exp = ExpedienteDigital::find($request->id_expediente);
            if ($exp) {
                $usuarioPreseleccionado = Usuario::with(['expediente.archivos'])->find($exp->id_usuario);
            }
        }

        return view('expedientes.create', compact('programas', 'pendientes', 'usuarioPreseleccionado'));
    }

    /**
     * Muestra la vista para editar un expediente existente.
     */
    public function edit($id)
    {
        $expediente = ExpedienteDigital::findOrFail($id);
        return redirect()->route('expedientes.create', ['id_usuario' => $expediente->id_usuario]);
    }

    /**
     * Elimina el expediente digital y su carpeta física completa de la bóveda en el servidor.
     */
    public function destroy($id)
    {
        $expediente = ExpedienteDigital::with(['usuario', 'archivos', 'observaciones'])->findOrFail($id);

        // 1. Eliminar físicamente la carpeta física del estudiante en el disco con todos sus archivos
        ExpedienteStorageService::eliminarCarpetaExpediente($expediente);

        // 2. Eliminar registros hijos en la base de datos
        $expediente->archivos()->delete();
        $expediente->observaciones()->delete();

        // 3. Eliminar el expediente
        $expediente->delete();

        return redirect()->route('expedientes.index')
            ->with('success', 'El expediente y su carpeta de documentos físicos fueron eliminados de la bóveda exitosamente.');
    }

    /**
     * Guarda o actualiza el expediente en la base de datos junto con los documentos adjuntos.
     */
    public function store(Request $request)
    {
        $request->validate([
            'id_usuario'              => 'required|exists:usuarios,id',
            'grado_a_matricular'      => 'nullable|string|max:50',
            'especialidad_deseada'    => 'nullable|string|max:255',
            'genero'                  => 'nullable|string|max:50',
            'fecha_nacimiento'        => 'nullable|date',
            'domicilio_direccion'     => 'nullable|string',
            'archivo_cedula'          => 'nullable|file|max:25600',
            'archivo_titulo_sec'      => 'nullable|file|max:25600',
            'archivo_titulo_univ'     => 'nullable|file|max:25600',
            'archivo_certificaciones' => 'nullable|file|max:25600',
            'archivo_fotografia'      => 'nullable|file|image|max:10240',
            'archivos_adicionales.*'  => 'nullable|file|max:25600',
        ]);

        $id_usuario = $request->id_usuario;
        $expediente = ExpedienteDigital::where('id_usuario', $id_usuario)->first();

        // Extraer campos de archivo para no pasarlos al modelo ExpedienteDigital
        $data = $request->except([
            '_token', 
            'id_usuario',
            'archivo_cedula',
            'archivo_titulo_sec',
            'archivo_titulo_univ',
            'archivo_certificaciones',
            'archivo_fotografia',
            'archivos_adicionales',
            'descripcion_adicional'
        ]);
        
        $docFields = [
            'registro_doc_titulo_sec', 
            'registro_doc_titulo_univ', 
            'registro_doc_certificaciones', 
            'registro_doc_cedula', 
            'registro_doc_fotografia'
        ];
        foreach ($docFields as $docField) {
            $data[$docField] = $request->has($docField) ? 1 : 0;
        }

        if (empty($request->fecha_registro)) {
            $data['fecha_registro'] = Carbon::today()->format('Y-m-d');
        }
        $data['estado'] = $request->input('estado', 'Aprobado');

        // Manejar fechas vacías como null
        $dateFields = ['fecha_nacimiento', 'laboral_fecha_ingreso', 'registro_fecha_matricula', 'fecha_registro'];
        foreach ($dateFields as $dateField) {
            if (array_key_exists($dateField, $data) && empty($data[$dateField])) {
                $data[$dateField] = null;
            }
        }

        if ($expediente) {
            $expediente->update($data);
            $message = 'Expediente digital actualizado con éxito.';
            $targetId = $expediente->id_expediente;
            $expedienteFinal = $expediente;
        } else {
            $data['id_usuario'] = $id_usuario;
            $expedienteFinal = ExpedienteDigital::create($data);
            $message = 'Expediente digital creado con éxito.';
            $targetId = $expedienteFinal->id_expediente;
        }

        // Procesar subida de documentación adjunta estilo UNELA
        $archivosMapeados = [
            'archivo_cedula' => [
                'tipo'      => 'cedula',
                'categoria' => '01_Identificacion',
                'check'     => 'registro_doc_cedula',
                'desc'      => 'Copia de cédula / documento de identidad',
            ],
            'archivo_titulo_sec' => [
                'tipo'      => 'titulo_secundaria',
                'categoria' => '02_Titulos_y_Grados',
                'check'     => 'registro_doc_titulo_sec',
                'desc'      => 'Título de bachiller en secundaria',
            ],
            'archivo_titulo_univ' => [
                'tipo'      => 'titulo_universitario',
                'categoria' => '02_Titulos_y_Grados',
                'check'     => 'registro_doc_titulo_univ',
                'desc'      => 'Título universitario previo',
            ],
            'archivo_certificaciones' => [
                'tipo'      => 'certificacion_notas',
                'categoria' => '04_Convalidaciones',
                'check'     => 'registro_doc_certificaciones',
                'desc'      => 'Certificaciones de notas / convalidación',
            ],
            'archivo_fotografia' => [
                'tipo'      => 'fotografia',
                'categoria' => '01_Identificacion',
                'check'     => 'registro_doc_fotografia',
                'desc'      => 'Fotografía oficial para carnet o perfil',
            ],
        ];

        $checksParaActualizar = [];
        foreach ($archivosMapeados as $fileKey => $cfg) {
            if ($request->hasFile($fileKey)) {
                $archivoGuardado = $this->guardarArchivoExpediente(
                    $expedienteFinal,
                    $request->file($fileKey),
                    $cfg['tipo'],
                    $cfg['categoria'],
                    $cfg['desc']
                );
                if ($archivoGuardado) {
                    $checksParaActualizar[$cfg['check']] = 1;
                }
            }
        }

        if (!empty($checksParaActualizar)) {
            $expedienteFinal->update($checksParaActualizar);
        }

        // Documento PDF del INS (Vigencia 1 Año)
        self::ensureExpedienteArchivosColumns();
        $fechaEmisionIns = $request->filled('fecha_emision_ins') ? Carbon::parse($request->input('fecha_emision_ins'))->toDateString() : null;
        $fechaVencimientoIns = $request->filled('fecha_vencimiento_ins') ? Carbon::parse($request->input('fecha_vencimiento_ins'))->toDateString() : null;

        if ($request->hasFile('archivo_documento_ins') && $request->file('archivo_documento_ins')->isValid()) {
            $insFile = $request->file('archivo_documento_ins');
            if (strtolower($insFile->getClientOriginalExtension()) === 'pdf') {
                if (!$fechaVencimientoIns) {
                    $baseIns = $fechaEmisionIns ? Carbon::parse($fechaEmisionIns) : Carbon::today();
                    $fechaEmisionIns = $baseIns->toDateString();
                    $fechaVencimientoIns = $baseIns->copy()->addYear()->toDateString();
                }
                $this->guardarArchivoExpediente(
                    $expedienteFinal,
                    $insFile,
                    'documento_ins',
                    '09_General_y_Otros',
                    'Documento PDF del INS (Vigencia anual)',
                    $fechaEmisionIns,
                    $fechaVencimientoIns
                );
            }
        } elseif ($fechaEmisionIns || $fechaVencimientoIns) {
            $insExistente = ExpedienteArchivo::where('id_expediente', $expedienteFinal->id_expediente)
                ->where('tipo_documento', 'documento_ins')
                ->orderByDesc('id_archivo')
                ->first();
            if ($insExistente) {
                $insExistente->update([
                    'fecha_emision' => $fechaEmisionIns ?: $insExistente->fecha_emision,
                    'fecha_vencimiento' => $fechaVencimientoIns ?: ($fechaEmisionIns ? Carbon::parse($fechaEmisionIns)->addYear()->toDateString() : $insExistente->fecha_vencimiento),
                ]);
            }
        }

        // Subir archivos adicionales u otros si se adjuntaron
        if ($request->hasFile('archivos_adicionales')) {
            $descOtros = $request->input('descripcion_adicional', 'Documentación complementaria');
            foreach ($request->file('archivos_adicionales') as $otroFile) {
                if ($otroFile && $otroFile->isValid()) {
                    $this->guardarArchivoExpediente(
                        $expedienteFinal,
                        $otroFile,
                        'otro',
                        '09_General_y_Otros',
                        $descOtros
                    );
                }
            }
        }

        return redirect()->route('expedientes.ver', $targetId)->with('success', $message);
    }

    /**
     * Guarda un archivo físico en la bóveda jerárquica y crea su registro en expediente_archivos.
     */
    private function guardarArchivoExpediente($expediente, $file, string $tipoDocumento, string $categoria, string $descripcion = '', ?string $fechaEmision = null, ?string $fechaVencimiento = null)
    {
        if (!$file || !$file->isValid()) {
            return null;
        }

        $idExpediente = $expediente->id_expediente;
        $originalName = $file->getClientOriginalName();
        $ext = strtolower($file->getClientOriginalExtension());
        $allowedExts = ['pdf', 'png', 'jpg', 'jpeg', 'webp', 'doc', 'docx', 'xls', 'xlsx', 'zip', 'rar'];

        if (!in_array($ext, $allowedExts)) {
            return null;
        }

        // Límite 25MB
        if ($file->getSize() > 25 * 1024 * 1024) {
            return null;
        }

        $nombreEstudiante = $expediente->usuario ? "{$expediente->usuario->nombre} {$expediente->usuario->apellidos}" : "Estudiante_{$idExpediente}";

        $dirInfo = ExpedienteStorageService::getTargetDir($idExpediente, $nombreEstudiante, $tipoDocumento, $categoria);
        $tipoSlug = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $tipoDocumento);
        $fileBaseName = "exp_{$idExpediente}_{$tipoSlug}_" . time() . "_" . mt_rand(100, 999) . ".{$ext}";
        $destPath = $dirInfo['full_dir'] . DIRECTORY_SEPARATOR . $fileBaseName;
        $serverRelativeName = $dirInfo['relative_dir'] . $fileBaseName;

        try {
            $file->move($dirInfo['full_dir'], $fileBaseName);

            $subidoPor = Auth::check() ? Auth::user()->nombre . ' ' . (Auth::user()->apellidos ?? '') : 'Admin';

            return ExpedienteArchivo::create([
                'id_expediente'     => $idExpediente,
                'tipo_documento'    => $tipoDocumento,
                'categoria'         => $categoria,
                'nombre_original'   => $originalName,
                'descripcion'       => $descripcion,
                'nombre_servidor'   => $serverRelativeName,
                'ruta_archivo'      => $destPath,
                'subido_por'        => $subidoPor,
                'fecha_subida'      => now(),
                'fecha_emision'     => $fechaEmision,
                'fecha_vencimiento' => $fechaVencimiento,
            ]);
        } catch (\Throwable $e) {
            \Log::error("Error guardando archivo en expediente {$idExpediente}: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Cambia el estado del expediente (Aprobado, Rechazado, Pendiente).
     */
    public function cambiarEstado(Request $request, $id)
    {
        $expediente = ExpedienteDigital::findOrFail($id);
        $action = $request->input('action_expediente', '');
        
        $nuevoEstado = match($action) {
            'aprobar' => 'Aprobado',
            'rechazar' => 'Rechazado',
            default => 'Pendiente',
        };

        $expediente->update(['estado' => $nuevoEstado]);

        return redirect()->route('expedientes.ver', $id)
            ->with('success', "El expediente ha sido actualizado a estado: {$nuevoEstado}.");
    }

    /**
     * Endpoint AJAX para subir documentos a la Bóveda Jerárquica.
     */
    public function subirDocumento(Request $request)
    {
        self::ensureExpedienteArchivosColumns();
        $idExpediente = (int)$request->input('id_expediente');
        $expediente = ExpedienteDigital::with('usuario')->find($idExpediente);

        if (!$expediente) {
            return response()->json(['success' => false, 'message' => 'Expediente no encontrado.'], 404);
        }

        if (!$request->hasFile('archivo') || !$request->file('archivo')->isValid()) {
            return response()->json(['success' => false, 'message' => 'Seleccione un archivo válido para cargar.'], 400);
        }

        $file = $request->file('archivo');
        $originalName = $file->getClientOriginalName();
        $tipoDocumento = trim($request->input('tipo_documento', 'otro'));
        $categoria = trim($request->input('categoria', 'General'));
        $descripcion = trim($request->input('descripcion', ''));

        if ($tipoDocumento === 'documento_ins' && strtolower($file->getClientOriginalExtension()) !== 'pdf') {
            return response()->json(['success' => false, 'message' => 'El Documento del INS debe estar en formato PDF.'], 422);
        }

        $fechaEmision = $request->filled('fecha_emision') ? Carbon::parse($request->input('fecha_emision'))->toDateString() : null;
        $fechaVencimiento = $request->filled('fecha_vencimiento') ? Carbon::parse($request->input('fecha_vencimiento'))->toDateString() : null;

        if ($tipoDocumento === 'documento_ins' && !$fechaVencimiento) {
            $baseDate = $fechaEmision ? Carbon::parse($fechaEmision) : Carbon::today();
            $fechaEmision = $baseDate->toDateString();
            $fechaVencimiento = $baseDate->copy()->addYear()->toDateString();
        }

        $archivo = $this->guardarArchivoExpediente($expediente, $file, $tipoDocumento, $categoria, $descripcion, $fechaEmision, $fechaVencimiento);

        if (!$archivo) {
            return response()->json(['success' => false, 'message' => 'Error al guardar el archivo o formato no permitido.'], 500);
        }

        return response()->json([
            'success'         => true,
            'message'         => 'Documento guardado exitosamente en la bóveda digital.',
            'id_archivo'      => $archivo->id_archivo,
            'nombre_original' => $originalName,
            'tipo_documento'  => $tipoDocumento,
            'categoria'       => $categoria,
            'descripcion'     => $descripcion,
            'url'             => ExpedienteStorageService::resolveFilePath($archivo->nombre_servidor)['web_url'],
            'fecha'           => now()->format('d/m/Y g:i a')
        ]);
    }

    /**
     * Endpoint AJAX para eliminar un documento de la bóveda.
     */
    public function eliminarDocumento(Request $request, $id_archivo)
    {
        $archivo = ExpedienteArchivo::find($id_archivo);
        if (!$archivo) {
            return response()->json(['success' => false, 'message' => 'Documento no encontrado.'], 404);
        }

        $res = ExpedienteStorageService::resolveFilePath($archivo->nombre_servidor);
        if ($res['exists']) {
            @unlink($res['full_path']);
        }

        $archivo->delete();

        return response()->json(['success' => true, 'message' => 'Documento eliminado de la bóveda digital.']);
    }

    /**
     * Endpoint AJAX para listar observaciones de bitácora.
     */
    public function listarObservaciones($id_expediente)
    {
        $observaciones = ExpedienteObservacion::where('id_expediente', $id_expediente)
            ->orderBy('fecha_registro', 'desc')
            ->get();

        $data = $observaciones->map(function ($obs) {
            return [
                'id'               => $obs->id,
                'autor_nombre'     => $obs->autor_nombre ?: 'Administración',
                'categoria'        => $obs->categoria ?: 'General',
                'observacion'      => $obs->observacion,
                'fecha_formateada' => $obs->fecha_registro ? $obs->fecha_registro->format('d/m/Y g:i a') : 'N/D',
            ];
        });

        return response()->json(['success' => true, 'data' => $data]);
    }

    /**
     * Endpoint AJAX para registrar una observación en la bitácora.
     */
    public function guardarObservacion(Request $request)
    {
        $idExpediente = (int)$request->input('id_expediente');
        $observacion = trim($request->input('observacion', ''));
        $categoria = trim($request->input('categoria', 'General'));

        if ($idExpediente <= 0 || empty($observacion)) {
            return response()->json(['success' => false, 'message' => 'Debe ingresar el texto de la observación.'], 422);
        }

        $idAutor = Auth::id() ?? 0;
        $autorNombre = Auth::check() ? Auth::user()->nombre . ' ' . (Auth::user()->apellidos ?? '') : 'Admin';

        $nueva = ExpedienteObservacion::create([
            'id_expediente'  => $idExpediente,
            'id_autor'       => $idAutor,
            'autor_nombre'   => $autorNombre,
            'categoria'      => $categoria,
            'observacion'    => $observacion,
            'fecha_registro' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Observación registrada exitosamente en la bitácora.',
            'data'    => [
                'id'               => $nueva->id,
                'autor_nombre'     => $autorNombre,
                'categoria'        => $categoria,
                'observacion'      => $observacion,
                'fecha_formateada' => now()->format('d/m/Y g:i a'),
            ]
        ]);
    }

    /**
     * Endpoint AJAX para eliminar una observación de la bitácora.
     */
    public function eliminarObservacion(Request $request, $id_observacion)
    {
        $obs = ExpedienteObservacion::find($id_observacion);
        if (!$obs) {
            return response()->json(['success' => false, 'message' => 'Observación no encontrada.'], 404);
        }

        $obs->delete();

        return response()->json(['success' => true, 'message' => 'Nota de bitácora eliminada exitosamente.']);
    }

    /**
     * Descarga masiva del expediente digital comprimido en ZIP.
     */
    public function descargarZip($id)
    {
        $expediente = ExpedienteDigital::with(['usuario', 'archivos'])->findOrFail($id);
        $zipPath = ExpedienteStorageService::generarZipExpediente($expediente);

        if (!$zipPath || !file_exists($zipPath)) {
            return redirect()->route('expedientes.ver', $id)
                ->with('error', 'No se encontraron documentos en la bóveda para descargar en ZIP.');
        }

        return response()->download($zipPath)->deleteFileAfterSend(true);
    }

    /**
     * Genera la Certificación Oficial de Récord Académico en PDF.
     */
    public function generarRecordPdf($id)
    {
        $expediente = ExpedienteDigital::with('usuario')->findOrFail($id);
        $idUsuario = $expediente->usuario ? $expediente->usuario->id : $expediente->id_usuario;

        $cursos = DB::table('matriculas as m')
            ->join('cursos_activos as ca', 'm.id_curso_activo', '=', 'ca.id_curso_activo')
            ->join('plan_estudios as pe', 'ca.id_plan', '=', 'pe.id_plan')
            ->leftJoin('programas as p', 'pe.id_programa', '=', 'p.id_programa')
            ->leftJoin('usuarios as u_prof', 'ca.id_profesor', '=', 'u_prof.id')
            ->where('m.id_estudiante', $idUsuario)
            ->where(function ($q) {
                $q->whereNull('m.estado')->orWhere('m.estado', '!=', 'Retirado');
            })
            ->select(
                'm.id_matricula', 'm.calificacion', 'm.comentarios', 'm.estado as matricula_estado',
                'ca.periodo', 'ca.fecha_inicio', 'ca.fecha_final', 'ca.check_acta',
                'ca.modalidad as ca_modalidad', 'ca.horario', 'ca.hora_inicio', 'ca.hora_final', 'ca.nombre_grupo',
                'pe.materia', 'pe.codigo', 'pe.modalidad as pe_modalidad', 'pe.duracion',
                DB::raw('IFNULL(pe.creditos, 0) as creditos'),
                'p.nombre_programa',
                'p.categoria as programa_categoria',
                'u_prof.nombre as prof_nombre', 'u_prof.apellidos as prof_apellidos'
            )
            ->orderBy('ca.fecha_inicio', 'asc')
            ->orderBy('pe.codigo', 'asc')
            ->get();

        $cursosData = [];
        $totalCreditosAprobados = 0;
        $totalCreditosCursados = 0;
        $sumaPonderada = 0;
        $sumaSimple = 0;
        $cntNotasEvaluadas = 0;
        $cursosAprobados = 0;
        $cursosReprobados = 0;
        $cursosEnCurso = 0;

        foreach ($cursos as $c) {
            $nota = $c->calificacion;
            $esUniv = Programa::esCategoriaUniversitaria($c->programa_categoria ?? '');
            $cred = $esUniv ? ((float)$c->creditos > 0 ? (float)$c->creditos : 3) : 0;

            if ($c->matricula_estado === 'Retirado') {
                $estado = 'RETIRADO';
            } elseif ($nota !== null && $nota !== '') {
                $notaNum = (float)$nota;
                $sumaSimple += $notaNum;
                $cntNotasEvaluadas++;
                if ($cred > 0) {
                    $totalCreditosCursados += $cred;
                    $sumaPonderada += ($notaNum * $cred);
                }

                if ($notaNum >= 70.0) {
                    $estado = 'APROBADO';
                    if ($cred > 0) {
                        $totalCreditosAprobados += $cred;
                    }
                    $cursosAprobados++;
                } else {
                    $estado = 'REPROBADO';
                    $cursosReprobados++;
                }
            } else {
                $estado = 'EN CURSO';
                $cursosEnCurso++;
            }

            $horarioCurso = trim((string) ($c->horario ?? ''));
            if ($horarioCurso === '' && ($c->hora_inicio || $c->hora_final)) {
                $horarioCurso = trim(($c->hora_inicio ?? '') . ($c->hora_inicio && $c->hora_final ? ' - ' : '') . ($c->hora_final ?? ''));
            }

            $cursosData[] = [
                'codigo'         => $c->codigo,
                'materia'        => $c->materia,
                'periodo'        => $c->periodo,
                'fecha_inicio'   => $c->fecha_inicio ? date('d/m/Y', strtotime($c->fecha_inicio)) : 'N/D',
                'fecha_final'    => $c->fecha_final ? date('d/m/Y', strtotime($c->fecha_final)) : 'N/D',
                'modalidad'      => $c->ca_modalidad ?: ($c->pe_modalidad ?: 'N/D'),
                'horario'        => $horarioCurso ?: 'N/D',
                'duracion'       => $c->duracion ?: 'N/D',
                'docente'        => $c->prof_nombre ? trim("{$c->prof_nombre} {$c->prof_apellidos}") : 'N/D',
                'grupo'          => $c->nombre_grupo ?: 'N/D',
                'creditos_calc'  => $cred,
                'calificacion'   => $c->calificacion,
                'estado_calc'    => $estado,
            ];
        }

        // Convalidaciones & Homologaciones oficiales aprobadas
        $convalidaciones = \App\Models\Convalidacion::with('planEstudio.programa')
            ->where('id_estudiante', $idUsuario)
            ->where('estado', 'Aprobada')
            ->get();

        foreach ($convalidaciones as $conv) {
            $esUnivConv = Programa::esCategoriaUniversitaria($conv->planEstudio?->programa?->categoria ?? '');
            $credConv = $esUnivConv ? (float)($conv->creditos_convalidados ?: 3.0) : 0.0;
            if ($credConv > 0) {
                $totalCreditosAprobados += $credConv;
            }
            $cursosAprobados++;

            if ($conv->calificacion_homologada !== null) {
                $notaConvNum = (float)$conv->calificacion_homologada;
                $sumaSimple += $notaConvNum;
                $cntNotasEvaluadas++;
                if ($credConv > 0) {
                    $totalCreditosCursados += $credConv;
                    $sumaPonderada += ($notaConvNum * $credConv);
                }
            }

            $cursosData[] = [
                'codigo'         => $conv->planEstudio ? $conv->planEstudio->codigo : ($conv->codigo_origen ?: 'CONV'),
                'materia'        => ($conv->planEstudio ? $conv->planEstudio->materia : $conv->materia_origen) . ' [Convalidado]',
                'periodo'        => 'CONVALIDACIÓN',
                'creditos_calc'  => $credConv,
                'calificacion'   => $conv->calificacion_homologada ? number_format($conv->calificacion_homologada, 1) : 'AP',
                'estado_calc'    => 'CONVALIDADO',
            ];
        }

        $promedioPonderado = ($totalCreditosCursados > 0)
            ? round($sumaPonderada / $totalCreditosCursados, 2)
            : (($cntNotasEvaluadas > 0) ? round($sumaSimple / $cntNotasEvaluadas, 2) : 0.00);

        $pdfContent = RecordAcademicoPdfService::generarPdf($expediente, [
            'cursos'                   => $cursosData,
            'total_creditos_aprobados' => $totalCreditosAprobados,
            'cursos_aprobados'         => $cursosAprobados,
            'cursos_en_curso'          => $cursosEnCurso,
            'promedio_ponderado'       => $promedioPonderado,
        ]);

        $fileName = "Record_Academico_EXP_{$expediente->id_expediente}.pdf";

        return response($pdfContent, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"{$fileName}\"",
        ]);
    }

    /**
     * Genera la Ficha Oficial del Expediente Digital 360° en PDF.
     */
    public function generarExpedientePdf($id)
    {
        $expediente = ExpedienteDigital::with(['usuario', 'archivos'])->findOrFail($id);
        $pdfContent = \App\Services\ExpedientePdfService::generarPdf($expediente);
        $fileName = "Ficha_Expediente_EXP_{$expediente->id_expediente}.pdf";

        return response($pdfContent, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"{$fileName}\"",
        ]);
    }

    /**
     * Busca usuarios y comprueba si ya tienen un expediente (para modal de creación).
     */
    public function buscarUsuarioAjax(Request $request)
    {
        $query = $request->get('query');
        if (strlen($query) < 3) {
            return response()->json([]);
        }

        $parts = array_values(array_filter(preg_split('/\s+/', trim((string) $query))));
        $usuariosQuery = Usuario::query();
        $sqlNorm = static function (string $col): string {
            return "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(LOWER({$col}),'á','a'),'é','e'),'í','i'),'ó','o'),'ú','u'),'ñ','n')";
        };

        foreach ($parts as $part) {
            $pNorm = str_replace(
                ['á', 'é', 'í', 'ó', 'ú', 'ñ', 'ü', 'Á', 'É', 'Í', 'Ó', 'Ú', 'Ñ', 'Ü'],
                ['a', 'e', 'i', 'o', 'u', 'n', 'u', 'a', 'e', 'i', 'o', 'u', 'n', 'u'],
                mb_strtolower($part, 'UTF-8')
            );
            $like = "%{$pNorm}%";
            $usuariosQuery->where(function ($q) use ($like, $sqlNorm) {
                $q->whereRaw($sqlNorm('nombre') . ' LIKE ?', [$like])
                  ->orWhereRaw($sqlNorm('apellidos') . ' LIKE ?', [$like])
                  ->orWhereRaw($sqlNorm('email') . ' LIKE ?', [$like])
                  ->orWhereRaw($sqlNorm('cedula') . ' LIKE ?', [$like]);
            });
        }

        $usuarios = $usuariosQuery->take(10)->get();

        $results = [];
        foreach ($usuarios as $u) {
            $exp = ExpedienteDigital::where('id_usuario', $u->id)->first();
            $results[] = [
                'id'                => $u->id,
                'nombre'            => $u->nombre,
                'apellidos'         => $u->apellidos,
                'email'             => $u->email,
                'has_expediente'    => !is_null($exp),
                'id_expediente'     => $exp ? $exp->id_expediente : null,
                'estado_expediente' => $exp ? $exp->estado : null
            ];
        }

        return response()->json($results);
    }
}
