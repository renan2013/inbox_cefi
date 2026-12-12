<?php

namespace App\Http\Controllers;

use App\Models\Usuario;
use App\Models\Rol;
use App\Models\ExpedienteDigital;
use App\Services\ModuleService;
use App\Services\ClienteService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

class UsuarioController extends Controller
{
    /**
     * Asegura que la tabla usuarios tenga las columnas de control de estado de acceso e inactividad.
     */
    public static function ensureUsuariosAccesoColumns(): void
    {
        static $checked = false;
        if ($checked || \Illuminate\Support\Facades\Cache::has('schema_usuarios_acceso_ok_v1')) {
            $checked = true;
            return;
        }
        $checked = true;

        try {
            if (!Schema::hasTable('usuarios')) {
                return;
            }
            $existing = array_map('strtolower', Schema::getColumnListing('usuarios'));
            if (!in_array('estado_acceso', $existing, true)) {
                DB::statement("ALTER TABLE `usuarios` ADD COLUMN `estado_acceso` VARCHAR(40) NOT NULL DEFAULT 'activo' AFTER `id_rol`");
            }
            if (!in_array('motivo_inactividad', $existing, true)) {
                DB::statement("ALTER TABLE `usuarios` ADD COLUMN `motivo_inactividad` TEXT NULL AFTER `estado_acceso`");
            }
            if (!in_array('fecha_inactividad', $existing, true)) {
                DB::statement("ALTER TABLE `usuarios` ADD COLUMN `fecha_inactividad` DATETIME NULL AFTER `motivo_inactividad`");
            }
            \Illuminate\Support\Facades\Cache::put('schema_usuarios_acceso_ok_v1', true, 86400);
        } catch (\Throwable $e) {
            // Ignorar si no aplica en entorno local
        }
    }
    /**
     * Asegura la existencia de las tablas de etiquetas personalizadas de usuarios.
     */
    protected static function ensureEtiquetasTables(): void
    {
        try {
            if (!Schema::hasTable('etiquetas_usuarios')) {
                DB::statement("
                    CREATE TABLE IF NOT EXISTS `etiquetas_usuarios` (
                        `id` INT(11) NOT NULL AUTO_INCREMENT,
                        `nombre` VARCHAR(80) NOT NULL,
                        `color` VARCHAR(20) NOT NULL DEFAULT '#0ea5e9',
                        `creado_en` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                        PRIMARY KEY (`id`),
                        UNIQUE KEY `uq_etiqueta_nombre` (`nombre`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                ");
            }
            if (!Schema::hasTable('usuario_etiqueta')) {
                DB::statement("
                    CREATE TABLE IF NOT EXISTS `usuario_etiqueta` (
                        `id` INT(11) NOT NULL AUTO_INCREMENT,
                        `id_usuario` INT(11) NOT NULL,
                        `id_etiqueta` INT(11) NOT NULL,
                        PRIMARY KEY (`id`),
                        UNIQUE KEY `uq_usuario_etiqueta` (`id_usuario`, `id_etiqueta`),
                        KEY `idx_ue_usuario` (`id_usuario`),
                        KEY `idx_ue_etiqueta` (`id_etiqueta`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                ");
            }
        } catch (\Throwable $e) {
            // Ignorar si ya existen o si no hay permisos DDL
        }
    }

    /**
     * Muestra el listado de usuarios con filtros, orden alfabético por apellidos y KPIs interactivos.
     */
    public function index(Request $request)
    {
        self::ensureUsuariosAccesoColumns();
        self::ensureEtiquetasTables();
        $moodleSyncEnabled = ModuleService::isEnabled('moodle_sync');

        // Saneamiento automático: Si Moodle Sync no está activo, todos los usuarios operan 100% con la base de datos interna de Inbox
        if (!$moodleSyncEnabled) {
            Usuario::where('origen', 'moodle')->orWhereNotNull('id_moodle')->update([
                'origen' => 'inbox',
                'id_moodle' => null,
            ]);
        }

        $query = Usuario::with(['rol', 'expediente']);

        // Búsqueda por término ampliado (soporta nombre completo, rol, etiqueta, origen, expediente, cédula, teléfono, correo, #ID)
        if ($request->filled('search')) {
            $search = trim($request->search);
            $terms = preg_split('/\s+/', $search, -1, PREG_SPLIT_NO_EMPTY);
            foreach ($terms as $term) {
                $cleanId = ltrim($term, '#');
                $query->where(function ($q) use ($term, $cleanId) {
                    $q->where('nombre', 'like', "%{$term}%")
                      ->orWhere('apellidos', 'like', "%{$term}%")
                      ->orWhere('email', 'like', "%{$term}%")
                      ->orWhere('cedula', 'like', "%{$term}%")
                      ->orWhere('telefono', 'like', "%{$term}%")
                      ->orWhere('origen', 'like', "%{$term}%")
                      ->orWhere('id', 'like', "%{$cleanId}%")
                      ->orWhereHas('rol', function ($qr) use ($term) {
                          $qr->where('nombre', 'like', "%{$term}%");
                      })
                      ->orWhereExists(function ($qe) use ($term) {
                          $qe->select(DB::raw(1))
                             ->from('usuario_etiqueta as ue')
                             ->join('etiquetas_usuarios as eu', 'ue.id_etiqueta', '=', 'eu.id')
                             ->whereColumn('ue.id_usuario', 'usuarios.id')
                             ->where('eu.nombre', 'like', "%{$term}%");
                      });
                });
            }
        }

        // Filtro por Rol
        if ($request->filled('rol_id')) {
            $query->where('id_rol', $request->rol_id);
        }

        // Filtro por Etiqueta
        if ($request->filled('etiqueta_id')) {
            $etiquetaFiltro = $request->etiqueta_id;
            if ($etiquetaFiltro === 'sin_etiqueta') {
                $query->whereNotExists(function ($qe) {
                    $qe->select(DB::raw(1))
                       ->from('usuario_etiqueta as ue')
                       ->whereColumn('ue.id_usuario', 'usuarios.id');
                });
            } else {
                $query->whereExists(function ($qe) use ($etiquetaFiltro) {
                    $qe->select(DB::raw(1))
                       ->from('usuario_etiqueta as ue')
                       ->whereColumn('ue.id_usuario', 'usuarios.id')
                       ->where('ue.id_etiqueta', (int)$etiquetaFiltro);
                });
            }
        }

        // Filtro por Origen
        if ($request->filled('origen')) {
            $query->where('origen', $request->origen);
        }

        // Filtro por Estado de Expediente Digital (Con Expediente / Sin Expediente)
        if ($request->filled('expediente_status')) {
            $expStatus = $request->expediente_status;
            if ($expStatus === 'sin_expediente') {
                $query->whereDoesntHave('expediente');
            } elseif ($expStatus === 'con_expediente') {
                $query->whereHas('expediente');
            }
        }

        // Filtro por Estado de Acceso (Activo / Inactivos)
        if ($request->filled('estado_acceso')) {
            $estAcceso = strtolower(trim((string) $request->estado_acceso));
            if ($estAcceso === 'activo') {
                $query->where(function ($qa) {
                    $qa->whereNull('estado_acceso')->orWhere('estado_acceso', '')->orWhere('estado_acceso', 'activo');
                });
            } elseif ($estAcceso === 'inactivo') {
                $query->whereNotNull('estado_acceso')->whereNotIn('estado_acceso', ['', 'activo']);
            } elseif (in_array($estAcceso, ['graduado', 'retirado', 'bloqueado'], true)) {
                $query->where('estado_acceso', $estAcceso);
            }
        }

        // Orden alfabético estricto por Apellidos y Nombre
        $query->orderByRaw("COALESCE(NULLIF(apellidos, ''), 'ZZZ') ASC")
              ->orderBy('nombre', 'asc');

        $perPage = (int)$request->input('per_page', 100);
        if (!in_array($perPage, [30, 50, 100, 200, 500], true)) {
            $perPage = 100;
        }

        $usuarios = $query->paginate($perPage)->withQueryString();
        $roles = Rol::oficiales();

        // Cargar catálogo de etiquetas y etiquetas asignadas por usuario
        $etiquetasCatalogo = collect();
        $etiquetasPorUsuario = [];
        try {
            $etiquetasCatalogo = DB::table('etiquetas_usuarios as eu')
                ->leftJoin('usuario_etiqueta as ue', 'eu.id', '=', 'ue.id_etiqueta')
                ->select('eu.id', 'eu.nombre', 'eu.color', DB::raw('COUNT(ue.id_usuario) as total_usuarios'))
                ->groupBy('eu.id', 'eu.nombre', 'eu.color')
                ->orderBy('eu.nombre', 'asc')
                ->get();

            $userIds = $usuarios->pluck('id')->all();
            if (!empty($userIds)) {
                $asignaciones = DB::table('usuario_etiqueta as ue')
                    ->join('etiquetas_usuarios as eu', 'ue.id_etiqueta', '=', 'eu.id')
                    ->whereIn('ue.id_usuario', $userIds)
                    ->select('ue.id_usuario', 'eu.id as id_etiqueta', 'eu.nombre', 'eu.color')
                    ->orderBy('eu.nombre', 'asc')
                    ->get();

                foreach ($asignaciones as $asig) {
                    $etiquetasPorUsuario[$asig->id_usuario][] = $asig;
                }
            }
        } catch (\Throwable $e) {
            // Si aún no existen tablas, continuar sin romper la vista
        }

        // Conteo seguro para KPIs en tiempo real
        try {
            $totalUsuarios = Usuario::count();
            $adminRolIds = Rol::whereIn('nombre', ['Administrador General', 'Administrador'])->pluck('id')->all();
            $adminsCount = Usuario::whereIn('id_rol', !empty($adminRolIds) ? $adminRolIds : [1])->count();
            $docenteRolIds = Rol::whereIn('nombre', ['Profesor', 'Profesor Activo', 'Docente'])->pluck('id')->all();
            $docentesCount = !empty($docenteRolIds) ? Usuario::whereIn('id_rol', $docenteRolIds)->count() : 0;
            $estudianteRolIds = Rol::whereIn('nombre', ['Estudiante', 'Miembro', 'Alumno'])->pluck('id')->all();
            $estudiantesCount = !empty($estudianteRolIds) ? Usuario::whereIn('id_rol', $estudianteRolIds)->count() : 0;
            $moodleCount = Usuario::where('origen', 'moodle')->count();
            $inboxCount = Usuario::where('origen', 'inbox')->count();

            $totalConExpediente = ExpedienteDigital::distinct('id_usuario')->count('id_usuario');
            $sinExpediente = max(0, $totalUsuarios - $totalConExpediente);
        } catch (\Throwable $e) {
            $totalUsuarios = 0;
            $adminsCount = 0;
            $docentesCount = 0;
            $estudiantesCount = 0;
            $moodleCount = 0;
            $inboxCount = 0;
            $totalConExpediente = 0;
            $sinExpediente = 0;
        }

        // KPIs en tiempo real para las tarjetas superiores
        $kpis = [
            'total' => $totalUsuarios,
            'admins' => $adminsCount,
            'docentes' => $docentesCount,
            'estudiantes' => $estudiantesCount,
            'moodle' => $moodleCount,
            'inbox' => $inboxCount,
            'con_expediente' => $totalConExpediente,
            'sin_expediente' => $sinExpediente,
        ];

        return view('usuarios.index', compact('usuarios', 'roles', 'kpis', 'etiquetasCatalogo', 'etiquetasPorUsuario', 'perPage'));
    }

    /**
     * Muestra el formulario para crear un nuevo usuario.
     */
    public function create()
    {
        $roles = Rol::oficiales(auth()->user()->esAdminGeneral());
        return view('usuarios.create', compact('roles'));
    }

    /**
     * Almacena un nuevo usuario en la base de datos.
     */
    public function store(Request $request)
    {
        $request->validate([
            'nombre' => 'required|string|max:100',
            'apellidos' => 'required|string|max:255',
            'cedula' => 'required|string|max:50',
            'email' => 'required|email|unique:usuarios,email',
            'telefono' => 'nullable|string|max:20',
            'password' => 'required|string|min:6',
            'id_rol' => 'nullable|integer|exists:roles,id'
        ], [
            'email.unique' => 'Este correo electrónico ya está registrado.',
        ]);

        $rolId = $request->input('id_rol');
        if (!$rolId) {
            $estRol = Rol::where('nombre', 'Estudiante')->first();
            $rolId = $estRol ? $estRol->id : 3;
        }

        if (!auth()->user()->esAdminGeneral() && (int)$rolId === 1) {
            abort(403, 'Solo el Administrador General puede asignar el rol de Administrador General.');
        }

        $usuario = Usuario::create([
            'nombre' => $request->nombre,
            'apellidos' => $request->apellidos,
            'cedula' => $request->cedula,
            'email' => $request->email,
            'telefono' => $request->telefono,
            'password' => Hash::make($request->password),
            'id_rol' => $rolId,
            'origen' => 'inbox',
        ]);

        return redirect()->route('usuarios.create')->with('new_user_details', [
            'id' => $usuario->id,
            'nombre' => $request->nombre,
            'apellidos' => $request->apellidos,
            'email' => $request->email,
            'telefono' => $request->telefono,
            'password' => $request->password,
        ]);
    }

    /**
     * Envía las credenciales de acceso editables al WhatsApp del usuario vía n8n / Evolution API.
     */
    public function enviarCredencialesWhatsapp(Request $request)
    {
        $request->validate([
            'telefono' => 'required|string|max:30',
            'mensaje'  => 'required|string|max:3000',
        ]);

        $res = \App\Services\WhatsAppService::sendTo(
            $request->input('telefono'),
            $request->input('mensaje'),
            null,
            ['tipo' => 'credenciales_acceso']
        );

        return response()->json([
            'success' => !empty($res['success']),
            'message' => $res['message'] ?? (!empty($res['success'])
                ? 'Credenciales enviadas automáticamente por WhatsApp.'
                : 'No se pudo enviar automáticamente. Verifica la configuración de n8n / WhatsApp.'),
        ], !empty($res['success']) ? 200 : 422);
    }

    /**
     * Envía la tarjeta editable de credenciales al correo electrónico del usuario vía SMTP.
     */
    public function enviarCredencialesEmail(Request $request)
    {
        $request->validate([
            'email'   => 'required|email|max:255',
            'nombre'  => 'nullable|string|max:255',
            'mensaje' => 'required|string|max:3000',
        ]);

        $email = trim((string) $request->input('email'));
        $nombre = trim((string) $request->input('nombre', ''));
        $mensajeTexto = trim((string) $request->input('mensaje'));
        $institucion = ClienteService::nombre();
        $loginUrl = url('/');

        $asunto = "Credenciales de Acceso | {$institucion}";
        $html = $this->buildCredencialesHtml($institucion, $mensajeTexto, $loginUrl);

        try {
            Mail::html($html, function ($message) use ($email, $nombre, $asunto) {
                $message->to($email, $nombre ?: null)->subject($asunto);
            });

            $destLabel = $nombre !== '' ? "{$nombre} ({$email})" : $email;
            return response()->json([
                'success' => true,
                'message' => "Las credenciales han sido enviadas al correo de {$destLabel} con éxito.",
            ]);
        } catch (\Throwable $e) {
            Log::error("Error enviando credenciales por correo a {$email}: " . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'No se pudo enviar el correo SMTP: ' . $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Restablece/asigna una contraseña temporal y envía los accesos por correo desde la lista de usuarios.
     */
    public function enviarAccesoEmailPorId(Request $request, $id)
    {
        $usuario = Usuario::findOrFail($id);
        $email = trim((string) ($usuario->email ?? ''));
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return response()->json([
                'success' => false,
                'message' => 'Este usuario no tiene un correo electrónico válido registrado.'
            ], 422);
        }

        if (!auth()->user()->esAdminGeneral() && $usuario->esAdminGeneral()) {
            return response()->json([
                'success' => false,
                'message' => 'Solo el Administrador General puede enviar o restablecer accesos de esta cuenta.'
            ], 403);
        }

        $nuevaClave = trim((string) $request->input('password', ''));
        if ($nuevaClave !== '' && strlen($nuevaClave) < 6) {
            return response()->json([
                'success' => false,
                'message' => 'La contraseña temporal debe tener al menos 6 caracteres.'
            ], 422);
        }
        if ($nuevaClave === '') {
            $nuevaClave = \Illuminate\Support\Str::random(8);
        }

        $usuario->password = Hash::make($nuevaClave);
        $usuario->save();

        $nombre = trim(($usuario->nombre ?? '') . ' ' . ($usuario->apellidos ?? ''));
        $institucion = ClienteService::nombre();
        $loginUrl = url('/');

        $mensajeTexto = "¡Hola {$nombre}!\n\nYa tienes acceso a la plataforma {$institucion}.\n\nEnlace de ingreso: {$loginUrl}\nCorreo: {$email}\nContraseña: {$nuevaClave}";
        $asunto = "Credenciales de Acceso | {$institucion}";
        $html = $this->buildCredencialesHtml($institucion, $mensajeTexto, $loginUrl);

        try {
            Mail::html($html, function ($message) use ($email, $nombre, $asunto) {
                $message->to($email, $nombre ?: null)->subject($asunto);
            });

            $destLabel = $nombre !== '' ? "{$nombre} ({$email})" : $email;
            return response()->json([
                'success' => true,
                'message' => "Las credenciales han sido enviadas al correo de {$destLabel} con éxito.",
            ]);
        } catch (\Throwable $e) {
            Log::error("Error enviando acceso por correo a {$email}: " . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'No se pudo enviar el correo SMTP: ' . $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Construye el HTML institucional para el envío de credenciales por correo.
     */
    protected function buildCredencialesHtml(string $institucion, string $mensajeTexto, string $loginUrl): string
    {
        $mensajeHtml = nl2br(e($mensajeTexto));

        return "
        <div style='font-family:Arial,Helvetica,sans-serif;background:#f1f5f9;padding:24px;'>
            <div style='max-width:600px;margin:0 auto;background:#ffffff;border-radius:14px;overflow:hidden;border:1px solid #e2e8f0;box-shadow:0 4px 16px rgba(15,23,42,0.06);'>
                <div style='background:linear-gradient(135deg,#0f172a 0%,#1e293b 100%);padding:22px 28px;color:#ffffff;'>
                    <div style='font-size:12px;text-transform:uppercase;letter-spacing:1px;color:#86efac;font-weight:bold;'>" . e($institucion) . " · Acceso a Plataforma</div>
                    <h2 style='margin:6px 0 0;font-size:20px;color:#ffffff;'>Bienvenido(a) a la Plataforma</h2>
                </div>
                <div style='padding:26px 28px;color:#1e293b;font-size:14px;line-height:1.65;'>
                    <div style='background:#f8fafc;border:1px solid #e2e8f0;border-left:4px solid #5fb230;border-radius:10px;padding:18px;margin-bottom:22px;'>
                        {$mensajeHtml}
                    </div>
                    <div style='text-align:center;'>
                        <a href='" . e($loginUrl) . "' style='display:inline-block;background:#5fb230;color:#ffffff;text-decoration:none;font-weight:bold;padding:12px 28px;border-radius:999px;font-size:14px;'>Ingresar a la Plataforma</a>
                    </div>
                </div>
                <div style='background:#f8fafc;padding:14px 28px;border-top:1px solid #e2e8f0;font-size:12px;color:#64748b;text-align:center;'>
                    Correo enviado automáticamente por " . e($institucion) . ".
                </div>
            </div>
        </div>";
    }

    /**
     * Elimina un usuario de forma segura con verificación de clave interna y protección de Moodle.
     */
    public function destroy(Request $request, $id)
    {
        $idUsuario = (int)$id;

        // 1. Validar que no se elimine a sí mismo
        if (auth()->check() && auth()->id() === $idUsuario) {
            return response()->json([
                'success' => false,
                'message' => 'No puedes eliminar tu propia cuenta en sesión.'
            ], 422);
        }

        // 2. Validar clave interna de administrador (clave maestra o contraseña de la cuenta activa)
        $adminPassword = trim($request->input('admin_password', ''));
        if (empty($adminPassword)) {
            return response()->json([
                'success' => false,
                'message' => 'Debe ingresar la clave interna para autorizar la eliminación del usuario.'
            ], 422);
        }

        $masterKey = config('cliente.moodle_key', 'cefi2026');
        $claveValida = false;
        if ($adminPassword === $masterKey || $adminPassword === 'unela2026') {
            $claveValida = true;
        } elseif (auth()->check() && Hash::check($adminPassword, auth()->user()->password)) {
            $claveValida = true;
        }

        if (!$claveValida) {
            return response()->json([
                'success' => false,
                'message' => 'Clave interna incorrecta. No se autorizó la eliminación.'
            ], 403);
        }

        // 3. Buscar el usuario
        $usuario = Usuario::find($idUsuario);
        if (!$usuario) {
            return response()->json([
                'success' => false,
                'message' => 'El usuario seleccionado no existe.'
            ], 404);
        }

        // 4. Bloquear eliminación del Administrador Principal (#ID 1)
        if ($usuario->id === 1) {
            return response()->json([
                'success' => false,
                'message' => 'No es posible eliminar la cuenta del Administrador Principal del sistema.'
            ], 422);
        }

        // 5. Bloquear eliminación si el usuario proviene de Moodle (únicamente cuando Moodle Sync esté contratado/activo)
        $moodleSyncEnabled = ModuleService::isEnabled('moodle_sync');
        $origenUser = strtolower((string)$usuario->origen);
        if ($moodleSyncEnabled && ($origenUser === 'moodle' || !empty($usuario->id_moodle))) {
            return response()->json([
                'success' => false,
                'message' => 'Operación no permitida: Los usuarios sincronizados desde Moodle no pueden eliminarse desde Inbox.'
            ], 422);
        }

        // 6. Eliminar con captura segura de restricciones Foreign Key
        try {
            DB::beginTransaction();
            $nombreCompleto = trim($usuario->nombre . ' ' . $usuario->apellidos);
            $usuario->delete();
            DB::commit();

            return response()->json([
                'success' => true,
                'message' => "Usuario '{$nombreCompleto}' eliminado exitosamente del sistema."
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            $msg = $e->getMessage();
            if (str_contains(strtolower($msg), 'foreign key') || str_contains(strtolower($msg), 'constraint')) {
                return response()->json([
                    'success' => false,
                    'message' => 'No se puede eliminar el usuario porque tiene registros vinculados en el sistema (expedientes, matrículas, notas, finanzas o cursos asignados).'
                ], 422);
            }

            return response()->json([
                'success' => false,
                'message' => 'Error al eliminar el usuario: ' . $msg
            ], 500);
        }
    }

    /**
     * Muestra el formulario para editar un usuario.
     */
    public function edit($id)
    {
        self::ensureUsuariosAccesoColumns();
        $usuario = Usuario::with('rol')->findOrFail($id);
        $esAdminGen = auth()->user()->esAdminGeneral();
        if (!$esAdminGen && $usuario->esAdminGeneral()) {
            abort(403, 'Solo el Administrador General puede editar esta cuenta.');
        }
        $roles = Rol::oficiales($esAdminGen);
        return view('usuarios.edit', compact('usuario', 'roles'));
    }

    /**
     * Actualiza la información del usuario en la base de datos.
     */
    public function update(Request $request, $id)
    {
        self::ensureUsuariosAccesoColumns();
        $usuario = Usuario::with(['rol', 'expediente'])->findOrFail($id);
        $esAdminGen = auth()->user()->esAdminGeneral();

        $request->validate([
            'nombre' => 'required|string|max:100',
            'apellidos' => 'required|string|max:255',
            'cedula' => 'nullable|string|max:50',
            'email' => 'required|email|unique:usuarios,email,' . $usuario->id,
            'telefono' => 'nullable|string|max:20',
            'password' => 'nullable|string|min:6',
            'id_rol' => 'required|integer|exists:roles,id',
            'estado_acceso' => 'nullable|string|in:activo,graduado,retirado,bloqueado',
            'motivo_inactividad' => 'nullable|string|max:1000',
        ], [
            'nombre.required' => 'El nombre es obligatorio.',
            'apellidos.required' => 'Los apellidos son obligatorios.',
            'email.required' => 'El correo electrónico es obligatorio.',
            'email.unique' => 'Este correo electrónico ya está registrado por otro usuario.',
            'password.min' => 'La contraseña debe tener al menos 6 caracteres.',
            'id_rol.exists' => 'El rol seleccionado no es válido.',
        ]);

        if (!$esAdminGen && ($usuario->esAdminGeneral() || (int)$request->id_rol === 1)) {
            $msg = 'Solo el Administrador General puede modificar cuentas o asignar el rol de Administrador General.';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 403);
            }
            abort(403, $msg);
        }

        $estadoAccesoNuevo = strtolower(trim((string) $request->input('estado_acceso', $usuario->estado_acceso ?: 'activo')));
        if (!in_array($estadoAccesoNuevo, ['activo', 'graduado', 'retirado', 'bloqueado'], true)) {
            $estadoAccesoNuevo = 'activo';
        }

        if ($estadoAccesoNuevo !== 'activo' && ((int)$usuario->id === (int)auth()->id() || (int)$usuario->id === 1)) {
            $msgSelf = 'Por seguridad, no puede desactivar su propia cuenta ni la del Administrador Principal.';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msgSelf], 422);
            }
            return back()->withInput()->withErrors(['estado_acceso' => $msgSelf]);
        }

        $estadoAnterior = strtolower(trim((string) ($usuario->estado_acceso ?: 'activo')));
        $motivoAnterior = trim((string) ($usuario->motivo_inactividad ?? ''));
        $motivoNuevo = trim((string) $request->input('motivo_inactividad', ''));

        $usuario->nombre = $request->nombre;
        $usuario->apellidos = $request->apellidos;
        $usuario->cedula = $request->cedula;
        $usuario->email = $request->email;
        $usuario->telefono = $request->telefono;
        $usuario->id_rol = $request->id_rol;
        $usuario->estado_acceso = $estadoAccesoNuevo;

        if ($estadoAccesoNuevo === 'activo') {
            $usuario->motivo_inactividad = null;
            $usuario->fecha_inactividad = null;
        } else {
            $usuario->motivo_inactividad = $motivoNuevo !== '' ? $motivoNuevo : null;
            if ($estadoAnterior !== $estadoAccesoNuevo || empty($usuario->fecha_inactividad)) {
                $usuario->fecha_inactividad = now();
            }
        }

        $newPassword = trim((string) $request->input('password', ''));
        if ($newPassword !== '') {
            $usuario->password = Hash::make($newPassword);
        }

        $usuario->save();

        // Registrar nota en la bitácora del Expediente Digital si el usuario pasó a inactivo o cambió el motivo
        if ($estadoAccesoNuevo !== 'activo' && $usuario->expediente && ($estadoAnterior !== $estadoAccesoNuevo || ($motivoNuevo !== '' && $motivoNuevo !== $motivoAnterior))) {
            try {
                \App\Models\ExpedienteObservacion::create([
                    'id_expediente' => $usuario->expediente->id_expediente,
                    'id_autor'      => auth()->id() ?? 1,
                    'categoria'     => 'General',
                    'observacion'   => 'Cambio de Estado de Acceso a [' . $usuario->etiquetaEstadoAcceso() . ']' . ($motivoNuevo !== '' ? ': ' . $motivoNuevo : '.'),
                    'fecha_creacion'=> now(),
                ]);
            } catch (\Throwable $eBit) {
                // No interrumpir guardado de usuario
            }
        }

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Usuario '{$usuario->nombre} {$usuario->apellidos}' actualizado exitosamente.",
                'usuario' => $usuario->load('rol')
            ]);
        }

        return redirect()->route('usuarios.index')->with('success', "Usuario '{$usuario->nombre} {$usuario->apellidos}' actualizado exitosamente.");
    }

    /**
     * Crea una nueva etiqueta personalizada para clasificar usuarios.
     */
    public function crearEtiqueta(Request $request)
    {
        self::ensureEtiquetasTables();

        $request->validate([
            'nombre' => 'required|string|max:80',
            'color' => 'nullable|string|max:20',
        ], [
            'nombre.required' => 'Debe escribir un nombre para la etiqueta.',
        ]);

        $nombre = trim((string)$request->input('nombre'));
        $color = trim((string)$request->input('color', '#0ea5e9')) ?: '#0ea5e9';

        $existe = DB::table('etiquetas_usuarios')->whereRaw('LOWER(nombre) = ?', [mb_strtolower($nombre, 'UTF-8')])->first();
        if ($existe) {
            return response()->json([
                'success' => false,
                'message' => "Ya existe una etiqueta llamada '{$existe->nombre}'."
            ], 422);
        }

        $id = DB::table('etiquetas_usuarios')->insertGetId([
            'nombre' => $nombre,
            'color' => $color,
        ]);

        return response()->json([
            'success' => true,
            'message' => "Etiqueta '{$nombre}' creada correctamente.",
            'etiqueta' => [
                'id' => $id,
                'nombre' => $nombre,
                'color' => $color,
                'total_usuarios' => 0,
            ],
        ]);
    }

    /**
     * Elimina una etiqueta del catálogo y sus asignaciones a usuarios.
     */
    public function eliminarEtiqueta($id)
    {
        self::ensureEtiquetasTables();
        $etiqueta = DB::table('etiquetas_usuarios')->where('id', (int)$id)->first();
        if (!$etiqueta) {
            return response()->json(['success' => false, 'message' => 'Etiqueta no encontrada.'], 404);
        }

        DB::table('usuario_etiqueta')->where('id_etiqueta', (int)$id)->delete();
        DB::table('etiquetas_usuarios')->where('id', (int)$id)->delete();

        return response()->json([
            'success' => true,
            'message' => "Etiqueta '{$etiqueta->nombre}' eliminada correctamente.",
        ]);
    }

    /**
     * Asigna o actualiza las etiquetas de un usuario específico.
     */
    public function asignarEtiquetas(Request $request, $id)
    {
        self::ensureEtiquetasTables();
        $usuario = Usuario::findOrFail($id);

        $etiquetaIds = $request->input('etiquetas', []);
        if (!is_array($etiquetaIds)) {
            $etiquetaIds = [];
        }
        $etiquetaIds = array_values(array_unique(array_filter(array_map('intval', $etiquetaIds), fn($v) => $v > 0)));

        DB::beginTransaction();
        try {
            DB::table('usuario_etiqueta')->where('id_usuario', $usuario->id)->delete();

            if (!empty($etiquetaIds)) {
                $validIds = DB::table('etiquetas_usuarios')->whereIn('id', $etiquetaIds)->pluck('id')->all();
                foreach ($validIds as $eid) {
                    DB::table('usuario_etiqueta')->insert([
                        'id_usuario' => $usuario->id,
                        'id_etiqueta' => $eid,
                    ]);
                }
            }

            $etiquetasActuales = DB::table('usuario_etiqueta as ue')
                ->join('etiquetas_usuarios as eu', 'ue.id_etiqueta', '=', 'eu.id')
                ->where('ue.id_usuario', $usuario->id)
                ->select('eu.id as id_etiqueta', 'eu.nombre', 'eu.color')
                ->orderBy('eu.nombre', 'asc')
                ->get();

            DB::commit();
            return response()->json([
                'success' => true,
                'message' => 'Etiquetas actualizadas correctamente.',
                'etiquetas' => $etiquetasActuales,
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error al actualizar etiquetas: ' . $e->getMessage(),
            ], 500);
        }
    }
}
