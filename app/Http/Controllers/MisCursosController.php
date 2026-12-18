<?php

namespace App\Http\Controllers;

use App\Models\CursoActivo;
use App\Models\Matricula;
use App\Models\FacturaProfesor;
use App\Models\RevisionCurso;
use App\Models\Usuario;
use App\Mail\GradeMail;
use App\Services\ClienteService;
use App\Services\WhatsAppService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Http;
use Carbon\Carbon;

class MisCursosController extends Controller
{
    /**
     * Listado de cursos asignados al profesor o todos si es admin.
     */
    public function index(Request $request)
    {
        $es_admin = (Auth::user()->id_rol == 1);
        $usuario_id = Auth::id();

        // Obtener todos los períodos disponibles
        $periodos = CursoActivo::select('periodo')
            ->whereNotNull('periodo')
            ->where('periodo', '!=', '')
            ->distinct()
            ->orderBy('periodo', 'desc')
            ->pluck('periodo')
            ->toArray();

        // Determinar periodo actual sugerido
        $mes = intval(date('n'));
        $anio = date('Y');
        if ($mes >= 1 && $mes <= 4) {
            $periodo_sugerido = "I Cuatrimestre " . $anio;
        } elseif ($mes >= 5 && $mes <= 8) {
            $periodo_sugerido = "II Cuatrimestre " . $anio;
        } else {
            $periodo_sugerido = "III Cuatrimestre " . $anio;
        }

        $periodo_actual = $request->get('periodo', '');
        if (empty($periodo_actual)) {
            if (in_array($periodo_sugerido, $periodos)) {
                $periodo_actual = $periodo_sugerido;
            } elseif (!empty($periodos)) {
                $periodo_actual = $periodos[0];
            } else {
                $periodo_actual = $periodo_sugerido;
            }
        }

        // Obtener cursos
        $query = CursoActivo::with(['planEstudio.programa', 'profesor'])
            ->where('periodo', $periodo_actual);

        if (!$es_admin) {
            $query->where('id_profesor', $usuario_id);
        }

        $cursos = $query->orderBy('horario', 'asc')->get();

        return view('mis_cursos.index', compact('cursos', 'periodos', 'periodo_actual', 'es_admin'));
    }

    /**
     * Muestra el detalle completo de un curso con la estructura exacta del prototipo.
     */
    public function ver($id)
    {
        $es_admin = (Auth::user()->id_rol == 1);
        $usuario_id = Auth::id();

        // Obtener el curso activo
        $query = CursoActivo::with(['planEstudio.programa', 'profesor']);
        if (!$es_admin) {
            $query->where('id_profesor', $usuario_id);
        }
        $curso = $query->findOrFail($id);

        // Obtener rúbricas del sílabo
        $rubros = DB::table('silabo_evaluacion')
            ->join('silabos', 'silabo_evaluacion.id_silabo', '=', 'silabos.id_silabo')
            ->where('silabos.id_plan', $curso->id_plan)
            ->select('silabo_evaluacion.id_evaluacion as id_rubro', 'silabo_evaluacion.rubro', 'silabo_evaluacion.porcentaje')
            ->orderBy('silabo_evaluacion.id_evaluacion', 'asc')
            ->get();

        // Obtener alumnos matriculados
        $alumnos = DB::table('matriculas')
            ->join('usuarios', 'matriculas.id_estudiante', '=', 'usuarios.id')
            ->where('matriculas.id_curso_activo', $id)
            ->where('usuarios.id', '!=', $curso->id_profesor)
            ->select('usuarios.id as id_estudiante', 'usuarios.nombre', 'usuarios.apellidos', 'usuarios.email', 'usuarios.cedula', 'matriculas.id_matricula', 'matriculas.calificacion as nota_final', 'matriculas.email_enviado', 'matriculas.fecha_envio_email')
            ->orderBy('usuarios.nombre', 'asc')
            ->get();

        // Obtener calificaciones por rubros de los alumnos matriculados
        $notas = [];
        $matriculas_ids = $alumnos->pluck('id_matricula')->toArray();
        if (count($matriculas_ids) > 0) {
            $notas_db = DB::table('notas_rubros')
                ->whereIn('id_matricula', $matriculas_ids)
                ->get();
            foreach ($notas_db as $n) {
                $notas[$n->id_matricula][$n->id_rubro] = $n->calificacion_obtenida;
            }
        }

        // Obtener facturas subidas del profesor por este curso
        $facturas = FacturaProfesor::where('id_curso_activo', $id)->get();

        // Obtener recursos Drive del curso
        $recursos_drive = DB::table('recursos_drive')
            ->where('id_curso_activo', $id)
            ->orderBy('fecha_subida', 'desc')
            ->get();

        // Observaciones / Revisiones académicas
        $revisiones_pendientes = RevisionCurso::where('id_curso_activo', $id)
            ->where('estado', 'pendiente')
            ->count();

        $h_pdf_silabo = (file_exists(public_path("uploads/silabos/silabo_curso_{$id}.pdf")) || !empty($curso->planEstudio->fecha_descriptor_pdf)) ? 1 : 0;

        return view('mis_cursos.ver', compact(
            'curso', 
            'rubros', 
            'alumnos', 
            'notas', 
            'facturas', 
            'recursos_drive', 
            'revisiones_pendientes',
            'es_admin',
            'h_pdf_silabo'
        ));
    }

    /**
     * Guarda las calificaciones de los alumnos.
     */
    public function guardarNotas(Request $request, $id)
    {
        $curso = CursoActivo::findOrFail($id);

        $es_admin = (Auth::user()->id_rol == 1);
        $es_prof_titular = (Auth::id() == $curso->id_profesor);
        $es_docente = (Auth::user()->id_rol == 4 || Auth::user()->id_rol == 2);
        $es_registro = !empty(Auth::user()->ver_menu_registro);

        if (!$es_admin && !$es_prof_titular && !$es_docente && !$es_registro) {
            return redirect()->route('mis_cursos.ver', $id)->with('error', 'No tienes permisos para modificar las calificaciones de este curso.');
        }

        if ((int)($curso->check_acta ?? 0) === 1) {
            return redirect()->route('mis_cursos.ver', $id)->with('error', 'El acta de este curso ya se encuentra sellada y no permite modificar calificaciones.');
        }

        $notas_parciales = $request->input('notas_parciales', []);

        foreach ($notas_parciales as $id_matricula => $rubros) {
            $nota_final = 0.0;
            $tiene_alguna = false;
            foreach ($rubros as $id_rubro => $valor) {
                if ($valor !== null && $valor !== '') {
                    $valor_num = floatval($valor);
                    $check = DB::table('notas_rubros')
                        ->where('id_matricula', $id_matricula)
                        ->where('id_rubro', $id_rubro)
                        ->first();

                    if ($check) {
                        DB::table('notas_rubros')
                            ->where('id_nota_rubro', $check->id_nota_rubro)
                            ->update(['calificacion_obtenida' => $valor_num]);
                    } else {
                        DB::table('notas_rubros')->insert([
                            'id_matricula' => $id_matricula,
                            'id_rubro' => $id_rubro,
                            'calificacion_obtenida' => $valor_num
                        ]);
                    }
                    $nota_final += $valor_num;
                    $tiene_alguna = true;
                }
            }

            if ($tiene_alguna) {
                $nota_final = round($nota_final, 0, PHP_ROUND_HALF_UP);
                // Actualizar nota final en matricula
                DB::table('matriculas')
                    ->where('id_matricula', $id_matricula)
                    ->where('id_curso_activo', $id)
                    ->update(['calificacion' => $nota_final]);
            }
        }

        return redirect()->route('mis_cursos.ver', $id)->with('success', 'Calificaciones guardadas con éxito.');
    }

    /**
     * Envía de forma individual la calificación al estudiante por correo.
     */
    public function enviarNotaIndividual(Request $request, $id)
    {
        $curso = CursoActivo::findOrFail($id);

        $es_admin = (Auth::user()->id_rol == 1);
        $es_prof_titular = (Auth::id() == $curso->id_profesor);
        $es_docente = (Auth::user()->id_rol == 4 || Auth::user()->id_rol == 2);
        $es_registro = !empty(Auth::user()->ver_menu_registro);

        if (!$es_admin && !$es_prof_titular && !$es_docente && !$es_registro) {
            return response()->json(['success' => false, 'message' => 'No tienes permisos para enviar calificaciones de este curso.'], 403);
        }

        if ((int)($curso->check_acta ?? 0) === 1) {
            return response()->json(['success' => false, 'message' => 'El acta de este curso ya se encuentra sellada y no permite reenvíos individuales.'], 403);
        }

        $id_matricula = $request->input('id_matricula');

        // Obtener datos
        $matricula = DB::table('matriculas')
            ->join('usuarios', 'matriculas.id_estudiante', '=', 'usuarios.id')
            ->join('cursos_activos', 'matriculas.id_curso_activo', '=', 'cursos_activos.id_curso_activo')
            ->join('plan_estudios', 'cursos_activos.id_plan', '=', 'plan_estudios.id_plan')
            ->where('matriculas.id_matricula', $id_matricula)
            ->where('matriculas.id_curso_activo', $id)
            ->select('usuarios.email', 'usuarios.nombre', 'usuarios.apellidos', 'matriculas.calificacion', 'matriculas.id_curso_activo', 'cursos_activos.id_plan', 'plan_estudios.materia', 'plan_estudios.codigo')
            ->first();

        if (!$matricula) {
            return response()->json(['success' => false, 'message' => 'Matrícula no encontrada.']);
        }

        if ($matricula->calificacion === null) {
            return response()->json(['success' => false, 'message' => 'El estudiante aún no tiene nota calificada.']);
        }

        // Obtener rubros del sílabo
        $rubros = DB::table('silabo_evaluacion')
            ->join('silabos', 'silabo_evaluacion.id_silabo', '=', 'silabos.id_silabo')
            ->where('silabos.id_plan', $matricula->id_plan)
            ->select('silabo_evaluacion.id_evaluacion as id_rubro', 'silabo_evaluacion.rubro', 'silabo_evaluacion.porcentaje')
            ->get();

        // Obtener notas parciales del alumno
        $notas_db = DB::table('notas_rubros')
            ->where('id_matricula', $id_matricula)
            ->get()
            ->pluck('calificacion_obtenida', 'id_rubro');

        // Construir desglose
        $gradeDetails = [];
        foreach ($rubros as $r) {
            $gradeDetails[] = [
                'rubro' => $r->rubro,
                'porcentaje' => $r->porcentaje,
                'calificacion' => $notas_db[$r->id_rubro] ?? 'N/A'
            ];
        }

        $cursoNombre = $matricula->materia . " (" . $matricula->codigo . ")";
        $destinatarioNombre = $matricula->nombre . " " . $matricula->apellidos;

        try {
            Mail::to($matricula->email)->send(new GradeMail(
                $destinatarioNombre,
                $cursoNombre,
                round((float)$matricula->calificacion, 0, PHP_ROUND_HALF_UP),
                $gradeDetails
            ));

            // Registrar envío
            DB::table('matriculas')
                ->where('id_matricula', $id_matricula)
                ->update([
                    'email_enviado' => 1,
                    'fecha_envio_email' => Carbon::now()
                ]);

            // Automatización: Marcar check_calificaciones en curso
            DB::table('cursos_activos')
                ->where('id_curso_activo', $matricula->id_curso_activo)
                ->update(['check_calificaciones' => 1]);

            return response()->json(['success' => true, 'message' => 'Correo enviado correctamente a ' . $matricula->email]);

        } catch (\Throwable $th) {
            return response()->json(['success' => false, 'message' => 'Error al enviar: ' . $th->getMessage()]);
        }
    }

