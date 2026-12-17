<?php

namespace App\Services;

use App\Models\CursoActivo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Exception;

class MoodleGradebookService
{
    /**
     * Sincroniza las calificaciones desde el Gradebook de Moodle hacia Inbox BPM.
     *
     * @param int $id_curso ID del curso activo
     * @return array
     * @throws Exception
     */
    public static function sincronizar(int $id_curso, bool $confirmarFaltantes = false, bool $omitirFaltantes = false): array
    {
        // 1. Obtener datos del curso activo
        $curso = CursoActivo::with(['planEstudio', 'profesor'])->findOrFail($id_curso);

        if ((int)($curso->check_acta ?? 0) === 1) {
            throw new \Exception("El acta de este curso ya se encuentra sellada (cerrada) y no permite sincronizar ni modificar calificaciones.");
        }

        $moodle_course_id = intval($curso->id_moodle ?? ($curso->moodle_course_id ?? 0));
        if ($moodle_course_id <= 0) {
            throw new Exception("Este curso aún no tiene un Aula Virtual sincronizada en Moodle (ID de curso Moodle ausente). Por favor sincronice el curso primero con el botón de Moodle.");
        }

        // 2. Obtener Rubros de Evaluación del Sílabo Activo
        $prof_id = intval($curso->id_profesor ?? 0);
        $silabo = DB::table('silabos')
            ->where('id_plan', $curso->id_plan)
            ->orderByRaw('(id_profesor = ?) DESC', [$prof_id])
            ->orderBy('id_silabo', 'desc')
            ->first();

        if (!$silabo) {
            throw new Exception("No se encontró un sílabo registrado para este curso.");
        }

        $rubros = DB::table('silabo_evaluacion')
            ->where('id_silabo', $silabo->id_silabo)
            ->orderBy('id_evaluacion', 'asc')
            ->get()
            ->map(function ($r) {
                return [
                    'id_rubro' => intval($r->id_evaluacion),
                    'rubro' => trim($r->rubro),
                    'porcentaje' => floatval($r->porcentaje),
                    'tipo_moodle' => trim($r->tipo_moodle ?? ''),
                    'cantidad' => intval($r->cantidad ?? 1)
                ];
            })
            ->toArray();

        if (empty($rubros)) {
            throw new Exception("El sílabo de este curso no tiene rubros de evaluación configurados.");
        }

        // 3. Consultar Calificaciones en Moodle Bridge
        $defaultBridgeUrl = rtrim(config('cliente.campus_virtual', 'https://virtual.cefi.cr'), '/') . '/webservice/moodle_bridge.php';
        $bridge_url = config('services.moodle.url', $defaultBridgeUrl);
        $auth_token = config('services.moodle.token', '');

        $response = Http::asForm()->timeout(60)->post($bridge_url, [
            'token' => $auth_token,
            'action' => 'get_course_grades',
            'courseid' => $moodle_course_id
        ]);

        if ($response->failed()) {
            throw new Exception("Error de red al conectar con Moodle Bridge: HTTP " . $response->status());
        }

        $moodle_data = $response->json();
        if (!$moodle_data || !isset($moodle_data['success']) || !$moodle_data['success']) {
            $msg = $moodle_data['message'] ?? 'Respuesta no válida del aula virtual.';
            throw new Exception("Moodle devolvió un mensaje: " . $msg);
        }

        $student_grades = $moodle_data['student_grades'] ?? [];
        if (empty($student_grades)) {
            throw new Exception("No se encontraron estudiantes matriculados o con calificaciones en Moodle para este curso.");
        }

        // 4. Cargar Matrículas Locales de Inbox
        $cargarAlumnos = function () use ($id_curso, $prof_id) {
            return DB::table('matriculas as m')
                ->join('usuarios as u', 'm.id_estudiante', '=', 'u.id')
                ->select('m.id_matricula', 'm.id_estudiante', 'u.nombre', 'u.apellidos', 'u.email', 'u.id_moodle', 'u.cedula')
                ->where('m.id_curso_activo', $id_curso)
                ->where(function ($q) use ($prof_id) {
                    if ($prof_id > 0) {
                        $q->where('u.id', '!=', $prof_id);
                    }
                })
                ->get();
        };

        $alumnos_inbox = $cargarAlumnos();

        // 4b. Detectar estudiantes en Moodle que faltan en Inbox
        $prof_email = strtolower(trim($curso->profesor->email ?? ''));
        $prof_id_moodle = intval($curso->profesor->id_moodle ?? 0);
        $faltantes_moodle = [];

        foreach ($student_grades as $m_stu) {
            $m_uid = intval($m_stu['userid'] ?? 0);
            $m_email = strtolower(trim($m_stu['email'] ?? ''));
            $m_ced = trim($m_stu['idnumber'] ?? '');
            $m_fn = trim($m_stu['firstname'] ?? '');
            $m_ln = trim($m_stu['lastname'] ?? '');
            $m_full = trim($m_fn . ' ' . $m_ln) ?: ($m_email ?: "Usuario Moodle #{$m_uid}");

            if ($m_email === '' && $m_uid <= 0) continue;
            if (($prof_id_moodle > 0 && $m_uid === $prof_id_moodle) || ($prof_email !== '' && $m_email === $prof_email)) {
                continue;
            }

            $ya_en_inbox = false;
            foreach ($alumnos_inbox as $al) {
                if ($m_email !== '' && strtolower(trim($al->email ?? '')) === $m_email) { $ya_en_inbox = true; break; }
                if ($m_uid > 0 && intval($al->id_moodle ?? 0) === $m_uid) { $ya_en_inbox = true; break; }
                if ($m_ced !== '' && trim($al->cedula ?? '') === $m_ced) { $ya_en_inbox = true; break; }
            }
            if ($ya_en_inbox) continue;

            $uExistente = null;
            if ($m_uid > 0) {
                $uExistente = DB::table('usuarios')->where('id_moodle', $m_uid)->first();
            }
            if (!$uExistente && $m_email !== '') {
                $uExistente = DB::table('usuarios')->whereRaw('LOWER(email) = ?', [$m_email])->first();
            }
            if ($uExistente && intval($uExistente->id) === $prof_id && $prof_id > 0) {
                continue;
            }

            $faltantes_moodle[] = [
                'userid' => $m_uid,
                'firstname' => $m_fn ?: 'Estudiante',
                'lastname' => $m_ln,
                'nombre_completo' => $m_full,
                'email' => $m_email,
                'idnumber' => $m_ced,
                'id_usuario_inbox' => $uExistente ? intval($uExistente->id) : 0,
                'existe_en_inbox' => (bool)$uExistente,
            ];
        }

        $matriculados_auto = 0;
        if (!empty($faltantes_moodle)) {
            if ($confirmarFaltantes) {
                $rolEst = DB::table('roles')
                    ->whereRaw("LOWER(nombre) LIKE '%estudiante%' OR LOWER(nombre) LIKE '%alumno%'")
                    ->first();
                $defaultRolId = $rolEst ? intval($rolEst->id) : 2;

                foreach ($faltantes_moodle as $f) {
                    $idEstNuevo = intval($f['id_usuario_inbox']);
                    if ($idEstNuevo <= 0) {
                        $idEstNuevo = DB::table('usuarios')->insertGetId([
                            'id_moodle' => $f['userid'],
                            'nombre' => $f['firstname'],
                            'apellidos' => $f['lastname'],
                            'email' => $f['email'],
                            'cedula' => $f['idnumber'],
                            'password' => bcrypt(bin2hex(random_bytes(10))),
                            'id_rol' => $defaultRolId,
                            'origen' => 'moodle',
                        ]);
                    } elseif ($f['userid'] > 0) {
                        DB::table('usuarios')
                            ->where('id', $idEstNuevo)
                            ->where(function ($q) {
                                $q->whereNull('id_moodle')->orWhere('id_moodle', 0);
                            })
                            ->update(['id_moodle' => $f['userid']]);
                    }

                    if ($idEstNuevo > 0) {
                        $existeMat = DB::table('matriculas')
                            ->where('id_estudiante', $idEstNuevo)
                            ->where('id_curso_activo', $id_curso)
                            ->exists();
                        if (!$existeMat) {
                            DB::table('matriculas')->insert([
                                'id_estudiante' => $idEstNuevo,
                                'id_curso_activo' => $id_curso,
                            ]);
                            $matriculados_auto++;
                        }
                    }
                }
                $alumnos_inbox = $cargarAlumnos();
            } elseif (!$omitirFaltantes) {
                return [
                    'needs_enrollment' => true,
                    'faltantes' => $faltantes_moodle,
                    'total_procesados' => 0,
                    'notas_insertadas' => 0,
                    'matriculados_auto' => 0,
                    'detalles' => [],
                ];
            }
        }

        if ($alumnos_inbox->isEmpty()) {
            throw new Exception("No hay estudiantes matriculados en Inbox para este curso.");
        }

        // Helper de normalización para comparación de textos
        $normalizar = function ($str) {
            $str = mb_strtolower(trim((string)$str), 'UTF-8');
            $str = str_replace(['á', 'é', 'í', 'ó', 'ú', 'ñ', '.'], ['a', 'e', 'i', 'o', 'u', 'n', ''], $str);
            $str = preg_replace('/\s*\d+(?:[.,]\d+)?\s*(?:pts?|puntos?)\b/i', '', $str);
            return trim(preg_replace('/\s+/', ' ', $str));
        };

        $singularizar = function ($str) {
            $palabras = explode(' ', trim((string)$str));
            $res = [];
            foreach ($palabras as $p) {
                if (strlen($p) >= 4) {
                    $p = preg_replace('/(es|s)$/i', '', $p);
                }
                if ($p !== '') {
                    $res[] = $p;
                }
            }
            return implode(' ', $res);
        };

        $alumnos_procesados = 0;
        $notas_insertadas = 0;
        $detalles_alumnos = [];

        foreach ($alumnos_inbox as $alum) {
            $email_inbox = strtolower(trim($alum->email ?? ''));
            $id_moodle_inbox = intval($alum->id_moodle ?? 0);
            $cedula_inbox = trim($alum->cedula ?? '');
            $id_mat = intval($alum->id_matricula);

            // Emparejar estudiante en Moodle
            $moodle_student = null;
            foreach ($student_grades as $m_stu) {
                if (!empty($email_inbox) && strtolower(trim($m_stu['email'] ?? '')) === $email_inbox) {
                    $moodle_student = $m_stu;
                    break;
                }
                if ($id_moodle_inbox > 0 && intval($m_stu['userid'] ?? 0) === $id_moodle_inbox) {
                    $moodle_student = $m_stu;
                    break;
                }
                if (!empty($cedula_inbox) && trim($m_stu['idnumber'] ?? '') === $cedula_inbox) {
                    $moodle_student = $m_stu;
                    break;
                }
            }

            if (!$moodle_student) {
                continue;
            }

            $alumnos_procesados++;
            $suma_final_obtenida = 0.0;
            $notas_del_alumno = [];

            // Asignar cada actividad de Moodle al único rubro más específico
            $rubro_grades = [];
            if (!empty($moodle_student['grades'])) {
                foreach ($moodle_student['grades'] as $item_id => $grade_info) {
                    if (($grade_info['itemtype'] ?? '') === 'course') continue;
                    if (isset($grade_info['grademax']) && floatval($grade_info['grademax']) <= 0) continue;

                    $item_name_norm = $normalizar($grade_info['itemname'] ?? '');
                    if ($item_name_norm === '' || preg_match('/\bforo completo$/i', $item_name_norm)) {
                        continue;
                    }
                    $item_name_sing = $singularizar($item_name_norm);

                    $best_rubro_id = null;
                    $best_score = 0;

                    foreach ($rubros as $rubro) {
                        $id_rubro = $rubro['id_rubro'];
                        $rubro_nombre_norm = $normalizar($rubro['rubro']);
                        $rubro_nombre_sing = $singularizar($rubro_nombre_norm);
                        $tipo_moodle_rubro = $normalizar($rubro['tipo_moodle'] ?? '');
                        $tipo_moodle_sing = $singularizar($tipo_moodle_rubro);

                        $score = 0;

                        // 1. Frase completa o singular substring
                        if ($rubro_nombre_norm !== '' && (
                            strpos($item_name_norm, $rubro_nombre_norm) !== false ||
                            strpos($rubro_nombre_norm, $item_name_norm) !== false ||
                            ($rubro_nombre_sing !== '' && (strpos($item_name_sing, $rubro_nombre_sing) !== false || strpos($rubro_nombre_sing, $item_name_sing) !== false))
                        )) {
                            $score = max($score, 1000 + strlen($rubro_nombre_norm));
                        }

                        // 2. Coincidencia por tipo_moodle
                        if ($tipo_moodle_rubro !== '' && (
                            strpos($item_name_norm, $tipo_moodle_rubro) !== false ||
                            ($tipo_moodle_sing !== '' && strpos($item_name_sing, $tipo_moodle_sing) !== false)
                        )) {
                            $score = max($score, 500 + strlen($tipo_moodle_rubro));
                        }

                        // 3. Palabras clave (>= 4 caracteres)
                        $keywords = explode(' ', $rubro_nombre_norm);
                        foreach ($keywords as $kw) {
                            $kw_sing = $singularizar($kw);
                            if (strlen($kw) >= 4 && (strpos($item_name_norm, $kw) !== false || ($kw_sing !== '' && strpos($item_name_sing, $kw_sing) !== false))) {
                                $score = max($score, 100 + strlen($kw));
                            }
                        }

                        if ($score > $best_score) {
                            $best_score = $score;
                            $best_rubro_id = $id_rubro;
                        }
                    }

                    if ($best_rubro_id !== null && $best_score > 0) {
                        // Tratar entregas vacías (percentage === null) como 0.0
                        $pct = (isset($grade_info['percentage']) && $grade_info['percentage'] !== null)
                            ? floatval($grade_info['percentage'])
                            : 0.0;
                        $rubro_grades[$best_rubro_id][] = $pct;
                    }
                }
            }

            // Mapear cada rubro del sílabo
            foreach ($rubros as $rubro) {
                $id_rubro = $rubro['id_rubro'];
                $porcentaje_max = $rubro['porcentaje'];
                $calificaciones_coincidentes = $rubro_grades[$id_rubro] ?? [];

                $nota_obtenida_rubro = 0.0;

                if (!empty($calificaciones_coincidentes)) {
                    $promedio_porcentaje = array_sum($calificaciones_coincidentes) / count($calificaciones_coincidentes);
                    $nota_obtenida_rubro = round(($promedio_porcentaje / 100.0) * $porcentaje_max, 2);
                } else {
                    if (count($rubros) === 1 && isset($moodle_student['course_total_percentage']) && $moodle_student['course_total_percentage'] !== null) {
                        $nota_obtenida_rubro = round((floatval($moodle_student['course_total_percentage']) / 100.0) * $porcentaje_max, 2);
                    } else {
                        // Preservar nota previamente ingresada en Inbox si existe
                        $prev = DB::table('notas_rubros')
                            ->where('id_matricula', $id_mat)
                            ->where('id_rubro', $id_rubro)
                            ->value('calificacion_obtenida');
                        if ($prev !== null) {
                            $nota_obtenida_rubro = floatval($prev);
                        }
                    }
                }

                $nota_obtenida_rubro = max(0.0, min($porcentaje_max, $nota_obtenida_rubro));
                $suma_final_obtenida += $nota_obtenida_rubro;
                $notas_del_alumno[$id_rubro] = $nota_obtenida_rubro;

                // Guardar en notas_rubros (upsert)
                DB::table('notas_rubros')->updateOrInsert(
                    ['id_matricula' => $id_mat, 'id_rubro' => $id_rubro],
                    ['calificacion_obtenida' => $nota_obtenida_rubro, 'fecha_registro' => now()]
                );
                $notas_insertadas++;
            }

            // Actualizar nota final oficial en matriculas (redondeada al entero más cercano)
            $suma_final_obtenida = round($suma_final_obtenida, 0, PHP_ROUND_HALF_UP);
            DB::table('matriculas')
                ->where('id_matricula', $id_mat)
                ->update(['calificacion' => $suma_final_obtenida]);

            $detalles_alumnos[] = [
                'id_matricula' => $id_mat,
                'nombre' => trim($alum->nombre . ' ' . ($alum->apellidos ?? '')),
                'nota_final' => $suma_final_obtenida,
                'condicion' => ($suma_final_obtenida >= 70.0) ? 'Aprobado' : 'Reprobado',
                'rubros' => $notas_del_alumno
            ];
        }

        // Actualizar banderas de cierre en cursos_activos
        DB::table('cursos_activos')
            ->where('id_curso_activo', $id_curso)
            ->update([
                'check_calificaciones' => 1,
                'check_promedios' => 1
            ]);

        return [
            'total_procesados' => $alumnos_procesados,
            'notas_insertadas' => $notas_insertadas,
            'matriculados_auto' => $matriculados_auto,
            'detalles' => $detalles_alumnos
        ];
    }
}
