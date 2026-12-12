<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExpedienteArchivo extends Model
{
    protected $table = 'expediente_archivos';
    protected $primaryKey = 'id_archivo';
    public $timestamps = false;

    protected $fillable = [
        'id_expediente',
        'tipo_documento',
        'categoria',
        'nombre_original',
        'descripcion',
        'nombre_servidor',
        'ruta_archivo',
        'subido_por',
        'fecha_subida',
        'fecha_emision',
        'fecha_vencimiento',
    ];

    protected $casts = [
        'fecha_subida' => 'datetime',
        'fecha_emision' => 'date',
        'fecha_vencimiento' => 'date',
    ];

    public function expediente()
    {
        return $this->belongsTo(ExpedienteDigital::class, 'id_expediente', 'id_expediente');
    }
}