    /**
     * Sube factura docente de cobro.
     */
    public function subirFactura(Request $request, $id)
    {
        $request->validate([
            'numero_factura' => 'required|string|max:100',
            'monto' => 'required|numeric|min:1',
            'moneda' => 'required|in:CRC,USD',
            'factura_archivo' => 'required|file|mimes:pdf,xml|max:5120'
        ]);

        $curso = CursoActivo::findOrFail($id);

        if ($request->hasFile('factura_archivo')) {
            $file = $request->file('factura_archivo');
            $filename = time() . '_' . preg_replace("/[^A-Z0-9._-]/i", "_", $file->getClientOriginalName());
            
            $file->move(public_path('uploads/facturas'), $filename);
            $filePath = 'uploads/facturas/' . $filename;

            FacturaProfesor::create([
                'id_curso_activo' => $id,
                'id_profesor' => $curso->id_profesor,
                'numero_factura' => $request->numero_factura,
                'monto' => $request->monto,
                'moneda' => $request->moneda,
                'archivo_ruta' => $filePath,
                'fecha_subida' => Carbon::now(),
                'estado_revision' => 'pendiente'
            ]);

            return response()->json(['success' => true, 'message' => 'Factura registrada con éxito.']);
        }

        return response()->json(['success' => false, 'message' => 'Error al cargar el archivo de factura.']);
    }

    /**
     * Elimina una factura de cobro.
     */
    public function eliminarFactura(Request $request, $id)
    {
        $factura_id = $request->input('id_factura_eliminar');
        $factura = FacturaProfesor::where('id_curso_activo', $id)->findOrFail($factura_id);
        
        $filePath = public_path($factura->archivo_ruta);
        if (file_exists($filePath)) {
            unlink($filePath);
        }

        $factura->delete();

        return redirect()->route('mis_cursos.ver', $id)->with('success', 'Factura de cobro eliminada.');
    }

    /**
     * Resuelve la cantidad de semanas del curso según su plan de estudios o fechas del grupo.
     */
    protected function resolverNumeroSemanas(CursoActivo $curso, int $default = 15): int
    {
        $duracionRaw = (string) ($curso->planEstudio->duracion ?? '');
        $semanas = (int) preg_replace('/[^0-9]/', '', $duracionRaw);
        if ($semanas > 0) {
            return min(52, $semanas);
        }
        if ($curso->fecha_inicio && $curso->fecha_final) {
            $dias = $curso->fecha_inicio->diffInDays($curso->fecha_final) + 1;
            if ($dias > 0) {
                return min(52, max(1, (int) ceil($dias / 7)));
            }
        }
        return $default;
    }

    /**
     * Genera el calendario base de sesiones según las semanas del curso y su fecha/horario.
     */
    protected function generarCronogramaBase(CursoActivo $curso, bool $modoSilabo = false): array
    {
        $numSemanas = $this->resolverNumeroSemanas($curso);
        $fecha_inicio = $curso->fecha_inicio ? $curso->fecha_inicio->format('Y-m-d') : date('Y-m-d');
        $horario_dia = explode(' ', trim((string) $curso->horario))[0] ?? 'Lunes';

        $dias_map = [
            'Lunes' => 'Monday', 'Martes' => 'Tuesday', 'Miércoles' => 'Wednesday', 'Miercoles' => 'Wednesday',
            'Jueves' => 'Thursday', 'Viernes' => 'Friday', 'Sábado' => 'Saturday', 'Sabado' => 'Saturday', 'Domingo' => 'Sunday'
        ];
        $dia_ingles = $dias_map[$horario_dia] ?? 'Monday';

        $start_date = new Carbon($fecha_inicio);
        if ($start_date->format('l') !== $dia_ingles) {
            $start_date->modify("next $dia_ingles");
        }

        $items = [];
        for ($w = 1; $w <= $numSemanas; $w++) {
            if ($modoSilabo) {
                $items[] = (object) [
                    'id_cronograma' => -$w,
                    'semana' => (string) $w,
                    'fecha' => $start_date->format('Y-m-d'),
                    'actividad' => '',
                    'tareas' => '',
                    'modalidad_trabajo' => 'Asincrónico',
                    'actividades_moodle' => ''
                ];
            } else {
                $items[] = (object) [
                    'id_cronograma' => -$w,
                    'semana' => (string) $w,
                    'fecha' => $start_date->format('Y-m-d'),
                    'actividad' => 'Sesión de clase ordinaria número ' . $w,
                    'tareas' => 'Lectura estándar semana ' . $w
                ];
            }
            $start_date->addWeek();
        }

        return $items;
    }

    /**
     * Muestra el panel de registro de asistencia de estudiantes.
     */
    public function verAsistencia(Request $request, $id)
    {
        $es_admin = (Auth::user()->id_rol == 1);
        $usuario_id = Auth::id();

        // Obtener el curso activo
        $query = CursoActivo::with(['planEstudio', 'profesor']);
        if (!$es_admin) {
            $query->where('id_profesor', $usuario_id);
        }
        $curso = $query->findOrFail($id);
        $materia = $curso->planEstudio->materia;

        // 1. Obtener Cronograma del Sílabo
        $silabo = DB::table('silabos')
            ->where('id_plan', $curso->id_plan)
            ->orderBy('fecha_creacion', 'desc')
            ->first();

        $cronograma = [];
        if ($silabo) {
            $cronograma = DB::table('silabo_cronograma')
                ->where('id_silabo', $silabo->id_silabo)
                ->orderByRaw('CAST(semana AS UNSIGNED) ASC')
                ->get()
                ->toArray();
        }

        // Auto-generar calendario según duración en semanas si cronograma está vacío
        if (empty($cronograma)) {
            $cronograma = $this->generarCronogramaBase($curso, false);
        }

        // Convertir cronograma items a arrays standarizado
        $cronograma = array_map(function($item) {
            return (array)$item;
        }, $cronograma);

        // Determinar semana activa
        $semana_activa = $request->get('semana');
        $fecha_clase_activa = null;
        $actividad_activa = '';

        if (!$semana_activa) {
            $fecha_hoy = date('Y-m-d');
            foreach ($cronograma as $crono) {
                if ($crono['fecha'] === $fecha_hoy) {
                    $semana_activa = $crono['semana'];
                    $fecha_clase_activa = $crono['fecha'];
                    $actividad_activa = $crono['actividad'];
                    break;
                }
            }
            if (!$semana_activa && !empty($cronograma)) {
                $semana_activa = $cronograma[0]['semana'];
                $fecha_clase_activa = $cronograma[0]['fecha'];
                $actividad_activa = $cronograma[0]['actividad'];
            }
        } else {
            foreach ($cronograma as $crono) {
                if ($crono['semana'] === $semana_activa) {
                    $fecha_clase_activa = $crono['fecha'];
                    $actividad_activa = $crono['actividad'];
                    break;
                }
            }
        }

        // Buscar tarea de base de datos vinculada
        $patron_titulo = "Clase " . $semana_activa . " - " . $materia . "%";
        $tarea = DB::table('tareas')
            ->where('id_curso_activo', $id)
            ->where('titulo', 'like', $patron_titulo)
            ->first();

        // Obtener estudiantes
        $estudiantes = DB::table('matriculas')
            ->join('usuarios', 'matriculas.id_estudiante', '=', 'usuarios.id')
            ->where('matriculas.id_curso_activo', $id)
            ->where('usuarios.id', '!=', $curso->id_profesor)
            ->select('usuarios.id as id_estudiante', 'usuarios.nombre', 'usuarios.apellidos', 'usuarios.cedula')
            ->orderBy('usuarios.apellidos', 'asc')
            ->get();

        // Cargar asistencias
        $asistencias_cargadas = [];
        if ($tarea) {
            $asistencias_db = DB::table('asistencias')
                ->where('id_tarea', $tarea->id)
                ->get();
            foreach ($asistencias_db as $a) {
                $asistencias_cargadas[$a->id_estudiante] = $a->estado;
            }
        }

        return view('mis_cursos.asistencia', compact(
            'curso',
            'cronograma',
            'semana_activa',
            'fecha_clase_activa',
            'actividad_activa',
            'estudiantes',
            'asistencias_cargadas',
            'es_admin'
        ));
    }

