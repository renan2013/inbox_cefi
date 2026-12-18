<?php

namespace App\Services;

use App\Models\CursoActivo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

class MoodleCourseSyncService
{
    /**
     * Obtiene la URL del bridge de Moodle desde la configuración del cliente.
     */
    public static function getBridgeUrl(): string
    {
        $configured = trim((string) config('services.moodle.url', ''));
        if ($configured !== '' && str_contains($configured, 'moodle_bridge.php')) {
            return $configured;
        }

        $campus = rtrim((string) config('cliente.campus_virtual', 'https://virtual.cefi.cr'), '/');
        return $campus . '/webservice/moodle_bridge.php';
    }

    /**
     * Obtiene la URL REST estándar de Moodle.
     */
    public static function getRestUrl(): string
    {
        $configured = trim((string) config('services.moodle.url', ''));
        if ($configured !== '' && str_contains($configured, 'server.php')) {
            return $configured;
        }

        $campus = rtrim((string) config('cliente.campus_virtual', 'https://virtual.cefi.cr'), '/');
        return $campus . '/webservice/rest/server.php';
    }

    /**
     * Obtiene el token configurado para Moodle.
     */
    public static function getToken(): string
    {
        $token = trim((string) config('services.moodle.token', ''));
        if ($token !== '') {
            return $token;
        }

        try {
            if (Schema::hasTable('configuracion_sistema')) {
                $dbToken = DB::table('configuracion_sistema')->where('clave', 'moodle_token')->value('valor');
                if (!empty($dbToken)) {
                    return trim((string) $dbToken);
                }
            }
        } catch (\Throwable $e) {
            // Ignorar si no existe tabla
        }

        return '';
    }

    /**
     * Realiza una petición POST al bridge de Moodle.
     */
    protected static function callBridge(array $params): array
    {
        $bridgeUrl = self::getBridgeUrl();
        $params['token'] = $params['token'] ?? self::getToken();

        try {
            $response = Http::withoutVerifying()
                ->timeout(60)
                ->asForm()
                ->post($bridgeUrl, $params);

            if (!$response->successful()) {
                return ['success' => false, 'message' => 'Error HTTP ' . $response->status() . ' al conectar con Moodle.'];
            }

            $decoded = $response->json();
            return is_array($decoded)
                ? $decoded
                : ['success' => false, 'message' => 'Respuesta ilegible de Moodle.'];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Error de red: ' . $e->getMessage()];
        }
    }

    /**
     * Lista categorías disponibles en Moodle con fallback seguro.
     */
    public static function getCategories(): array
    {
        $token = self::getToken();
        $restUrl = self::getRestUrl();
        $categories = [];

        if ($token !== '' && $restUrl !== '') {
            try {
                $response = Http::withoutVerifying()
                    ->timeout(8)
                    ->asForm()
                    ->post($restUrl, [
                        'wstoken' => $token,
                        'wsfunction' => 'core_course_get_categories',
                        'moodlewsrestformat' => 'json',
                    ]);

                if ($response->successful()) {
                    $data = $response->json();
                    if (is_array($data) && !isset($data['exception']) && !isset($data['error'])) {
                        foreach ($data as $cat) {
                            if (isset($cat['id'], $cat['name'])) {
                                $categories[] = ['id' => (int) $cat['id'], 'name' => (string) $cat['name']];
                            }
                        }
                    }
                }
            } catch (\Throwable $e) {
                // Usar fallback abajo
            }
        }

        if (empty($categories)) {
            $categories = [
                ['id' => 1, 'name' => 'General / Cursos'],
            ];
            try {
                if (Schema::hasTable('programas')) {
                    $progs = DB::table('programas')->select('id_programa', 'nombre_programa')->orderBy('id_programa')->get();
                    foreach ($progs as $p) {
                        $categories[] = ['id' => (int) $p->id_programa + 1, 'name' => (string) $p->nombre_programa];
                    }
                }
            } catch (\Throwable $e) {
                // Fallback mínimo garantizado
            }
        }

        return $categories;
    }

