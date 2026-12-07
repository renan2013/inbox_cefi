<?php

namespace App\Http\Controllers;

use App\Models\Videotutorial;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Carbon\Carbon;

class VideotutorialController extends Controller
{
    /**
     * Asegura la tabla videotutorial_categorias y la columna visible_estudiantes.
     */
    protected static function ensureSchema(): void
    {
        try {
            if (!Schema::hasTable('videotutorial_categorias')) {
                DB::statement("CREATE TABLE `videotutorial_categorias` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `slug` VARCHAR(80) NOT NULL UNIQUE,
                    `nombre` VARCHAR(100) NOT NULL,
                    `orden` INT DEFAULT 0,
                    `fecha_creacion` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            }

            $count = (int) DB::table('videotutorial_categorias')->count();
            if ($count === 0) {
                DB::table('videotutorial_categorias')->insert([
                    ['slug' => 'inicio', 'nombre' => 'Primeros Pasos', 'orden' => 1],
                    ['slug' => 'silabo', 'nombre' => 'Sílabo & Rúbricas', 'orden' => 2],
                    ['slug' => 'asistencia', 'nombre' => 'Asistencias', 'orden' => 3],
                    ['slug' => 'calificaciones', 'nombre' => 'Notas & Actas', 'orden' => 4],
                    ['slug' => 'facturacion', 'nombre' => 'Facturas Docentes', 'orden' => 5],
                    ['slug' => 'estudiantes-moodle', 'nombre' => 'Guías Estudiantes Moodle', 'orden' => 6],
                ]);
            }

            if (Schema::hasTable('videotutoriales') && !Schema::hasColumn('videotutoriales', 'visible_estudiantes')) {
                DB::statement("ALTER TABLE `videotutoriales` ADD COLUMN `visible_estudiantes` TINYINT(1) NOT NULL DEFAULT 0");
            }
        } catch (\Throwable $e) {
            // Continuar si no se requiere alterar esquema
        }
    }

    protected function generarSlug(string $texto): string
    {
        $reemplazos = [
            'á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n',
            'Á'=>'a','É'=>'e','Í'=>'i','Ó'=>'o','Ú'=>'u','Ü'=>'u','Ñ'=>'n',
        ];
        $slug = strtolower(strtr(trim($texto), $reemplazos));
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
        return substr(trim((string) $slug, '-'), 0, 50);
    }

    /**
     * Muestra la lista de videotutoriales y categorías dinámicas.
     */
    public function index()
    {
        self::ensureSchema();

        $es_admin = (Auth::user()->id_rol == 1);
        $videos = Videotutorial::orderBy('id', 'asc')->get();

        $categorias = DB::table('videotutorial_categorias')
            ->select('id', 'slug', 'nombre', 'orden')
            ->orderBy('orden', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $categorias_map = [];
        foreach ($categorias as $c) {
            $categorias_map[$c->slug] = $c->nombre;
        }
        foreach ($videos as $v) {
            if (!empty($v->categoria) && !isset($categorias_map[$v->categoria])) {
                $categorias_map[$v->categoria] = ucfirst(str_replace('-', ' ', $v->categoria));
            }
        }

        return view('videotutoriales.index', compact('videos', 'es_admin', 'categorias', 'categorias_map'));
    }

    /**
     * Guarda un nuevo videotutorial (Admin).
     */
    public function store(Request $request)
    {
        if (Auth::user()->id_rol != 1) {
            return redirect()->route('videotutoriales.index')->with('error', 'No tienes permiso para administrar videos.');
        }

        self::ensureSchema();

        $request->validate([
            'titulo' => 'required|string|max:255',
            'categoria' => 'required|string|max:50',
            'video_url' => 'required|url',
            'descripcion' => 'nullable|string',
            'duracion' => 'nullable|string|max:20'
        ]);

        $data = [
            'titulo' => $request->titulo,
            'categoria' => $request->categoria,
            'video_url' => $request->video_url,
            'descripcion' => $request->descripcion,
            'duracion' => $request->duracion,
            'fecha_creacion' => Carbon::now(),
        ];

        if (Schema::hasColumn('videotutoriales', 'visible_estudiantes')) {
            $data['visible_estudiantes'] = ($request->boolean('visible_estudiantes') || $request->categoria === 'estudiantes-moodle') ? 1 : 0;
        }

        DB::table('videotutoriales')->insert($data);

        return redirect()->route('videotutoriales.index')->with('success', 'Videotutorial registrado con éxito.');
    }

    /**
     * Actualiza un videotutorial (Admin).
     */
    public function update(Request $request, $id)
    {
        if (Auth::user()->id_rol != 1) {
            return redirect()->route('videotutoriales.index')->with('error', 'No tienes permiso para administrar videos.');
        }

        self::ensureSchema();

        $request->validate([
            'titulo' => 'required|string|max:255',
            'categoria' => 'required|string|max:50',
            'video_url' => 'required|url',
            'descripcion' => 'nullable|string',
            'duracion' => 'nullable|string|max:20'
        ]);

        $data = [
            'titulo' => $request->titulo,
            'categoria' => $request->categoria,
            'video_url' => $request->video_url,
            'descripcion' => $request->descripcion,
            'duracion' => $request->duracion,
        ];

        if (Schema::hasColumn('videotutoriales', 'visible_estudiantes')) {
            $data['visible_estudiantes'] = ($request->boolean('visible_estudiantes') || $request->categoria === 'estudiantes-moodle') ? 1 : 0;
        }

        DB::table('videotutoriales')->where('id', $id)->update($data);

        return redirect()->route('videotutoriales.index')->with('success', 'Videotutorial actualizado con éxito.');
    }

    /**
     * Elimina un videotutorial (Admin).
     */
    public function destroy($id)
    {
        if (Auth::user()->id_rol != 1) {
            return redirect()->route('videotutoriales.index')->with('error', 'No tienes permiso para administrar videos.');
        }

        $video = Videotutorial::findOrFail($id);
        $video->delete();

        return redirect()->route('videotutoriales.index')->with('success', 'Videotutorial eliminado con éxito.');
    }

    /**
     * Crea una nueva categoría de videotutoriales (Admin).
     */
    public function storeCategoria(Request $request)
    {
        if (Auth::user()->id_rol != 1) {
            return redirect()->route('videotutoriales.index')->with('error', 'No tienes permiso para administrar categorías.');
        }

        self::ensureSchema();

        $request->validate([
            'nombre' => 'required|string|max:100',
        ]);

        $nombre = trim((string) $request->input('nombre'));
        $dup = DB::table('videotutorial_categorias')
            ->whereRaw('LOWER(nombre) = ?', [mb_strtolower($nombre, 'UTF-8')])
            ->exists();

        if ($dup) {
            return redirect()->route('videotutoriales.index')->with('error', 'Ya existe una categoría con ese nombre.');
        }

        $baseSlug = $this->generarSlug($nombre) ?: ('cat-' . time());
        $slug = $baseSlug;
        $suffix = 2;
        while (DB::table('videotutorial_categorias')->where('slug', $slug)->exists()) {
            $slug = substr($baseSlug, 0, 45) . '-' . $suffix;
            $suffix++;
        }

        $maxOrden = (int) (DB::table('videotutorial_categorias')->max('orden') ?? 0);
        DB::table('videotutorial_categorias')->insert([
            'slug' => $slug,
            'nombre' => $nombre,
            'orden' => $maxOrden + 1,
        ]);

        return redirect()->route('videotutoriales.index')->with('success', "Categoría '{$nombre}' creada con éxito.");
    }

    /**
     * Elimina una categoría si no tiene videos asignados (Admin).
     */
    public function destroyCategoria($id)
    {
        if (Auth::user()->id_rol != 1) {
            return redirect()->route('videotutoriales.index')->with('error', 'No tienes permiso para administrar categorías.');
        }

        self::ensureSchema();

        $cat = DB::table('videotutorial_categorias')->where('id', $id)->first();
        if (!$cat) {
            return redirect()->route('videotutoriales.index')->with('error', 'Categoría no encontrada.');
        }

        $enUso = (int) DB::table('videotutoriales')->where('categoria', $cat->slug)->count();
        if ($enUso > 0) {
            return redirect()->route('videotutoriales.index')->with('error', "No se puede eliminar '{$cat->nombre}' porque tiene {$enUso} video(s) asignado(s).");
        }

        DB::table('videotutorial_categorias')->where('id', $id)->delete();

        return redirect()->route('videotutoriales.index')->with('success', 'Categoría eliminada correctamente.');
    }
}