    /**
     * Guarda la asistencia del estudiante de una sesión.
     */
    public function registrarAsistencia(Request $request, $id)
    {
        $semana = $request->input('semana_activa');
        $fecha = $request->input('fecha_clase_activa');
        $asistencias = $request->input('asistencias', []);

        $curso = CursoActivo::with('planEstudio')->findOrFail($id);
        $materia = $curso->planEstudio->materia;

        // Buscar o crear tarea de base de datos
        $patron_titulo = "Clase " . $semana . " - " . $materia . "%";
        $tarea = DB::table('tareas')
            ->where('id_curso_activo', $id)
            ->where('titulo', 'like', $patron_titulo)
            ->first();

        DB::beginTransaction();
        try {
            if (!$tarea) {
                $titulo = "Clase " . $semana . " - " . $materia . " (" . Carbon::parse($fecha)->format('d/m/Y') . ")";
                $descripcion = "Registro de asistencia correspondiente a la Clase N° " . $semana;
                
                $tarea_id = DB::table('tareas')->insertGetId([
                    'titulo' => $titulo,
                    'descripcion' => $descripcion,
                    'prioridad' => 'baja',
                    'id_creador' => $curso->id_profesor,
                    'fecha_creacion' => $fecha,
                    'fecha_vencimiento' => $fecha,
                    'id_curso_activo' => $id,
                    'estado' => 'pendiente'
                ]);
            } else {
                $tarea_id = $tarea->id;
            }

            foreach ($asistencias as $id_estudiante => $estado) {
                $check = DB::table('asistencias')
                    ->where('id_tarea', $tarea_id)
                    ->where('id_estudiante', $id_estudiante)
                    ->first();

                if ($check) {
                    DB::table('asistencias')
                        ->where('id_asistencia', $check->id_asistencia)
                        ->update(['estado' => $estado]);
                } else {
                    DB::table('asistencias')->insert([
                        'id_tarea' => $tarea_id,
                        'id_estudiante' => $id_estudiante,
                        'estado' => $estado
                    ]);
                }
            }

            DB::commit();
            return redirect()->route('mis_cursos.asistencia', [$id, 'semana' => $semana])->with('success', 'Asistencia registrada con éxito.');

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->route('mis_cursos.asistencia', [$id, 'semana' => $semana])->with('error', 'Error al guardar asistencia: ' . $e->getMessage());
        }
    }