    /**
     * Mapea tipos de actividades de evaluación/cronograma a módulos de Moodle.
     */
    public static function mapActivityTypeToMoodle(string $tipo): string
    {
        $t = mb_strtolower(trim($tipo), 'UTF-8');
        $t = str_replace(['á', 'é', 'í', 'ó', 'ú'], ['a', 'e', 'i', 'o', 'u'], $t);

        if (in_array($t, ['tarea', 'tareas', 'assign', 'proyecto', 'proyectos', 'investigacion', 'investigaciones', 'portafolio', 'portafolios', 'avance', 'avances', 'laboratorio', 'laboratorios'], true)) {
            return 'assign';
        }
        if (in_array($t, ['foro', 'foros', 'forum', 'debate', 'debates', 'discusion'], true)) {
            return 'forum';
        }
        if (in_array($t, ['quiz', 'quizzes', 'prueba', 'pruebas', 'examen', 'examenes', 'corto', 'cortos', 'cuestionario', 'cuestionarios', 'autoevaluacion', 'autoevaluaciones'], true)) {
            return 'quiz';
        }
        if (in_array($t, ['lectura', 'lecturas', 'material', 'materiales', 'documento', 'documentos'], true)) {
            return 'page';
        }
        if (in_array($t, ['assign', 'forum', 'quiz', 'page', 'url', 'resource', 'feedback', 'choice'], true)) {
            return $t;
        }

        return 'assign';
    }

    /**
     * Resuelve el sílabo aplicable (priorizando al profesor asignado al grupo).
     */
    protected static function resolveSilabo(int $id_plan, int $id_profesor): ?object
    {
        if (!Schema::hasTable('silabos')) {
            return null;
        }

        $silabo = null;
        if ($id_profesor > 0) {
            $silabo = DB::table('silabos')
                ->where('id_plan', $id_plan)
                ->where('id_profesor', $id_profesor)
                ->orderByDesc('id_silabo')
                ->first();
        }

        if (!$silabo) {
            $silabo = DB::table('silabos')
                ->where('id_plan', $id_plan)
                ->orderByDesc('id_silabo')
                ->first();
        }

        return $silabo;
    }

