<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class Usuario extends Authenticatable
{
    use Notifiable;

    protected $table = 'usuarios';
    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $fillable = [
        'id_moodle',
        'nombre',
        'apellidos',
        'cedula',
        'email',
        'password',
        'id_rol',
        'pin_bodega',
        'creado_en',
        'fecha_nacimiento',
        'origen',
        'telefono',
        'estado_acceso',
        'motivo_inactividad',
        'fecha_inactividad'
    ];

    protected $hidden = [
        'password',
        'pin_bodega',
    ];

    /**
     * Get the attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'creado_en' => 'datetime',
            'fecha_nacimiento' => 'date',
            'fecha_inactividad' => 'datetime',
        ];
    }

    /**
     * Relación con el modelo Rol.
     */
    public function rol()
    {
        return $this->belongsTo(Rol::class, 'id_rol', 'id');
    }

    /**
     * Relación con el Expediente Digital (si existe).
     */
    public function expediente()
    {
        return $this->hasOne(ExpedienteDigital::class, 'id_usuario', 'id');
    }

    public function convalidaciones()
    {
        return $this->hasMany(Convalidacion::class, 'id_estudiante', 'id');
    }

    public function retiros()
    {
        return $this->hasMany(RetiroAsignatura::class, 'id_estudiante', 'id');
    }

    public function graduaciones()
    {
        return $this->hasMany(Graduacion::class, 'id_estudiante', 'id');
    }

    public function matriculas()
    {
        return $this->hasMany(Matricula::class, 'id_estudiante', 'id');
    }

    /**
     * Determina si la cuenta del usuario tiene acceso activo a la plataforma.
     */
    public function estaActivo(): bool
    {
        $estado = strtolower(trim((string) ($this->estado_acceso ?? 'activo')));
        return $estado === '' || $estado === 'activo';
    }

    /**
     * Etiqueta legible del estado de acceso institucional.
     */
    public function etiquetaEstadoAcceso(): string
    {
        return match (strtolower(trim((string) ($this->estado_acceso ?? 'activo')))) {
            'graduado'  => 'Graduado (Inactivo)',
            'retirado'  => 'Retirado (Inactivo)',
            'bloqueado' => 'Bloqueado (Inactivo)',
            default     => 'Activo',
        };
    }

    /**
     * Determina si el usuario tiene rol de Alumno / Estudiante.
     */
    public function esAlumno(): bool
    {
        $nombreRol = strtolower(trim((string)(optional($this->rol)->nombre ?? '')));
        if ($nombreRol !== '') {
            return in_array($nombreRol, ['alumno', 'estudiante', 'miembro', 'alumnos', 'estudiantes']);
        }
        return (int)$this->id_rol === 3;
    }

    /**
     * Alias para esAlumno.
     */
    public function esEstudiante(): bool
    {
        return $this->esAlumno();
    }

    /**
     * Determina si el usuario es Docente / Profesor.
     */
    public function esDocente(): bool
    {
        $nombreRol = strtolower(trim((string)(optional($this->rol)->nombre ?? '')));
        if ($nombreRol !== '') {
            return in_array($nombreRol, ['profesor', 'docente', 'tutor', 'profesores', 'docentes', 'profesor activo']);
        }
        return (int)$this->id_rol === 2;
    }

    /**
     * Determina si el usuario es Administrador General (acceso total al sistema).
     */
    public function esAdminGeneral(): bool
    {
        if ((int)$this->id_rol === 1) {
            return true;
        }
        $nombreRol = strtolower(optional($this->rol)->nombre ?? '');
        return in_array($nombreRol, ['administrador general', 'superadmin']);
    }

    /**
     * Determina si el usuario tiene el rol operativo de Administrador.
     */
    public function esAdministrador(): bool
    {
        if ($this->esAdminGeneral()) {
            return false;
        }
        $nombreRol = strtolower(optional($this->rol)->nombre ?? '');
        return in_array($nombreRol, ['administrador', 'admin']);
    }

    /**
     * Determina si el usuario es Administrador General o Administrador operativo.
     */
    public function esAdmin(): bool
    {
        return $this->esAdminGeneral() || $this->esAdministrador();
    }
}