    /**
     * Endpoint para sincronizar matrícula de estudiantes desde Moodle (cURL bridge).
     */
    public function sincronizarEstudiantes(Request $request, $id)
    {
        $key = $request->input('key');
        $id_moodle = $request->input('id_moodle');

        $masterKey = config('cliente.moodle_key', 'cefi2026');
        if ($key !== $masterKey && $key !== 'unela2026') {
            return response()->json(['success' => false, 'message' => 'Palabra clave de validación incorrecta o ausente.']);
        }

        $curso = CursoActivo::findOrFail($id);

        // Guardar ID Moodle en el curso
        $curso->update(['id_moodle' => $id_moodle]);

        $auth_token = config('services.moodle.token', '');
        $bridge_url = rtrim(config('cliente.campus_virtual', 'https://virtual.cefi.cr'), '/') . '/webservice/moodle_bridge.php';

        try {
            $response = Http::timeout(30)->get($bridge_url, [
                'token' => $auth_token,
                'courseid' => $id_moodle,
                'action' => 'get_users'
            ]);

            if ($response->failed()) {
                return response()->json(['success' => false, 'message' => 'Error al conectar con Moodle Bridge.']);
            }

            $bridge_res = $response->json();
            if (!$bridge_res || !isset($bridge_res['success']) || !$bridge_res['success']) {
                return response()->json(['success' => false, 'message' => $bridge_res['message'] ?? 'Error desconocido']);
            }

            $moodle_users = $bridge_res['users'] ?? [];
            $actualizados = 0;
            $creados = 0;
            $matriculados = 0;
            $omitidos_profesores = 0;
            $ids_procesados = [];

            // Obtener ID de rol miembro / estudiante
            $default_id_rol = DB::table('roles')
                ->where('nombre', 'Estudiante')
                ->orWhere('nombre', 'Miembro')
                ->value('id') ?? 3;

            foreach ($moodle_users as $m_user) {
                $email = trim($m_user['email'] ?? '');
                if (empty($email)) continue;

                $firstname = trim($m_user['firstname'] ?? '');
                $lastname = trim($m_user['lastname'] ?? '');
                $idnumber = trim($m_user['idnumber'] ?? '');
                $moodle_role = $m_user['role'] ?? 'student';

                if (empty($idnumber)) {
                    $idnumber = 'M-' . $m_user['id'];
                }

                // Omitir profesores en Moodle
                if (in_array($moodle_role, ['editingteacher', 'teacher', 'manager', 'coursecreator'])) {
                    $omitidos_profesores++;
                    // Borrar matricula de este usuario si existía como alumno
                    $u_id = DB::table('usuarios')->where('email', $email)->value('id');
                    if ($u_id) {
                        DB::table('matriculas')->where('id_estudiante', $u_id)->where('id_curso_activo', $id)->delete();
                    }
                    continue;
                }

                // Buscar usuario en BPM
                $user_db = Usuario::where('id_moodle', $m_user['id'])->first();
                if (!$user_db) {
                    $user_db = Usuario::where('email', $email)->first();
                }

                if ($user_db) {
                    if ($user_db->id === $curso->id_profesor) {
                        $omitidos_profesores++;
                        DB::table('matriculas')->where('id_estudiante', $user_db->id)->where('id_curso_activo', $id)->delete();
                        continue;
                    }

                    $user_db->update([
                        'nombre' => $firstname,
                        'apellidos' => $lastname,
                        'id_moodle' => $m_user['id'],
                        'origen' => 'moodle'
                    ]);
                    $actualizados++;
                    $id_usuario_bpm = $user_db->id;
                } else {
                    $dummy_pass = password_hash(bin2hex(random_bytes(10)), PASSWORD_BCRYPT);
                    $new_u = Usuario::create([
                        'id_moodle' => $m_user['id'],
                        'nombre' => $firstname,
                        'apellidos' => $lastname,
                        'email' => $email,
                        'cedula' => $idnumber,
                        'password' => $dummy_pass,
                        'id_rol' => $default_id_rol,
                        'origen' => 'moodle'
                    ]);
                    $id_usuario_bpm = $new_u->id;
                    $creados++;
                }

                if ($id_usuario_bpm > 0) {
                    $ids_procesados[] = $id_usuario_bpm;
                    
                    // Matricular
                    $check_mat = DB::table('matriculas')
                        ->where('id_estudiante', $id_usuario_bpm)
                        ->where('id_curso_activo', $id)
                        ->first();

                    if (!$check_mat) {
                        DB::table('matriculas')->insert([
                            'id_estudiante' => $id_usuario_bpm,
                            'id_curso_activo' => $id
                        ]);
                        $matriculados++;
                    }
                }
            }

            // Limpieza final de matriculados
            $eliminados = 0;
            if (!empty($ids_procesados)) {
                $eliminados = DB::table('matriculas')
                    ->where('id_curso_activo', $id)
                    ->whereNotIn('id_estudiante', $ids_procesados)
                    ->delete();
            }

            // Marcar hitos en curso
            $curso->update([
                'check_moodle' => 1,
                'check_estudiantes' => 1
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Sincronización de curso completada.',
                'details' => [
                    'moodle_total' => count($moodle_users),
                    'usuarios_creados' => $creados,
                    'usuarios_actualizados' => $actualizados,
                    'nuevas_matriculas' => $matriculados,
                    'profesores_omitidos' => $omitidos_profesores,
                    'estudiantes_eliminados' => $eliminados
                ]
            ]);

        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'Fallo al sincronizar: ' . $e->getMessage()]);
        }
    }

    /**
     * Endpoint para sincronizar calificaciones de estudiantes desde Moodle (Gradebook).
     */
    public function sincronizarNotasMoodle(Request $request, $id)
    {
        $curso = CursoActivo::findOrFail($id);

        $es_admin = (Auth::user()->id_rol == 1);
        $es_prof_titular = (Auth::id() == $curso->id_profesor);
        $es_docente = (Auth::user()->id_rol == 4 || Auth::user()->id_rol == 2);

        if (!$es_admin && !$es_prof_titular && !$es_docente) {
            return response()->json([
                'success' => false,
                'message' => 'No tienes permisos para sincronizar las calificaciones de este curso.'
            ], 403);
        }

        if ((int)($curso->check_acta ?? 0) === 1) {
            return response()->json([
                'success' => false,
                'message' => 'El acta de este curso ya se encuentra sellada y no permite sincronizar calificaciones.'
            ], 403);
        }

        try {
            $confirmarFaltantes = ($request->input('confirmar_faltantes') === '1');
            $omitirFaltantes = ($request->input('omitir_faltantes') === '1');
            $resultado = \App\Services\MoodleGradebookService::sincronizar((int)$id, $confirmarFaltantes, $omitirFaltantes);

            if (!empty($resultado['needs_enrollment'])) {
                return response()->json([
                    'success' => false,
                    'needs_enrollment' => true,
                    'faltantes' => $resultado['faltantes'] ?? [],
                    'message' => 'Se detectaron estudiantes en Moodle que no están matriculados en Inbox.'
                ]);
            }

            return response()->json([
                'success' => true,
                'message' => '¡Sincronización completada con éxito! Se procesaron las calificaciones de ' . $resultado['total_procesados'] . ' estudiante(s) desde Moodle Virtual.',
                'total_procesados' => $resultado['total_procesados'],
                'notas_insertadas' => $resultado['notas_insertadas'],
                'matriculados_auto' => $resultado['matriculados_auto'] ?? 0,
                'detalles' => $resultado['detalles']
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ]);
        }
    }

    /**
     * Lista categorías disponibles en Moodle para el selector de sincronización.
     */
    public function getMoodleCategories()
    {
        return response()->json(\App\Services\MoodleCourseSyncService::getCategories());
    }

    /**
     * Sincroniza la estructura completa del curso hacia Moodle paso a paso (init / week).
     */
    public function sincronizarMoodle(Request $request, $id)
    {
        $es_admin = (Auth::user()->id_rol == 1);
        if (!$es_admin) {
            return response()->json(['success' => false, 'message' => 'Acceso denegado. Se requieren permisos de administración.'], 403);
        }

        $key = trim((string) $request->input('key', ''));
        $validKey = (string) config('cliente.moodle_key', 'cefi2026');
        if (strcasecmp($key, $validKey) !== 0 && strcasecmp($key, 'unela2026') !== 0 && strcasecmp($key, 'cefi2026') !== 0) {
            return response()->json(['success' => false, 'message' => 'Palabra clave de validación incorrecta o ausente.']);
        }

        $step = (string) $request->input('step', 'init');
        if ($step === 'init') {
            $categoryId = (int) $request->input('category_id', 1);
            return response()->json(\App\Services\MoodleCourseSyncService::initCourse((int) $id, $categoryId));
        }

        if ($step === 'week') {
            $weekIdx = (int) $request->input('week_idx', 0);
            return response()->json(\App\Services\MoodleCourseSyncService::syncWeek((int) $id, $weekIdx));
        }

        if ($step === 'qa') {
            $moodleId = (int) $request->input('moodle_id', 0);
            return response()->json(\App\Services\MoodleCourseSyncService::testCourseQa((int) $id, $moodleId));
        }

        return response()->json(['success' => false, 'message' => 'Paso de sincronización inválido.']);
    }

    /**
     * Endpoint para listar revisiones académicas.
     */
    public function listarRevisiones($id)
    {
        $revisiones = RevisionCurso::with(['creador', 'resolutor'])
            ->where('id_curso_activo', $id)
            ->orderBy('id', 'desc')
            ->get();

        $data = [];
        foreach ($revisiones as $rev) {
            $data[] = [
                'id' => $rev->id,
                'sugerencia' => $rev->sugerencia,
                'captura_pantalla' => $rev->captura_pantalla ? asset($rev->captura_pantalla) : null,
                'estado' => $rev->estado,
                'fecha_creacion' => $rev->fecha_creacion ? $rev->fecha_creacion->format('d/m/Y g:i a') : '-',
                'creador' => $rev->creador->nombre ?? 'Académico',
                'fecha_resolucion' => $rev->fecha_resolucion ? $rev->fecha_resolucion->format('d/m/Y g:i a') : '-',
                'resolutor' => $rev->resolutor->nombre ?? 'N/A'
            ];
        }

        return response()->json(['success' => true, 'data' => $data]);
    }

    /**
     * Endpoint para crear sugerencia o revisión.
     */
    public function guardarRevision(Request $request, $id)
    {
        if (Auth::user()->id_rol != 1) {
            return response()->json(['success' => false, 'message' => 'No autorizado']);
        }

        $request->validate([
            'sugerencia' => 'required|string'
        ]);

        $filePath = null;
        if ($request->hasFile('captura')) {
            $file = $request->file('captura');
            $filename = time() . '_' . preg_replace("/[^A-Z0-9._-]/i", "_", $file->getClientOriginalName());
            $file->move(public_path('uploads/revisiones'), $filename);
            $filePath = 'uploads/revisiones/' . $filename;
        }

        RevisionCurso::create([
            'id_curso_activo' => $id,
            'sugerencia' => $request->sugerencia,
            'captura_pantalla' => $filePath,
            'estado' => 'pendiente',
            'fecha_creacion' => Carbon::now(),
            'creado_por' => Auth::id()
        ]);

        $emailEnviado = false;
        $whatsappEnviado = false;
        $whatsappSinNumero = false;

        $curso = CursoActivo::with(['planEstudio', 'profesor'])->find($id);
        if ($curso && $curso->profesor) {
            $prof = $curso->profesor;
            $profNombre = trim(($prof->nombre ?? '') . ' ' . ($prof->apellidos ?? ''));
            $codigo = $curso->planEstudio->codigo ?? '';
            $materia = $curso->planEstudio->materia ?? 'Curso';
            $materiaLabel = trim(($codigo ? $codigo . ' - ' : '') . $materia);
            $periodoLabel = $curso->periodo ?? '';
            $cursoUrl = url('/mis-cursos/' . $id);
            $institucion = ClienteService::nombre();
            $sugerenciaText = (string)$request->sugerencia;

            // 1. Enviar notificación por correo electrónico al profesor
            if (!empty($prof->email) && filter_var($prof->email, FILTER_VALIDATE_EMAIL)) {
                try {
                    $obsHtml = nl2br(e($sugerenciaText));
                    $profHtml = e($profNombre ?: 'Profesor(a)');
                    $matHtml = e($materiaLabel);
                    $perHtml = e($periodoLabel);
                    $instHtml = e($institucion);

                    $html = "
                    <div style='font-family: Arial, sans-serif; color: #333; max-width: 620px; margin: 0 auto; border: 1px solid #e2e8f0; border-radius: 10px; overflow: hidden;'>
                        <div style='background: #0d3b66; color: #ffffff; padding: 18px 24px;'>
                            <h2 style='margin: 0; font-size: 18px;'>Supervisión Académica — {$instHtml}</h2>
                        </div>
                        <div style='padding: 22px 24px; background: #ffffff;'>
                            <p style='margin-top: 0;'>Estimado(a) <strong>{$profHtml}</strong>,</p>
                            <p>Se ha registrado una nueva observación o recomendación académica para su curso:</p>
                            <div style='background: #f8fafc; border-left: 4px solid #0d3b66; padding: 12px 16px; margin: 14px 0; border-radius: 4px;'>
                                <p style='margin: 0 0 6px 0;'><strong>Curso:</strong> {$matHtml}</p>
                                <p style='margin: 0;'><strong>Período:</strong> {$perHtml}</p>
                            </div>
                            <p style='margin-bottom: 6px;'><strong>Detalle de la observación:</strong></p>
                            <div style='background: #fffbeb; border: 1px solid #fde68a; padding: 14px; border-radius: 6px; color: #1e293b;'>
                                {$obsHtml}
                            </div>
                            <p style='margin-top: 20px;'>
                                <a href='{$cursoUrl}' style='display: inline-block; background: #0d6efd; color: #ffffff; text-decoration: none; padding: 10px 18px; border-radius: 6px; font-weight: bold;'>Revisar y marcar como resuelta</a>
                            </p>
                            <p style='font-size: 12px; color: #64748b; margin-top: 22px; margin-bottom: 0;'>
                                Este es un mensaje automático del Sistema Inbox {$instHtml}.
                            </p>
                        </div>
                    </div>";

                    $asunto = "Nueva Observación Académica: {$materiaLabel}";
                    Mail::html($html, function ($message) use ($prof, $asunto, $filePath) {
                        $message->to($prof->email)->subject($asunto);
                        if (!empty($filePath)) {
                            $absCap = public_path($filePath);
                            if (file_exists($absCap)) {
                                $message->attach($absCap);
                            }
                        }
                    });
                    $emailEnviado = true;
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Error enviando email de revisión académica: ' . $e->getMessage());
                }
            }

            // 2. Enviar notificación por WhatsApp vía n8n al profesor
            if (!empty($prof->telefono)) {
                try {
                    $waMsg = "📋 *{$institucion} - Supervisión Académica*\n\n"
                        . "Estimado(a) profesor(a) *" . ($profNombre ?: 'Docente') . "*,\n\n"
                        . "Se ha registrado una nueva observación en su curso:\n"
                        . "📚 *Curso:* {$materiaLabel}\n"
                        . ($periodoLabel ? "📅 *Período:* {$periodoLabel}\n" : "")
                        . "\n📝 *Observación:*\n{$sugerenciaText}\n\n"
                        . "🔗 *Revisar en Inbox:*\n{$cursoUrl}";

                    $waRes = WhatsAppService::sendTo($prof->telefono, $waMsg, null, [
                        'tipo' => 'general',
                        'id_curso' => $id,
                    ]);
                    $whatsappEnviado = !empty($waRes['success']);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Error enviando WhatsApp de revisión académica: ' . $e->getMessage());
                }
            } else {
                $whatsappSinNumero = true;
            }
        }

        $canales = [];
        if ($emailEnviado) $canales[] = 'correo';
        if ($whatsappEnviado) $canales[] = 'WhatsApp';
        $extraMsg = !empty($canales)
            ? ' Notificación enviada por ' . implode(' y ', $canales) . '.'
            : '';

        return response()->json([
            'success' => true,
            'message' => 'Observación guardada.' . $extraMsg,
            'email_enviado' => $emailEnviado,
            'whatsapp_enviado' => $whatsappEnviado,
            'whatsapp_sin_numero' => $whatsappSinNumero,
        ]);
    }

    /**
     * Endpoint para resolver revisión.
     */
    public function resolverRevision(Request $request)
    {
        $id = $request->input('id');
        $rev = RevisionCurso::findOrFail($id);

        $rev->update([
            'estado' => 'resuelto',
            'fecha_resolucion' => Carbon::now(),
            'resuelto_por' => Auth::id()
        ]);

        // Verificar si quedan pendientes
        $pendientes = RevisionCurso::where('id_curso_activo', $rev->id_curso_activo)
            ->where('estado', 'pendiente')
            ->count();

        return response()->json([
            'success' => true, 
            'message' => 'Recomendación marcada como solucionada.',
            'todo_resuelto' => ($pendientes == 0)
        ]);
    }

    /**
     * Endpoint para eliminar sugerencia.
     */
    public function eliminarRevision(Request $request)
    {
        if (Auth::user()->id_rol != 1) {
            return response()->json(['success' => false, 'message' => 'No autorizado']);
        }

        $id = $request->input('id');
        $rev = RevisionCurso::findOrFail($id);

        if ($rev->captura_pantalla) {
            $filePath = public_path($rev->captura_pantalla);
            if (file_exists($filePath)) {
                unlink($filePath);
            }
        }

        $rev->delete();

        return response()->json(['success' => true, 'message' => 'Observación eliminada.']);
    }

    /**
     * Muestra la pantalla de bienvenida/cortina.
     */
    public function verCortina($id, Request $request)
    {
        $es_admin = (Auth::user()->id_rol == 1);
        $usuario_id = Auth::id();
        $query = CursoActivo::with('planEstudio.programa', 'profesor');
        if (!$es_admin) {
            $query->where('id_profesor', $usuario_id);
        }
        $curso = $query->findOrFail($id);
        $countdown_minutes = (int)$request->get('minutes', 5);

        return view('mis_cursos.cortina', compact('curso', 'countdown_minutes'));
    }

    /**
     * Muestra el creador de portadas.
     */
    public function verCrearPortada($id)
    {
        $es_admin = (Auth::user()->id_rol == 1);
        $usuario_id = Auth::id();
        $query = CursoActivo::with('planEstudio.programa', 'profesor');
        if (!$es_admin) {
            $query->where('id_profesor', $usuario_id);
        }
        $curso = $query->findOrFail($id);

        $id_programa_curso = $curso->planEstudio->id_programa ?? 0;
        $categoria_curso = $curso->planEstudio->programa->categoria ?? '';

        // Cargar recursos de biblioteca ordenados por relevancia para este curso
        $biblioteca_imgs = DB::table('recursos_corporativos as rc')
            ->leftJoin('programas as p', 'rc.id_programa', '=', 'p.id_programa')
            ->select('rc.*', 'p.nombre_programa', 'p.categoria as programa_categoria')
            ->orderByRaw('(rc.id_programa = ? AND rc.id_programa > 0) DESC', [$id_programa_curso])
            ->orderByRaw("(p.categoria = ? AND p.categoria != '') DESC", [$categoria_curso])
            ->orderBy('rc.id', 'desc')
            ->get();

        // Calcular formato de cuatrimestre y año sugerido (ej: IIIC 2026)
        $periodo_raw = $curso->periodo ?? '';
        $cuat_num = 1;
        if (stripos($periodo_raw, 'II ') !== false || stripos($periodo_raw, 'II C') !== false || stripos($periodo_raw, '2') !== false) $cuat_num = 2;
        if (stripos($periodo_raw, 'III') !== false || stripos($periodo_raw, '3') !== false) $cuat_num = 3;
        $romanos = [1 => 'I', 2 => 'II', 3 => 'III'];
        $rom = $romanos[$cuat_num] ?? 'I';
        $anio_c = $curso->fecha_inicio ? Carbon::parse($curso->fecha_inicio)->format('Y') : date('Y');
        $periodo_texto_default = $rom . 'C ' . $anio_c;

        $imagen_inicial_ruta = "";
        $imagen_inicial_ruta_moodle = "";

        // 1. Buscar mejor coincidencia para Portada Principal
        foreach ($biblioteca_imgs as $img_lib) {
            $tipo = $img_lib->categoria_academica ?? 'portada';
            $nombre_lower = strtolower(($img_lib->nombre ?? '') . ' ' . ($img_lib->nombre_archivo ?? ''));
            $es_portada = ($tipo === 'portada' || empty($tipo) || strpos($nombre_lower, 'portada') !== false);
            if ($es_portada && $tipo !== 'miniatura') {
                if (!empty($img_lib->id_programa) && $img_lib->id_programa == $id_programa_curso) {
                    $imagen_inicial_ruta = $img_lib->ruta_archivo;
                    break;
                }
                if (!empty($img_lib->programa_categoria) && $img_lib->programa_categoria === $categoria_curso) {
                    $imagen_inicial_ruta = $img_lib->ruta_archivo;
                    break;
                }
            }
        }
        if (empty($imagen_inicial_ruta)) {
            foreach ($biblioteca_imgs as $img_lib) {
                $tipo = $img_lib->categoria_academica ?? 'portada';
                if ($tipo === 'portada' || empty($tipo)) {
                    $imagen_inicial_ruta = $img_lib->ruta_archivo;
                    break;
                }
            }
        }

        // 2. Buscar mejor coincidencia para Miniatura Moodle
        foreach ($biblioteca_imgs as $img_lib) {
            $tipo = $img_lib->categoria_academica ?? '';
            $nombre_lower = strtolower(($img_lib->nombre ?? '') . ' ' . ($img_lib->nombre_archivo ?? ''));
            $es_miniatura = ($tipo === 'miniatura' || strpos($nombre_lower, 'miniatura') !== false || strpos($nombre_lower, 'moodle') !== false);
            
            if ($es_miniatura) {
                if (!empty($img_lib->id_programa) && $img_lib->id_programa == $id_programa_curso) {
                    $imagen_inicial_ruta_moodle = $img_lib->ruta_archivo;
                    break;
                }
                if (!empty($img_lib->programa_categoria) && $img_lib->programa_categoria === $categoria_curso) {
                    $imagen_inicial_ruta_moodle = $img_lib->ruta_archivo;
                    break;
                }
                if (empty($imagen_inicial_ruta_moodle) && empty($img_lib->id_programa)) {
                    $imagen_inicial_ruta_moodle = $img_lib->ruta_archivo;
                }
            }
        }
        if (empty($imagen_inicial_ruta_moodle)) {
            foreach ($biblioteca_imgs as $img_lib) {
                $tipo = $img_lib->categoria_academica ?? '';
                $nombre_lower = strtolower(($img_lib->nombre ?? '') . ' ' . ($img_lib->nombre_archivo ?? ''));
                if ($tipo === 'miniatura' || strpos($nombre_lower, 'miniatura') !== false) {
                    $imagen_inicial_ruta_moodle = $img_lib->ruta_archivo;
                    break;
                }
            }
        }

        $path_saved_portada = 'uploads/portadas/portada_curso_' . $id . '.png';
        $path_saved_moodle = 'uploads/portadas/miniatura_curso_' . $id . '.png';
        $existe_portada = file_exists(public_path($path_saved_portada));
        $existe_moodle = file_exists(public_path($path_saved_moodle));

        return view('mis_cursos.crear_portada', compact(
            'curso', 'biblioteca_imgs', 'periodo_texto_default',
            'imagen_inicial_ruta', 'imagen_inicial_ruta_moodle',
            'path_saved_portada', 'path_saved_moodle', 'existe_portada', 'existe_moodle'
        ));
    }

    /**
     * Guarda la portada y miniatura generadas por GD o Canvas y sincroniza con Moodle si aplica.
     */
    public function guardarPortada(Request $request, $id)
    {
        $curso = CursoActivo::findOrFail($id);

        if (!file_exists(public_path('uploads/portadas'))) {
            mkdir(public_path('uploads/portadas'), 0777, true);
        }

        // Si se envió mediante canvas Base64
        if ($request->has('portada_data') && $request->has('miniatura_data')) {
            $portadaData = preg_replace('#^data:image/\w+;base64,#i', '', $request->input('portada_data'));
            $portadaBytes = base64_decode($portadaData);
            file_put_contents(public_path('uploads/portadas/portada_curso_' . $id . '.png'), $portadaBytes);

            $miniaturaData = preg_replace('#^data:image/\w+;base64,#i', '', $request->input('miniatura_data'));
            $miniaturaBytes = base64_decode($miniaturaData);
            file_put_contents(public_path('uploads/portadas/miniatura_curso_' . $id . '.png'), $miniaturaBytes);
        }

        // Sincronizar automáticamente con Moodle si el curso ya existe en Moodle
        if ($curso->id_moodle > 0 && file_exists(public_path('uploads/portadas/miniatura_curso_' . $id . '.png'))) {
            $miniatura_base64 = base64_encode(file_get_contents(public_path('uploads/portadas/miniatura_curso_' . $id . '.png')));
            
            $bridge_img_url = rtrim(config('cliente.campus_virtual', 'https://virtual.cefi.cr'), '/') . '/webservice/moodle_bridge.php';
            try {
                Http::withoutVerifying()->timeout(15)->post($bridge_img_url, [
                    'token' => config('services.moodle.token', ''),
                    'action' => 'set_course_image',
                    'courseid' => $curso->id_moodle,
                    'image_base64' => $miniatura_base64,
                    'filename' => 'course_overview_' . $id . '.png'
                ]);
            } catch (\Throwable $e) {
                // Registro silencioso si la red externa falla
            }
        }

        // Actualizar hito
        $curso->update([
            'check_portada' => 1
        ]);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Portada y miniatura Moodle guardadas y sincronizadas con éxito.',
                'portada_url' => asset('uploads/portadas/portada_curso_' . $id . '.png'),
                'miniatura_url' => asset('uploads/portadas/miniatura_curso_' . $id . '.png')
            ]);
        }

        return redirect()->back()->with('success', '¡Portada y miniatura Moodle generadas, guardadas y sincronizadas con éxito!');
    }

    /**
     * Muestra la vista de notificaciones y avisos de clase.
     */
    public function verNotificacionesClase($id)
    {
        $es_admin = (Auth::user()->id_rol == 1);
        $usuario_id = Auth::id();
        $query = CursoActivo::with('planEstudio.programa', 'profesor');
        if (!$es_admin) {
            $query->where('id_profesor', $usuario_id);
        }
        $curso = $query->findOrFail($id);

        $silabo = DB::table('silabos')
            ->where('id_plan', $curso->id_plan)
            ->orderBy('fecha_creacion', 'desc')
            ->first();

        $cronograma = [];
        if ($silabo) {
            $cronograma = DB::table('silabo_cronograma')
                ->where('id_silabo', $silabo->id_silabo)
                ->orderByRaw('CAST(semana AS UNSIGNED) ASC')
                ->get()
                ->toArray();
        }

        // Auto-generar calendario según duración en semanas si cronograma está vacío
        if (empty($cronograma)) {
            $cronograma = $this->generarCronogramaBase($curso, false);
        }

        return view('mis_cursos.notificaciones_clase', compact('curso', 'cronograma'));
    }

    /**
     * Envía notificaciones / correos a todos los alumnos matriculados.
     */
    public function enviarNotificacionClase(Request $request, $id)
    {
        $request->validate([
            'asunto' => 'required|string|max:200',
            'mensaje' => 'required|string'
        ]);

        $curso = CursoActivo::findOrFail($id);

        $alumnos = DB::table('matriculas')
            ->join('usuarios', 'matriculas.id_estudiante', '=', 'usuarios.id')
            ->where('matriculas.id_curso_activo', $id)
            ->where('usuarios.id', '!=', $curso->id_profesor)
            ->select('usuarios.email', 'usuarios.nombre', 'usuarios.apellidos')
            ->get();

        if ($alumnos->isEmpty()) {
            return redirect()->back()->with('error', 'No hay estudiantes matriculados en este curso para enviar avisos.');
        }

        $enviados = 0;
        $fallados = 0;
        $asunto = $request->input('asunto');
        $cuerpo = $request->input('mensaje');

        foreach ($alumnos as $al) {
            try {
                Mail::raw($cuerpo, function ($message) use ($al, $asunto) {
                    $message->to($al->email)
                        ->subject($asunto);
                });
                $enviados++;
            } catch (\Throwable $th) {
                $fallados++;
            }
        }

        return redirect()->back()->with('success', "Avisos procesados. Enviados con éxito: {$enviados}. Fallados: {$fallados}.");
    }

    /**
     * Muestra la interfaz de gestión de sílabo.
     */
    public function verGestionarSilabo($id)
    {
        $es_admin = (Auth::user()->id_rol == 1);
        $usuario_id = Auth::id();
        $query = CursoActivo::with('planEstudio.programa', 'profesor');
        if (!$es_admin) {
            $query->where('id_profesor', $usuario_id);
        }
        $curso = $query->findOrFail($id);

        // Buscar sílabo activo (priorizar el del profesor del curso activo, luego el del usuario logueado)
        $silabo = DB::table('silabos')
            ->where('id_plan', $curso->id_plan)
            ->orderByRaw('(id_profesor = ?) DESC', [$curso->id_profesor])
            ->orderByRaw('(id_profesor = ?) DESC', [Auth::id()])
            ->orderBy('id_silabo', 'desc')
            ->first();

        $clonar_desde = (int) request()->query('clonar_desde', 0);
        $silabo_clonado_nombre = '';
        $id_silabo_origen = $silabo ? (int) $silabo->id_silabo : 0;

        if ($clonar_desde > 0) {
            $silaboClon = DB::table('silabos as s')
                ->join('plan_estudios as pe', 's.id_plan', '=', 'pe.id_plan')
                ->select('s.*', 'pe.codigo', 'pe.materia')
                ->where('s.id_silabo', $clonar_desde)
                ->first();
            if ($silaboClon) {
                $silabo = $silaboClon;
                $id_silabo_origen = $clonar_desde;
                $silabo_clonado_nombre = trim(($silaboClon->codigo ? $silaboClon->codigo . ' - ' : '') . ($silaboClon->materia ?? ''));
            }
        }

        $silabos_clonables = DB::table('silabos as s')
            ->join('plan_estudios as pe', 's.id_plan', '=', 'pe.id_plan')
            ->leftJoin('programas as p', 'pe.id_programa', '=', 'p.id_programa')
            ->select('s.id_silabo', 's.id_plan', 'pe.codigo', 'pe.materia', 'p.nombre_programa')
            ->where('s.id_silabo', '!=', $silabo && $clonar_desde === 0 ? (int) $silabo->id_silabo : 0)
            ->orderByRaw('(pe.id_programa = ?) DESC', [(int) ($curso->planEstudio->id_programa ?? 0)])
            ->orderBy('s.id_silabo', 'desc')
            ->limit(30)
            ->get();

        $cronograma = [];
        $evaluaciones = [];
        $rubricas = [];

        if ($id_silabo_origen > 0) {
            $cronograma = DB::table('silabo_cronograma')
                ->where('id_silabo', $id_silabo_origen)
                ->orderByRaw('CAST(semana AS UNSIGNED) ASC')
                ->get()
                ->toArray();

            $evaluaciones = DB::table('silabo_evaluacion')
                ->where('id_silabo', $id_silabo_origen)
                ->orderBy('id_evaluacion', 'asc')
                ->get()
                ->toArray();

            $rubricas = DB::table('silabo_rubricas')
                ->where('id_silabo', $id_silabo_origen)
                ->orderBy('codigo', 'asc')
                ->get()
                ->toArray();
        }

        // Auto-llenar según duración en semanas si está vacío
        if (empty($cronograma)) {
            $cronograma = $this->generarCronogramaBase($curso, true);
        }

        $revisiones_pendientes = DB::table('revisiones_curso')
            ->where('id_curso_activo', $id)
            ->where('estado', 'pendiente')
            ->count();

        return view('mis_cursos.gestionar_silabo', compact('curso', 'silabo', 'cronograma', 'evaluaciones', 'rubricas', 'revisiones_pendientes', 'es_admin', 'silabos_clonables', 'silabo_clonado_nombre'));
    }

    /**
     * Guarda el sílabo, cronograma y rúbricas.
     */
    public function guardarSilabo(Request $request, $id)
    {
        $curso = CursoActivo::findOrFail($id);

        DB::beginTransaction();
        try {
            // A. Buscar o crear el Sílabo (bajo el ID del profesor del curso activo para evitar duplicados del administrador)
            $target_profesor = $curso->id_profesor ?? Auth::id();
            $silabo = DB::table('silabos')
                ->where('id_plan', $curso->id_plan)
                ->where('id_profesor', $target_profesor)
                ->first();

            $desc = $request->input('descripcion', $request->input('descripcion_curso', ''));
            $metodo = $request->input('metodologia', $request->input('metodologia_ensenanza', ''));
            $estrategias = $request->input('estrategias_aprendizaje', '');
            $recursos_apr = $request->input('recursos_aprendizaje', $request->input('recursos_didacticos', ''));
            $contenidos = $request->input('contenidos', $request->input('contenidos_tematicos', ''));
            $cronograma_txt = $request->input('cronograma_txt', '');
            $biblio = $request->input('bibliografia', '');
            $planEstudio = $curso->id_plan ? DB::table('plan_estudios')->where('id_plan', $curso->id_plan)->first() : null;
            $mod = $curso->modalidad ?: ($planEstudio->modalidad ?? 'Virtual (aprendizaje electrónico)');
            $tipo_curso = $planEstudio->naturaleza ?? 'Teórico-práctica';
            $obj_gen_post = $request->input('objetivo_general', '');
            $obj_esp_post = $request->input('objetivos_especificos', '');
            $anexos = $request->input('anexos', '');
            
            $h_dia = $request->input('horario_dia', '');
            $h_inicio = $request->input('horario_hora_inicio', '');
            $h_fin = $request->input('horario_hora_fin', '');
            $horario = trim("$h_dia $h_inicio - $h_fin");

            // Sincronizar contenidos académicos del sílabo (sin modificar la ficha técnica programada por Administración)
            if ($curso->id_plan) {
                $planUpdate = [
                    'descripcion_curso' => $desc,
                    'objetivo_general' => $obj_gen_post,
                    'objetivos_especificos' => $obj_esp_post,
                    'contenidos_tematicos' => $contenidos,
                    'metodologia_ensenanza' => $metodo,
                    'estrategias_aprendizaje' => $estrategias,
                    'recursos_didacticos' => $recursos_apr,
                    'bibliografia' => $biblio,
                ];
                try {
                    DB::table('plan_estudios')->where('id_plan', $curso->id_plan)->update($planUpdate);
                } catch (\Throwable $ePlan) {
                    // Continuar si alguna columna opcional no existe
                }
            }

            $silaboData = [
                'descripcion' => $desc,
                'metodologia' => $metodo,
                'estrategias_aprendizaje' => $estrategias,
                'recursos_aprendizaje' => $recursos_apr,
                'contenidos' => $contenidos,
                'cronograma' => $cronograma_txt,
                'bibliografia' => $biblio,
                'modalidad' => $mod,
                'horario' => $horario,
                'tipo_curso' => $tipo_curso,
                'objetivo_general' => $obj_gen_post,
                'objetivos_especificos' => $obj_esp_post,
                'anexos' => $anexos,
                'id_plan' => $curso->id_plan,
                'id_profesor' => $target_profesor
            ];

            if ($silabo) {
                DB::table('silabos')->where('id_silabo', $silabo->id_silabo)->update($silaboData);
                $silabo_id = $silabo->id_silabo;
            } else {
                $silaboData['fecha_creacion'] = Carbon::now();
                $silabo_id = DB::table('silabos')->insertGetId($silaboData);
            }

            // B. Guardar Evaluación
            DB::table('silabo_evaluacion')->where('id_silabo', $silabo_id)->delete();
            $rubros = $request->input('rubros', []);
            $porcentajes = $request->input('porcentajes', []);
            $cantidades_eval = $request->input('cantidades_eval', []);
            $tipos_moodle = $request->input('tipos_moodle_eval', []);
            $anexos_eval = $request->input('anexos_eval', []);

            foreach ($rubros as $k => $nom) {
                if (!empty($nom)) {
                    DB::table('silabo_evaluacion')->insert([
                        'id_silabo' => $silabo_id,
                        'rubro' => $nom,
                        'porcentaje' => floatval($porcentajes[$k] ?? 0),
                        'cantidad' => intval($cantidades_eval[$k] ?? 1),
                        'anexo' => $anexos_eval[$k] ?? '',
                        'tipo_moodle' => $tipos_moodle[$k] ?? ''
                    ]);
                }
            }

            // C. Guardar Rúbricas
            DB::table('silabo_rubricas')->where('id_silabo', $silabo_id)->delete();
            $r_nombres_sel = $request->input('rubrica_nombre_sel', []);
            $r_nombres_custom = $request->input('rubrica_nombre_custom', []);
            $r_porcentajes = $request->input('rubrica_porcentaje', []);
            $r_cantidades = $request->input('rubrica_cantidad', []);
            $r_valores = $request->input('rubrica_valor', []);
            $r_json = $request->input('rubrica_json', []);

            if (is_array($r_nombres_sel)) {
                foreach ($r_nombres_sel as $k => $sel_val) {
                    $nom = ($sel_val === "CUSTOM") ? ($r_nombres_custom[$k] ?? '') : $sel_val;
                    $js = $r_json[$k] ?? '';
                    if (!empty($nom) && !empty($js)) {
                        DB::table('silabo_rubricas')->insert([
                            'id_silabo' => $silabo_id,
                            'codigo' => 'R' . ($k + 1),
                            'nombre' => $nom,
                            'porcentaje_total' => floatval($r_porcentajes[$k] ?? 0),
                            'cantidad' => intval($r_cantidades[$k] ?? 1),
                            'valor' => floatval($r_valores[$k] ?? 0),
                            'contenido_json' => $js
                        ]);
                    }
                }
            }

            // D. Guardar Cronograma
            DB::table('silabo_cronograma')->where('id_silabo', $silabo_id)->delete();
            $semanas = $request->input('c_semana', []);
            $fechas = $request->input('c_fecha', []);
            $actividades = $request->input('c_actividad', []);
            $tareas = $request->input('c_tareas', []);
            $modalidades = $request->input('c_modalidad', []);
            $moodle = $request->input('c_moodle', []);

            if (is_array($semanas)) {
                foreach ($semanas as $k => $sem) {
                    DB::table('silabo_cronograma')->insert([
                        'id_silabo' => $silabo_id,
                        'semana' => $sem,
                        'fecha' => $fechas[$k] ?? '',
                        'actividad' => $actividades[$k] ?? '',
                        'tareas' => $tareas[$k] ?? '',
                        'modalidad_trabajo' => $modalidades[$k] ?? 'Asincrónico',
                        'actividades_moodle' => $moodle[$k] ?? ''
                    ]);
                }
            }

            // E. Marcar hitos en el curso
            $curso->update([
                'check_listo' => 1
            ]);

            DB::commit();
            
            $activeTab = $request->input('active_tab', 'general');
            return redirect()->route('mis_cursos.gestionar_silabo', [$id, 'tab' => $activeTab])
                ->with('success', 'Sílabo y plan de evaluación actualizados correctamente.');

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->route('mis_cursos.gestionar_silabo', $id)->with('error', 'Error al guardar el sílabo: ' . $e->getMessage());
        }
    }

    /**
     * Muestra la pantalla para gestionar recursos de Drive.
     */
    public function verRecursosDrive($id)
    {
        $es_admin = (Auth::user()->id_rol == 1);
        $usuario_id = Auth::id();
        $query = CursoActivo::with('planEstudio.programa', 'profesor');
        if (!$es_admin) {
            $query->where('id_profesor', $usuario_id);
        }
        $curso = $query->findOrFail($id);

        $recursos = DB::table('recursos_drive')
            ->where('id_curso_activo', $id)
            ->orderBy('fecha_subida', 'desc')
            ->get();

        $cursoMaxMb = \App\Models\ConfiguracionSistema::where('clave', 'max_upload_recursos_mb_curso_' . (int)$id)->value('valor');
        $defaultMaxMb = \App\Models\ConfiguracionSistema::where('clave', 'max_upload_recursos_mb')->value('valor');
        $maxMb = (int) ($cursoMaxMb ?: ($defaultMaxMb ?: 20));
        if ($maxMb < 1) {
            $maxMb = 20;
        }

        return view('mis_cursos.recursos_drive', compact('curso', 'recursos', 'es_admin', 'maxMb'));
    }

    /**
     * Sube y vincula uno o múltiples recursos (soporta AJAX con progreso en tiempo real).
     */
    public function guardarRecursoDrive(Request $request, $id)
    {
        $isAjax = $request->boolean('ajax_upload') || $request->expectsJson();

        $cursoMaxMb = \App\Models\ConfiguracionSistema::where('clave', 'max_upload_recursos_mb_curso_' . (int)$id)->value('valor');
        $defaultMaxMb = \App\Models\ConfiguracionSistema::where('clave', 'max_upload_recursos_mb')->value('valor');
        $maxMb = (int) ($cursoMaxMb ?: ($defaultMaxMb ?: 20));
        if ($maxMb < 1) {
            $maxMb = 20;
        }
        @ini_set('upload_max_filesize', $maxMb . 'M');
        @ini_set('post_max_size', ($maxMb + 8) . 'M');

        $curso = CursoActivo::findOrFail($id);

        // Asegurar columnas categoria y semana en recursos_drive si aún no existen
        $hasCategoria = Schema::hasColumn('recursos_drive', 'categoria');
        if (!$hasCategoria) {
            try {
                DB::statement("ALTER TABLE `recursos_drive` ADD COLUMN `categoria` VARCHAR(50) NULL DEFAULT 'lectura'");
                $hasCategoria = true;
            } catch (\Throwable $e) {}
        }
        $hasSemana = Schema::hasColumn('recursos_drive', 'semana');
        if (!$hasSemana) {
            try {
                DB::statement("ALTER TABLE `recursos_drive` ADD COLUMN `semana` INT NOT NULL DEFAULT 0");
                $hasSemana = true;
            } catch (\Throwable $e) {}
        }

        $semanaRec = max(0, min(16, (int) $request->input('semana', 0)));
        $categoria = (string) $request->input('categoria', 'lectura');
        if (!in_array($categoria, ['lectura', 'video_clase', 'guia_estudiante', 'material_apoyo'], true)) {
            $categoria = 'lectura';
        }
        $es_compartido = $request->boolean('es_compartido') ? 1 : 0;

        if ($request->input('action') === 'agregar_link') {
            $tituloLink = trim((string) $request->input('titulo_link', ''));
            $urlLink = trim((string) $request->input('url_link', ''));
            if ($tituloLink === '' || !filter_var($urlLink, FILTER_VALIDATE_URL)) {
                return redirect()->route('mis_cursos.recursos_drive', $id)->with('error', 'Ingrese un título y una URL válida (https:// o http://).');
            }
            $insertLink = [
                'id_curso_activo' => $curso->id_curso_activo,
                'nombre_archivo' => $tituloLink,
                'id_drive' => 'LINK',
                'link_publico' => $urlLink,
                'es_compartido' => $es_compartido,
                'fecha_subida' => Carbon::now(),
            ];
            if ($hasCategoria) $insertLink['categoria'] = $categoria;
            if ($hasSemana) $insertLink['semana'] = $semanaRec;
            DB::table('recursos_drive')->insert($insertLink);
            return redirect()->route('mis_cursos.recursos_drive', $id)->with('success', 'Enlace externo agregado correctamente.');
        }

        $rawFiles = $request->file('archivo_drive');
        $files = is_array($rawFiles) ? $rawFiles : ($rawFiles ? [$rawFiles] : []);

        if (empty($files)) {
            if ($isAjax) {
                return response()->json(['ok' => false, 'error' => 'No se ha seleccionado ningún archivo.'], 422);
            }
            return redirect()->route('mis_cursos.recursos_drive', $id)->with('error', 'No se ha seleccionado ningún archivo.');
        }

        $blockedExts = ['php', 'phtml', 'php3', 'php4', 'php5', 'phar', 'exe', 'bat', 'cmd', 'sh', 'js'];
        $maxBytes = $maxMb * 1024 * 1024;
        $targetDir = public_path('uploads/recursos_curso');
        if (!is_dir($targetDir)) {
            @mkdir($targetDir, 0777, true);
        }

        $subidos = 0;
        $errores = [];

        foreach ($files as $file) {
            if (!$file || !$file->isValid()) {
                $errores[] = ($file ? $file->getClientOriginalName() : 'Archivo') . ': error al recibir el archivo.';
                continue;
            }

            $originalName = $file->getClientOriginalName();
            $ext = strtolower($file->getClientOriginalExtension());
            if (in_array($ext, $blockedExts, true)) {
                $errores[] = "{$originalName}: tipo de archivo no permitido.";
                continue;
            }
            if ($file->getSize() > $maxBytes) {
                $errores[] = "{$originalName}: supera el máximo permitido ({$maxMb} MB).";
                continue;
            }

            $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', $originalName);
            $filename = time() . '_' . uniqid() . '_' . $safeName;
            $file->move($targetDir, $filename);

            $linkPublico = asset('uploads/recursos_curso/' . $filename);
            $insertData = [
                'id_curso_activo' => $curso->id_curso_activo,
                'nombre_archivo' => $originalName,
                'id_drive' => md5($filename),
                'link_publico' => $linkPublico,
                'es_compartido' => $es_compartido,
                'fecha_subida' => Carbon::now(),
            ];
            if ($hasCategoria) {
                $insertData['categoria'] = $categoria;
            }
            if ($hasSemana) {
                $insertData['semana'] = $semanaRec;
            }

            DB::table('recursos_drive')->insert($insertData);
            $subidos++;
        }

        if ($subidos > 0) {
            $curso->update(['check_recursos' => 1]);
        }

        if ($isAjax) {
            if ($subidos > 0 && empty($errores)) {
                return response()->json([
                    'ok' => true,
                    'subidos' => $subidos,
                    'message' => "{$subidos} archivo(s) subido(s) correctamente.",
                ]);
            }
            return response()->json([
                'ok' => $subidos > 0,
                'subidos' => $subidos,
                'error' => implode(' | ', $errores),
            ], $subidos > 0 ? 200 : 422);
        }

        if (!empty($errores)) {
            return redirect()->route('mis_cursos.recursos_drive', $id)->with('error', implode(' | ', $errores));
        }

        return redirect()->route('mis_cursos.recursos_drive', $id)->with('success', "{$subidos} archivo(s) subido(s) y vinculado(s) correctamente.");
    }

    /**
     * Permite al Administrador ajustar el límite máximo (en MB) de subida de recursos exclusivamente para este curso.
     */
    public function configurarLimiteRecursoDrive(Request $request)
    {
        if (Auth::user()->id_rol != 1) {
            return response()->json(['success' => false, 'message' => 'Solo el Administrador puede modificar este parámetro.'], 403);
        }

        $idCurso = (int) $request->input('id_curso', 0);
        $maxMb = max(1, min(1024, (int) $request->input('max_mb', 20)));
        $clave = $idCurso > 0 ? ('max_upload_recursos_mb_curso_' . $idCurso) : 'max_upload_recursos_mb';

        \App\Models\ConfiguracionSistema::updateOrCreate(
            ['clave' => $clave],
            ['valor' => (string) $maxMb]
        );

        return response()->json([
            'success' => true,
            'max_mb' => $maxMb,
            'message' => "Límite de este curso actualizado a {$maxMb} MB correctamente."
        ]);
    }

    /**
     * Elimina el recurso del curso.
     */
    public function eliminarRecursoDrive($id, $recurso_id)
    {
        $recurso = DB::table('recursos_drive')
            ->where('id', $recurso_id)
            ->where('id_curso_activo', $id)
            ->first();

        if ($recurso) {
            // Delete record from DB
            DB::table('recursos_drive')->where('id', $recurso_id)->delete();
            
            // Try to delete local file if it exists in uploads/recursos_curso or storage
            $parsedPath = parse_url($recurso->link_publico, PHP_URL_PATH);
            if ($parsedPath) {
                $localPublicFile = public_path(ltrim($parsedPath, '/'));
                if (is_file($localPublicFile)) {
                    @unlink($localPublicFile);
                }
            }
            $relativePath = str_replace(asset('storage/'), '', $recurso->link_publico);
            if (\Illuminate\Support\Facades\Storage::disk('public')->exists($relativePath)) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($relativePath);
            }

            return redirect()->route('mis_cursos.recursos_drive', $id)->with('success', 'Recurso eliminado correctamente.');
        }

        return redirect()->route('mis_cursos.recursos_drive', $id)->with('error', 'Recurso no encontrado.');
    }

    /**
     * Genera y transmite el Sílabo Académico Oficial en PDF.
     */
    public function verSilaboPdf($id)
    {
        $curso = CursoActivo::find($id);
        if ($curso && $curso->id_plan) {
            DB::table('plan_estudios')
                ->where('id_plan', $curso->id_plan)
                ->update(['fecha_descriptor_pdf' => Carbon::now()]);
        }
        return \App\Services\SilaboPdfService::generar((int)$id);
    }

    /**
     * Genera y transmite el Acta Oficial de Calificaciones en PDF apaisado.
     */
    public function generarActaPdf($id)
    {
        $curso = CursoActivo::findOrFail($id);
        $es_admin = (Auth::user()->id_rol == 1);
        $es_prof_titular = (Auth::id() == $curso->id_profesor);
        $es_docente = (Auth::user()->id_rol == 4 || Auth::user()->id_rol == 2);
        $es_registro = !empty(Auth::user()->ver_menu_registro);

        if (!$es_admin && !$es_prof_titular && !$es_docente && !$es_registro) {
            abort(403, 'No tienes permisos para generar el acta de este curso.');
        }

        return \App\Services\ActaOficialPdfService::generar((int)$id);
    }

    /**
     * Genera el Informe Ejecutivo Preliminar del Curso (con nómina de estudiantes matriculados y estado docente).
     */
    public function informeEjecutivo($id)
    {
        $curso = CursoActivo::with(['planEstudio.programa', 'profesor'])->findOrFail($id);
        $estudiantes = DB::table('matriculas as m')
            ->join('usuarios as u', 'm.id_estudiante', '=', 'u.id')
            ->where('m.id_curso_activo', $id)
            ->where('u.id', '!=', (int)($curso->id_profesor ?? 0))
            ->select('u.id', 'u.nombre', 'u.apellidos', 'u.cedula', 'u.email', 'u.telefono', 'm.calificacion')
            ->orderBy('u.nombre')
            ->orderBy('u.apellidos')
            ->get();

        return view('mis_cursos.informe_ejecutivo', compact('curso', 'estudiantes'));
    }

    /**
     * Genera el Acta Oficial de Calificaciones en PDF y la remite automáticamente por correo a Registro Académico y al docente.
     */
    public function remitirActaEmail(Request $request, $id)
    {
        try {
            $curso = CursoActivo::with(['planEstudio.programa', 'profesor'])->findOrFail($id);

            $es_admin = (Auth::user()->id_rol == 1);
            $es_prof_titular = (Auth::id() == $curso->id_profesor);
            $es_docente = (Auth::user()->id_rol == 4 || Auth::user()->id_rol == 2);
            $es_registro = !empty(Auth::user()->ver_menu_registro);

            if (!$es_admin && !$es_prof_titular && !$es_docente && !$es_registro) {
                return response()->json([
                    'success' => false,
                    'message' => 'No tienes permisos para remitir el acta de este curso.'
                ], 403);
            }

            $pdfPath = \App\Services\ActaOficialPdfService::generar((int)$id, 'F');

            $institucion = config('cliente.nombre_legal', config('cliente.nombre', 'CEFI'));
            $emailRegistro = $request->input('email_destino') ?: config('cliente.email_registro', config('cliente.email_finanzas', 'registro@ceficr.com'));
            $emailDocente = $curso->profesor->email ?? (Auth::user()->email ?? null);
            $nombreDocente = trim(($curso->profesor->nombre ?? 'Docente') . ' ' . ($curso->profesor->apellidos ?? ''));
            $materia = $curso->planEstudio->materia ?? "Curso #{$id}";
            $codigo = $curso->planEstudio->codigo ?? 'S/C';
            $programa = $curso->planEstudio->programa->nombre_programa ?? 'Programa Académico';
            $periodo = $curso->periodo ?? 'Activo';

            $asunto = "Remisión Oficial de Acta Final - {$codigo} {$materia} ({$periodo}) | {$institucion}";

            $html = "
            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden;'>
                <div style='background: #0f172a; color: #ffffff; padding: 24px; text-align: center;'>
                    <h2 style='margin: 0; font-size: 20px;'>{$institucion}</h2>
                    <p style='margin: 6px 0 0 0; color: #94a3b8; font-size: 13px;'>Departamento de Registro Académico — Remisión de Acta Final</p>
                </div>
                <div style='padding: 24px; color: #334155; line-height: 1.6;'>
                    <p>Se ha generado y remitido oficialmente el <strong>Acta Final de Calificaciones</strong> con el siguiente detalle:</p>
                    <table style='width: 100%; border-collapse: collapse; margin: 16px 0; background: #f8fafc; border-radius: 8px;'>
                        <tr><td style='padding: 8px 12px; font-weight: bold;'>Curso:</td><td style='padding: 8px 12px;'>{$codigo} - {$materia}</td></tr>
                        <tr><td style='padding: 8px 12px; font-weight: bold;'>Programa:</td><td style='padding: 8px 12px;'>{$programa}</td></tr>
                        <tr><td style='padding: 8px 12px; font-weight: bold;'>Período:</td><td style='padding: 8px 12px;'>{$periodo}</td></tr>
                        <tr><td style='padding: 8px 12px; font-weight: bold;'>Docente:</td><td style='padding: 8px 12px;'>{$nombreDocente}</td></tr>
                        <tr><td style='padding: 8px 12px; font-weight: bold;'>Fecha de Remisión:</td><td style='padding: 8px 12px;'>" . date('d/m/Y H:i') . "</td></tr>
                    </table>
                    <p style='font-size: 13px; color: #64748b;'>El documento oficial en formato PDF se encuentra adjunto a este correo para su archivo y validación en Registro Académico.</p>
                </div>
            </div>";

            Mail::html($html, function ($message) use ($emailRegistro, $emailDocente, $asunto, $pdfPath, $codigo, $id) {
                $message->to($emailRegistro)->subject($asunto);
                if (!empty($emailDocente) && $emailDocente !== $emailRegistro) {
                    $message->cc($emailDocente);
                }
                if (file_exists($pdfPath)) {
                    $message->attach($pdfPath, [
                        'as' => "Acta_Final_{$codigo}_Curso_{$id}.pdf",
                        'mime' => 'application/pdf',
                    ]);
                }
            });

            $curso->update(['check_acta' => 1]);

            return response()->json([
                'success' => true,
                'message' => "Acta Final generada y remitida oficialmente por correo a {$emailRegistro}" . ($emailDocente ? " (con copia a {$emailDocente})" : "") . "."
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al remitir el Acta Final por correo: ' . $e->getMessage()
            ], 500);
        }
    }
}