    /**
     * Paso 1: Inicializa o verifica el curso en Moodle, Sección 0 (portada, recursos, guías estudiantes, encuesta),
     * miniatura y matriculación del profesor asignado y estudiantes.
     */
    public static function initCourse(int $id_curso, int $category_id = 1): array
    {
        $curso = CursoActivo::with('planEstudio')->find($id_curso);
        if (!$curso || !$curso->planEstudio) {
            return ['success' => false, 'message' => 'Información del curso o plan de estudios no encontrada.'];
        }

        $id_plan = (int) $curso->id_plan;
        $id_profesor = (int) ($curso->id_profesor ?? 0);
        $silabo = self::resolveSilabo($id_plan, $id_profesor);
        $id_silabo = $silabo ? (int) $silabo->id_silabo : 0;

        $moodle_id = (int) ($curso->id_moodle ?? ($curso->moodle_course_id ?? 0));

        if ($moodle_id > 0) {
            $check = self::callBridge([
                'action' => 'check_course',
                'courseid' => $moodle_id,
            ]);
            if (empty($check['exists'])) {
                $moodle_id = 0;
            }
        }

        if ($moodle_id <= 0) {
            $num_secciones = $id_silabo > 0
                ? max(1, (int) DB::table('silabo_cronograma')->where('id_silabo', $id_silabo)->count())
                : 15;

            $res_c = self::callBridge([
                'action' => 'create_course',
                'fullname' => $curso->planEstudio->materia,
                'shortname' => ($curso->planEstudio->codigo ?: 'CUR') . '_' . time(),
                'categoryid' => $category_id > 0 ? $category_id : 1,
                'numsections' => $num_secciones,
                'summary' => '',
                'startdate' => strtotime($curso->fecha_inicio ?: date('Y-m-d')),
            ]);

            if (empty($res_c['success']) || empty($res_c['id'])) {
                return ['success' => false, 'message' => $res_c['message'] ?? 'No se pudo crear el curso en Moodle.'];
            }

            $moodle_id = (int) $res_c['id'];
            $curso->update([
                'id_moodle' => $moodle_id,
                'check_encuesta' => 0,
            ]);
            $curso->check_encuesta = 0;
        }

        // --- CONSTRUIR SECCIÓN 0 (PORTADA + RECURSOS + GUÍAS + ENCUESTA) ---
        $general_section_html = '';

        $rutaPortada = public_path("uploads/portadas/portada_curso_{$id_curso}.png");
        if (is_file($rutaPortada)) {
            $urlPortada = asset("uploads/portadas/portada_curso_{$id_curso}.png");
            $general_section_html .= '<div style="text-align: center; margin-bottom: 30px;">'
                . '<img src="' . htmlspecialchars($urlPortada) . '" alt="Portada del Curso" style="width: 100%; height: auto; border-radius: 15px; box-shadow: 0 10px 25px rgba(0,0,0,0.15);">'
                . '</div>';
        }

        $recursos = Schema::hasTable('recursos_drive')
            ? DB::table('recursos_drive')->where('id_curso_activo', $id_curso)->orderBy('id', 'asc')->get()
            : collect();

        $urlSilaboPdf = route('mis_cursos.silabo_pdf', $id_curso);
        if ($recursos->count() > 0 || $id_silabo > 0) {
            $general_section_html .= '<div style="padding: 25px; background: #f8fafc; border: 1px solid #0F47AD; border-radius: 15px; font-family: sans-serif;">';
            $general_section_html .= '<h3 style="margin-top: 0; color: #0F47AD; font-size: 20px; border-bottom: 2px solid #0F47AD; padding-bottom: 10px; margin-bottom: 20px;">📖 RECURSOS Y MATERIALES DEL CURSO</h3>';
            $general_section_html .= '<ul style="list-style: none; padding-left: 0; margin-bottom: 0;">';

            if ($id_silabo > 0) {
                $general_section_html .= '<li style="margin-bottom: 12px; padding: 12px 18px; background: #fffde7; border-radius: 10px; border: 1px solid #fbc02d;">'
                    . '<a href="' . htmlspecialchars($urlSilaboPdf) . '" target="_blank" style="color: #d32f2f; text-decoration: none; font-weight: 800; display: flex; align-items: center; gap: 12px; font-size: 16px;">'
                    . '<span style="font-size: 24px;">📕</span> Sílabo: ' . htmlspecialchars($curso->planEstudio->materia)
                    . '</a></li>';
            }

            foreach ($recursos as $rd) {
                $nombreMin = mb_strtolower((string) $rd->nombre_archivo, 'UTF-8');
                if (str_contains($nombreMin, 'silabo') || str_contains($nombreMin, 'sílabo')) {
                    continue;
                }
                $catRd = $rd->categoria ?? 'lectura';
                $iconoRd = $catRd === 'video_clase' ? '🎬' : ($catRd === 'guia_estudiante' ? '🎓' : ($catRd === 'material_apoyo' ? '📎' : '📄'));
                $general_section_html .= '<li style="margin-bottom: 10px; padding: 10px 15px; background: white; border-radius: 10px; border: 1px solid #e2e8f0;">'
                    . '<a href="' . htmlspecialchars((string) $rd->link_publico) . '" target="_blank" style="color: #0F47AD; text-decoration: none; font-weight: bold; display: flex; align-items: center; gap: 12px;">'
                    . '<span style="font-size: 22px;">' . $iconoRd . '</span> ' . htmlspecialchars((string) $rd->nombre_archivo)
                    . '</a></li>';
            }

            $general_section_html .= '</ul></div>';
        }

        // Guías rápidas de Moodle para estudiantes (Biblioteca global en videotutoriales)
        if (Schema::hasTable('videotutoriales')) {
            $qGuias = DB::table('videotutoriales')->select('titulo', 'video_url', 'descripcion', 'duracion');
            if (Schema::hasColumn('videotutoriales', 'visible_estudiantes')) {
                $qGuias->where(function ($q) {
                    $q->where('categoria', 'estudiantes-moodle')->orWhere('visible_estudiantes', 1);
                });
            } else {
                $qGuias->where('categoria', 'estudiantes-moodle');
            }
            $guiasEstudiantes = $qGuias->orderBy('id', 'asc')->get();

            if ($guiasEstudiantes->count() > 0) {
                $general_section_html .= '<div style="margin-top: 20px; padding: 22px; background: #eff6ff; border: 1px solid #0F47AD; border-radius: 15px; font-family: sans-serif;">';
                $general_section_html .= '<h3 style="margin-top: 0; color: #0F47AD; font-size: 18px; border-bottom: 2px solid #0F47AD; padding-bottom: 8px; margin-bottom: 14px;">🎓 GUÍAS RÁPIDAS DE MOODLE PARA EL ESTUDIANTE</h3>';
                $general_section_html .= '<p style="margin: 0 0 14px; font-size: 13px; color: #334155;">¿Primera vez usando la plataforma? Revisa estos micro-videos para participar en foros, subir tareas y completar evaluaciones sin inconvenientes:</p>';
                $general_section_html .= '<ul style="list-style: none; padding-left: 0; margin-bottom: 0;">';

                foreach ($guiasEstudiantes as $ge) {
                    $durBadge = !empty($ge->duracion)
                        ? ' <span style="font-size: 11px; color: #475569; font-weight: normal;">(' . htmlspecialchars((string) $ge->duracion) . ')</span>'
                        : '';
                    $descHtml = !empty($ge->descripcion)
                        ? '<div style="font-size: 12px; color: #475569; margin-top: 4px; font-weight: normal;">' . htmlspecialchars((string) $ge->descripcion) . '</div>'
                        : '';
                    $general_section_html .= '<li style="margin-bottom: 10px; padding: 12px 15px; background: white; border-radius: 10px; border: 1px solid #bfdbfe;">'
                        . '<a href="' . htmlspecialchars((string) $ge->video_url) . '" target="_blank" style="color: #0F47AD; text-decoration: none; font-weight: bold; display: flex; align-items: flex-start; gap: 12px;">'
                        . '<span style="font-size: 20px; line-height: 1.2;">▶️</span>'
                        . '<span>' . htmlspecialchars((string) $ge->titulo) . $durBadge . $descHtml . '</span>'
                        . '</a></li>';
                }

                $general_section_html .= '</ul></div>';
            }
        }

        // Encuesta de Evaluación Docente
        if (Schema::hasTable('encuesta_preguntas')) {
            $totalPreguntas = (int) DB::table('encuesta_preguntas')->where('activo', 1)->count();
            if ($totalPreguntas > 0) {
                $curso->update(['check_encuesta' => 1]);
                if (empty($curso->check_encuesta)) {
                    $urlEncuesta = url("/encuesta/responder/{$id_curso}");
                    $instNom = config('cliente.nombre', 'la institución');
                    self::callBridge([
                        'action' => 'create_act',
                        'courseid' => $moodle_id,
                        'semana' => 0,
                        'modname' => 'url',
                        'name' => '📋 Encuesta de Evaluación Docente',
                        'intro' => '<div style="font-family:sans-serif;padding:14px 18px;background:linear-gradient(135deg,#f0fdf4,#dcfce7);border-left:5px solid #16a34a;border-radius:10px;margin-bottom:6px;"><p style="margin:0 0 6px;font-size:14px;color:#166534;">📋 <strong>Encuesta de Evaluación Docente</strong></p><p style="margin:0;font-size:13px;color:#15803d;">Estimado estudiante, haz clic en el <strong>enlace de arriba</strong> para completar la <strong>encuesta de evaluación docente</strong> de forma anónima. Tu opinión es muy importante para mejorar la calidad académica de ' . htmlspecialchars($instNom) . '. ¡Gracias por participar!</p></div>',
                        'externalurl' => $urlEncuesta,
                    ]);
                }
            }
        }

        if ($general_section_html !== '') {
            self::callBridge([
                'action' => 'rename_section',
                'courseid' => $moodle_id,
                'sectionnum' => 0,
                'name' => 'Generales',
                'summary' => $general_section_html,
            ]);
        }

        // Miniatura / portada de tarjeta en Moodle
        $rutaMiniatura = public_path("uploads/portadas/miniatura_curso_{$id_curso}.png");
        $imgMiniatura = is_file($rutaMiniatura) ? $rutaMiniatura : (is_file($rutaPortada) ? $rutaPortada : null);
        if ($imgMiniatura && is_file($imgMiniatura)) {
            $rawImg = @file_get_contents($imgMiniatura);
            if ($rawImg !== false) {
                self::callBridge([
                    'action' => 'set_course_image',
                    'courseid' => $moodle_id,
                    'image_base64' => base64_encode($rawImg),
                    'filename' => "course_overview_{$id_curso}.png",
                ]);
            }
        }

        // Matriculación automática: siempre usar el profesor asignado al grupo activo (cursos_activos.id_profesor)
        $usuariosSync = [];
        if ($id_profesor > 0) {
            $profData = DB::table('usuarios')->select('nombre', 'apellidos', 'email')->where('id', $id_profesor)->first();
            if ($profData) {
                $usuariosSync[] = [
                    'nombre' => $profData->nombre,
                    'apellidos' => $profData->apellidos,
                    'email' => $profData->email,
                    'role' => 'teacher',
                ];
            }
        }

        $estudiantes = DB::table('matriculas as m')
            ->join('usuarios as u', 'm.id_estudiante', '=', 'u.id')
            ->select('u.nombre', 'u.apellidos', 'u.email')
            ->where('m.id_curso_activo', $id_curso)
            ->where('u.id', '!=', $id_profesor)
            ->get();

        foreach ($estudiantes as $est) {
            $usuariosSync[] = [
                'nombre' => $est->nombre,
                'apellidos' => $est->apellidos,
                'email' => $est->email,
                'role' => 'student',
            ];
        }

        if (!empty($usuariosSync)) {
            self::callBridge([
                'action' => 'sync_enrolments',
                'courseid' => $moodle_id,
                'users' => json_encode($usuariosSync),
            ]);
        }

        $total_weeks = $id_silabo > 0
            ? (int) DB::table('silabo_cronograma')->where('id_silabo', $id_silabo)->count()
            : 0;

        return [
            'success' => true,
            'message' => 'Inicializado.',
            'moodle_id' => $moodle_id,
            'total_weeks' => $total_weeks,
        ];
    }

    /**
     * Paso 2: Sincroniza una semana del cronograma, encabezado institucional (#0F47AD / #008DFF Zoom),
     * actividades Moodle (assign/quiz/forum) y rúbricas vinculadas.
     */
    public static function syncWeek(int $id_curso, int $week_idx): array
    {
        $curso = CursoActivo::find($id_curso);
        if (!$curso) {
            return ['success' => false, 'message' => 'Curso activo no encontrado.'];
        }

        $moodle_id = (int) ($curso->id_moodle ?? ($curso->moodle_course_id ?? 0));
        if ($moodle_id <= 0) {
            return ['success' => false, 'message' => 'El curso aún no ha sido inicializado en Moodle.'];
        }

        $silabo = self::resolveSilabo((int) $curso->id_plan, (int) ($curso->id_profesor ?? 0));
        $id_silabo = $silabo ? (int) $silabo->id_silabo : 0;

        $item = $id_silabo > 0
            ? DB::table('silabo_cronograma')
                ->where('id_silabo', $id_silabo)
                ->orderBy('id_cronograma', 'asc')
                ->offset($week_idx)
                ->limit(1)
                ->first()
            : null;

        if (!$item) {
            return ['success' => false, 'message' => 'Semana no encontrada en el cronograma.'];
        }

        $fecha_f = !empty($item->fecha) ? date('d/m', strtotime((string) $item->fecha)) : '';
        $nombre_seccion = 'Semana ' . $item->semana . ($fecha_f !== '' ? " ({$fecha_f})" : '');
        $section_num = $week_idx + 1;

        $modalidad = trim((string) ($item->modalidad_trabajo ?? ''));
        $mod_norm = str_replace(['á', 'é', 'í', 'ó', 'ú'], ['a', 'e', 'i', 'o', 'u'], mb_strtolower($modalidad, 'UTF-8'));
        $es_sinc = (str_contains($mod_norm, 'sincronico') || str_contains($mod_norm, 'sincronica')) && !str_contains($mod_norm, 'asincronico');

        $logoZoomPath = public_path('imgs/zoom_logo.png');
        $logo_zoom_html = ($es_sinc && is_file($logoZoomPath))
            ? '<div style="margin-top: 8px;"><img src="' . htmlspecialchars(asset('imgs/zoom_logo.png')) . '" alt="Zoom" style="max-width: 72px; height: auto; display: block; margin: 0 auto; border-radius: 6px;"></div>'
            : '';
        $btn_z = ($es_sinc && !empty($curso->enlace_zoom))
            ? '<a href="' . htmlspecialchars((string) $curso->enlace_zoom) . '" target="_blank" style="background-color: #2D8CFF; color: white; padding: 6px 15px; text-decoration: none; border-radius: 6px; font-weight: bold; font-size: 13px; display: inline-block; margin-top: 8px; border: 1px solid #1a73e8; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">🎥 ENTRAR A SESIÓN ZOOM</a>'
            : '';
        $modalidad_celda_html = $es_sinc
            ? '<div style="background-color: #008dff; color: #ffffff; padding: 10px 8px; border-radius: 8px; display: inline-block; min-width: 115px;"><div style="font-weight: 800; letter-spacing: 0.5px;">SINCRÓNICO</div>' . $logo_zoom_html . '</div>' . ($btn_z !== '' ? '<br>' . $btn_z : '')
            : '<div style="font-weight: 800; color: #0f172a;">' . htmlspecialchars($modalidad) . '</div>';

        $summary = '<table style="width: 100%; border-collapse: collapse; border: 1px solid #e2e8f0; font-family: sans-serif; font-size: 14px;">'
            . '<thead><tr style="background-color: #0f47ad; color: #ffffff;">'
            . '<th style="padding: 12px; border: 1px solid #0f47ad; text-align: left; width: 40%;">📖 TEMA / CONTENIDO</th>'
            . '<th style="padding: 12px; border: 1px solid #0f47ad; text-align: left; width: 35%;">📝 ACTIVIDADES</th>'
            . '<th style="padding: 12px; border: 1px solid #0f47ad; text-align: center; width: 25%;">💻 MODALIDAD</th>'
            . '</tr></thead>'
            . '<tbody><tr style="background-color: #ffffff;">'
            . '<td style="padding: 15px; border: 1px solid #e2e8f0; vertical-align: top;">' . ($item->actividad ?? '') . '</td>'
            . '<td style="padding: 15px; border: 1px solid #e2e8f0; vertical-align: top;">' . ($item->tareas ?? '') . '</td>'
            . '<td style="padding: 15px; border: 1px solid #e2e8f0; vertical-align: middle; text-align: center;">' . $modalidad_celda_html . '</td>'
            . '</tr></tbody></table>';

        self::callBridge([
            'action' => 'rename_section',
            'courseid' => $moodle_id,
            'sectionnum' => $section_num,
            'name' => $nombre_seccion,
            'summary' => $summary,
        ]);

        // Cargar rúbricas y evaluación del sílabo
        $rubricas_mapa = [];
        $tipo_moodle_mapa = [];
        $valores_unitarios_mapa = [];

        if ($id_silabo > 0) {
            $rubs = DB::table('silabo_rubricas')->where('id_silabo', $id_silabo)->get();
            foreach ($rubs as $rub_row) {
                $nom_norm = str_replace(['á', 'é', 'í', 'ó', 'ú'], ['a', 'e', 'i', 'o', 'u'], mb_strtolower(trim((string) $rub_row->nombre), 'UTF-8'));
                $rubricas_mapa[$nom_norm] = $rub_row;
                if (substr($nom_norm, -1) === 's') {
                    $rubricas_mapa[substr($nom_norm, 0, -1)] = $rub_row;
                } else {
                    $rubricas_mapa[$nom_norm . 's'] = $rub_row;
                }
            }

            $evs = DB::table('silabo_evaluacion')->where('id_silabo', $id_silabo)->get();
            foreach ($evs as $ev_row) {
                $rub_norm = str_replace(['á', 'é', 'í', 'ó', 'ú'], ['a', 'e', 'i', 'o', 'u'], mb_strtolower(trim((string) $ev_row->rubro), 'UTF-8'));
                $tipo_moodle = $ev_row->tipo_moodle ?? null;
                $porc = (float) ($ev_row->porcentaje ?? 0);
                $cant = (int) ($ev_row->cantidad ?? 0);
                $val_unit = $cant > 0 ? ($porc / $cant) : 0;

                if (!empty($tipo_moodle)) {
                    $tipo_moodle_mapa[$rub_norm] = $tipo_moodle;
                }
                $valores_unitarios_mapa[$rub_norm] = $val_unit;

                if (substr($rub_norm, -1) === 's') {
                    if (!empty($tipo_moodle)) {
                        $tipo_moodle_mapa[substr($rub_norm, 0, -1)] = $tipo_moodle;
                    }
                    $valores_unitarios_mapa[substr($rub_norm, 0, -1)] = $val_unit;
                } else {
                    if (!empty($tipo_moodle)) {
                        $tipo_moodle_mapa[$rub_norm . 's'] = $tipo_moodle;
                    }
                    $valores_unitarios_mapa[$rub_norm . 's'] = $val_unit;
                }
            }
        }

        if (!empty($item->actividades_moodle)) {
            $acts = json_decode((string) $item->actividades_moodle, true);
            if (is_array($acts)) {
                foreach ($acts as $act) {
                    $tipo_act = (string) ($act['tipo'] ?? '');
                    $tipo_norm_act = str_replace(['á', 'é', 'í', 'ó', 'ú'], ['a', 'e', 'i', 'o', 'u'], mb_strtolower(trim($tipo_act), 'UTF-8'));

                    $nombre_act_final = trim((string) ($act['nombre'] ?? ''));
                    if ($nombre_act_final === '') {
                        $nombre_act_final = trim($tipo_act) !== '' ? trim($tipo_act) : 'Actividad';
                    }

                    $act_name_norm = str_replace(['á', 'é', 'í', 'ó', 'ú'], ['a', 'e', 'i', 'o', 'u'], mb_strtolower($nombre_act_final, 'UTF-8'));

                    if (
                        str_contains($act_name_norm, 'quiz') ||
                        str_contains($act_name_norm, 'prueba') ||
                        str_contains($act_name_norm, 'cuestionario') ||
                        str_contains($act_name_norm, 'examen') ||
                        str_contains($act_name_norm, 'corto') ||
                        str_contains($act_name_norm, 'corta') ||
                        str_contains($act_name_norm, 'evaluacion')
                    ) {
                        $modname_mapped = 'quiz';
                    } elseif (
                        str_contains($act_name_norm, 'foro') ||
                        str_contains($act_name_norm, 'forum') ||
                        str_contains($act_name_norm, 'debate')
                    ) {
                        $modname_mapped = 'forum';
                    } else {
                        $modname_mapped = $tipo_moodle_mapa[$tipo_norm_act] ?? self::mapActivityTypeToMoodle($tipo_act);
                    }

                    $grade_val = $valores_unitarios_mapa[$tipo_norm_act] ?? 10.0;

                    $res_act = self::callBridge([
                        'action' => 'create_act',
                        'courseid' => $moodle_id,
                        'semana' => $section_num,
                        'modname' => $modname_mapped,
                        'name' => $nombre_act_final,
                        'intro' => $act['intro'] ?? '',
                        'cron_id' => $item->id_cronograma,
                        'fecha_semana' => $item->fecha ?? date('Y-m-d'),
                        'grade' => $grade_val,
                    ]);

                    if (empty($res_act['success'])) {
                        return [
                            'success' => false,
                            'message' => "Error al crear '{$nombre_act_final}' ({$modname_mapped}) en Moodle: " . ($res_act['message'] ?? 'Respuesta vacía'),
                        ];
                    }

                    // Vincular rúbrica automáticamente (solo actividades sumativas > 0%; orden mayor->menor y nivel inferior en 0)
                    $valor_act_rub = (float) ($valores_unitarios_mapa[$tipo_norm_act] ?? 0);
                    $es_no_evaluada = ($valor_act_rub <= 0) || str_contains($tipo_norm_act, 'no evaluada') || str_contains($tipo_norm_act, 'formativa');
                    if (!$es_no_evaluada && in_array($modname_mapped, ['assign', 'quiz'], true) && !empty($res_act['cm_id'])) {
                        $rubrica_match = $rubricas_mapa[$tipo_norm_act] ?? null;
                        if ($rubrica_match && !empty($rubrica_match->contenido_json)) {
                            $rub_payload = json_decode((string) $rubrica_match->contenido_json, true);
                            if (is_array($rub_payload) && !empty($rub_payload['columnas']) && count($rub_payload['columnas']) > 1) {
                                $rub_scores = [];
                                foreach ($rub_payload['columnas'] as $r_idx => $r_col) {
                                    if (preg_match('/\(\s*(\d+(?:[,\.]\d+)?)\s*(?:pts?\.?|puntos?)?\s*\)/i', (string) $r_col, $rm)) {
                                        $rub_scores[] = (float) str_replace(',', '.', $rm[1]);
                                    } else {
                                        $rub_scores[] = (float) (count($rub_payload['columnas']) - $r_idx);
                                    }
                                }
                                $last_c_idx = count($rub_payload['columnas']) - 1;
                                if ($rub_scores[0] < $rub_scores[$last_c_idx]) {
                                    $rub_payload['columnas'] = array_reverse($rub_payload['columnas']);
                                    $rub_scores = array_reverse($rub_scores);
                                    if (!empty($rub_payload['filas']) && is_array($rub_payload['filas'])) {
                                        foreach ($rub_payload['filas'] as &$r_fila) {
                                            if (isset($r_fila['valores']) && is_array($r_fila['valores'])) {
                                                $r_fila['valores'] = array_reverse($r_fila['valores']);
                                            }
                                        }
                                        unset($r_fila);
                                    }
                                }
                                $min_idx = 0;
                                $min_val = $rub_scores[0];
                                foreach ($rub_scores as $s_idx => $s_val) {
                                    if ($s_val <= $min_val) {
                                        $min_val = $s_val;
                                        $min_idx = $s_idx;
                                    }
                                }
                                $rub_payload['columnas'][$min_idx] = preg_replace('/\(\s*[\d\.,]+(?:\s*(?:pts?\.?|puntos?))?\s*\)/i', '(0)', (string) $rub_payload['columnas'][$min_idx]);
                                if (!str_contains((string) $rub_payload['columnas'][$min_idx], '(0)')) {
                                    $rub_payload['columnas'][$min_idx] = trim(preg_replace('/\s*\([^)]*\)/', '', (string) $rub_payload['columnas'][$min_idx])) . ' (0)';
                                }
                                $rub_json_clean = json_encode($rub_payload, JSON_UNESCAPED_UNICODE);
                            } else {
                                $rub_json_clean = (string) $rubrica_match->contenido_json;
                            }

                            self::callBridge([
                                'action' => 'create_rubric',
                                'courseid' => $moodle_id,
                                'cmid' => $res_act['cm_id'],
                                'modname' => $modname_mapped,
                                'rubric_name' => $rubrica_match->nombre,
                                'rubric_json' => $rub_json_clean,
                            ]);
                        }
                    }
                }
            }
        }

        $curso->update([
            'check_moodle' => 1,
            'check_actividades' => 1,
        ]);

        return ['success' => true, 'message' => 'Semana sincronizada.'];
    }

    /**
     * Limpieza segura de curso en Moodle (módulos, calificaciones y curso).
     */
    public static function forceDeleteCourse(int $moodle_course_id): array
    {
        if ($moodle_course_id <= 1) {
            return ['success' => false, 'message' => 'ID de curso Moodle inválido.'];
        }

        return self::callBridge([
            'action' => 'force_delete_course',
            'courseid' => $moodle_course_id,
        ]);
    }

    /**
     * Ejecuta auditoría QA post-sincronización de un curso en Moodle.
     */
    public static function testCourseQa(int $id_curso, int $moodle_id = 0): array
    {
        if ($moodle_id <= 0) {
            $curso = CursoActivo::find($id_curso);
            $moodle_id = (int) ($curso->id_moodle ?? ($curso->moodle_course_id ?? 0));
        }
        if ($moodle_id <= 0) {
            return ['success' => false, 'message' => 'Este curso aún no tiene un ID de Moodle asociado.'];
        }
        return self::callBridge([
            'action' => 'test_course_qa',
            'courseid' => $moodle_id,
        ]);
    }
}
