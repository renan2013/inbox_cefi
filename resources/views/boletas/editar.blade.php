@extends('layouts.app')

@section('title', 'Inbox BPM - Editar Boleta ' . $boleta->numero_boleta)

@section('styles')
<style>
    .boleta-preview {
        max-width: 940px;
        background: #ffffff;
        color: #1e293b;
        border-radius: 1.5rem;
        box-shadow: 0 20px 50px rgba(0,0,0,0.12) !important;
        border: none !important;
        position: relative;
        overflow: hidden;
    }
    .boleta-preview::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 8px;
        background: #f59e0b;
    }
    .boleta-header-box {
        background-color: rgba(245, 158, 11, 0.08);
        border: 2px solid rgba(245, 158, 11, 0.25);
        border-radius: 1rem;
        padding: 1.25rem;
    }
    .boleta-section-header {
        background-color: #1e293b !important;
        color: #ffffff !important;
        padding: 0.65rem 1.25rem !important;
        border-radius: 0.5rem;
        font-weight: 700;
        font-size: 0.85rem;
        letter-spacing: 0.8px;
        text-transform: uppercase;
        margin-bottom: 1.25rem;
    }
    .table-boleta thead th {
        background-color: #f8fafc;
        color: #475569;
        font-weight: 700;
        font-size: 0.78rem;
        text-transform: uppercase;
        border-bottom: 2px solid #e2e8f0;
        padding: 0.85rem 1rem;
    }
    .table-boleta tbody td {
        padding: 0.85rem 1rem;
        border-bottom: 1px solid #f1f5f9;
        vertical-align: middle;
    }
    .curso-badge-chip {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        background: #eff6ff;
        color: #1d4ed8;
        border: 1px solid #bfdbfe;
        border-radius: 999px;
        padding: 5px 12px;
        font-size: 0.82rem;
        font-weight: 600;
    }
    .curso-badge-chip button {
        border: none;
        background: transparent;
        color: #dc2626;
        padding: 0;
        line-height: 1;
        cursor: pointer;
    }
</style>
@endsection

@section('content')
<div class="container py-4">
    <!-- Encabezado superior -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-1">
                    <li class="breadcrumb-item"><a href="{{ route('boletas.index') }}">Boletas</a></li>
                    <li class="breadcrumb-item active">Editar {{ $boleta->numero_boleta }}</li>
                </ol>
            </nav>
            <h3 class="fw-bold mb-0">
                <i class="bi bi-pencil-square text-warning me-2"></i>
                Editar Boleta <span class="text-warning">{{ $boleta->numero_boleta }}</span>
            </h3>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('boletas.pdf', $boleta->id) }}" target="_blank" class="btn btn-outline-success rounded-pill px-3">
                <i class="bi bi-file-earmark-pdf me-1"></i> Ver PDF Actual
            </a>
            <a href="{{ route('boletas.index') }}" class="btn btn-outline-secondary rounded-pill px-3">
                <i class="bi bi-arrow-left me-1"></i> Volver al Listado
            </a>
        </div>
    </div>

    @if (($boleta->monto_pagado ?? 0) > 0)
        <div class="alert alert-warning border-2 shadow-sm rounded-4 mb-4 d-flex align-items-start gap-3">
            <i class="bi bi-exclamation-triangle-fill fs-3 text-warning mt-1"></i>
            <div>
                <h6 class="fw-bold mb-1">Esta boleta ya tiene pagos registrados (₡{{ number_format($boleta->monto_pagado, 2) }})</h6>
                <p class="mb-0 small">
                    Los pagos ya realizados y las cuotas pagadas ({{ $cuotas_pagadas_count }}) se conservarán intactos.
                    Al guardar los cambios, se recalculará automáticamente el <strong>saldo pendiente</strong> y las cuotas pendientes.
                    Por seguridad contable, el nuevo total no puede ser menor a <strong>₡{{ number_format($boleta->monto_pagado, 2) }}</strong>.
                </p>
            </div>
        </div>
    @endif

    <!-- Selector de Período y Cursos -->
    <div class="card shadow-sm border-0 rounded-4 mb-4">
        <div class="card-body p-4">
            <div class="row g-3 align-items-end mb-4">
                <div class="col-md-5">
                    <label class="form-label fw-bold small text-uppercase text-muted">Cuatrimestre / Período</label>
                    <select id="edit-cuatrimestre" class="form-select fw-bold">
                        @php
                            $cuatrimestres = ['I Cuatrimestre', 'II Cuatrimestre', 'III Cuatrimestre', 'Curso Libre', 'Seminario / Taller'];
                        @endphp
                        @foreach ($cuatrimestres as $c)
                            <option value="{{ $c }}" {{ $cuatrimestre_actual === $c ? 'selected' : '' }}>{{ $c }}</option>
                        @endforeach
                        @if (!in_array($cuatrimestre_actual, $cuatrimestres, true))
                            <option value="{{ $cuatrimestre_actual }}" selected>{{ $cuatrimestre_actual }}</option>
                        @endif
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-bold small text-uppercase text-muted">Año</label>
                    <input type="number" id="edit-anio" class="form-control fw-bold" value="{{ $anio_actual }}" min="2020" max="2040">
                </div>
                <div class="col-md-4 text-md-end">
                    <button type="button" class="btn btn-outline-primary rounded-pill px-4 fw-bold" data-bs-toggle="collapse" data-bs-target="#selector-programas-collapse">
                        <i class="bi bi-plus-circle me-1"></i> Agregar o Quitar Cursos
                    </button>
                </div>
            </div>

            <!-- Cursos actualmente seleccionados -->
            <div class="mb-2">
                <span class="small fw-bold text-uppercase text-muted d-block mb-2">Cursos incluidos en esta boleta:</span>
                <div id="cursos-seleccionados-chips" class="d-flex flex-wrap gap-2"></div>
            </div>

            <!-- Panel colapsable para elegir cursos de programas -->
            <div class="collapse mt-4" id="selector-programas-collapse">
                <div class="p-3 bg-light rounded-4 border">
                    <h6 class="fw-bold mb-3"><i class="bi bi-mortarboard me-1 text-primary"></i> Catálogo de Programas y Cursos</h6>
                    <div class="accordion" id="edit-programas-accordion">
                        @foreach ($programas_agrupados as $categoria => $programas)
                            @php $catId = \Illuminate\Support\Str::slug($categoria); @endphp
                            <div class="accordion-item border rounded-3 mb-2 overflow-hidden">
                                <h2 class="accordion-header">
                                    <button class="accordion-button collapsed fw-bold py-2" type="button" data-bs-toggle="collapse" data-bs-target="#edit-collapse-{{ $catId }}">
                                        {{ $categoria }}
                                    </button>
                                </h2>
                                <div id="edit-collapse-{{ $catId }}" class="accordion-collapse collapse" data-bs-parent="#edit-programas-accordion">
                                    <div class="accordion-body p-2">
                                        @foreach ($programas as $programa)
                                            <div class="border rounded-3 p-2 mb-2 bg-white">
                                                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                                                    <span class="fw-bold small">{{ $programa->nombre_programa }}</span>
                                                    <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" onclick="toggleCursosPrograma(this, {{ $programa->id_programa }})">
                                                        <i class="bi bi-chevron-down me-1"></i> Ver Cursos
                                                    </button>
                                                </div>
                                                <div class="mt-2" id="edit-cursos-programa-{{ $programa->id_programa }}" style="display: none;"></div>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Ficha Oficial Editable de Boleta -->
    <div class="boleta-preview p-4 p-md-5 mx-auto">
        <div class="row border-bottom pb-4 mb-4 align-items-center">
            <div class="col-md-7 text-center text-md-start mb-4 mb-md-0">
                <img src="{{ \App\Services\ClienteService::logoUrl() }}" alt="Logo Institucional CEFI" style="max-height: 75px;" class="mb-2">
                <h5 class="fw-bold mb-1" style="font-size: 1.1rem; color: #1e293b;">{{ config('cliente.nombre_legal', config('cliente.nombre', 'CENTRO DE FORMACIÓN INTEGRAL CEFI')) }}</h5>
                <p class="mb-0 text-muted small">Edición de Boleta Oficial</p>
            </div>
            <div class="col-md-5">
                <div class="boleta-header-box text-center">
                    <h4 class="fw-bold text-warning mb-2">EDITAR BOLETA</h4>
                    <div class="d-flex justify-content-center gap-3 small text-muted">
                        <span><strong>No:</strong> <span class="text-danger fw-bold">{{ $boleta->numero_boleta }}</span></span>
                        <span><strong>Estado:</strong> <span class="fw-bold text-uppercase">{{ str_replace('_', ' ', $boleta->estado) }}</span></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Datos del Estudiante -->
        <div class="mb-4">
            <div class="boleta-section-header">Datos del Estudiante</div>
            <div class="row g-3 px-2">
                <div class="col-md-6">
                    <span class="text-muted small fw-bold d-block text-uppercase">Nombre Completo</span>
                    <div class="fw-bold border-bottom pb-1 text-dark">{{ trim(($estudiante->nombre ?? '') . ' ' . ($estudiante->apellidos ?? '')) }}</div>
                </div>
                <div class="col-md-6">
                    <span class="text-muted small fw-bold d-block text-uppercase">Cédula / ID</span>
                    <div class="fw-bold border-bottom pb-1 text-dark">{{ $estudiante->cedula ?? 'N/A' }}</div>
                </div>
                <div class="col-md-8">
                    <span class="text-muted small fw-bold d-block text-uppercase">Carrera / Programa Académico</span>
                    <div id="edit-boleta-carrera" class="fw-bold border-bottom pb-1 text-dark">-</div>
                </div>
                <div class="col-md-4">
                    <span class="text-muted small fw-bold d-block text-uppercase">Período Lectivo</span>
                    <div id="edit-boleta-periodo-label" class="fw-bold text-primary">{{ $boleta->periodo }}</div>
                </div>
            </div>
        </div>

        <!-- Detalle de Cargos -->
        <div class="mb-4">
            <div class="boleta-section-header">Detalle de Matrícula, Cursos y Rubros</div>
            <div class="table-responsive">
                <table class="table table-boleta mb-0">
                    <thead>
                        <tr>
                            <th style="width: 15%;">Código</th>
                            <th style="width: 50%;">Descripción de Cargo</th>
                            <th style="width: 25%;" class="text-end">Monto</th>
                            <th style="width: 10%;" class="text-center">Quitar</th>
                        </tr>
                    </thead>
                    <tbody id="edit-boleta-detalle-cargos"></tbody>
                    <tfoot class="bg-light">
                        <tr>
                            <td colspan="2" class="text-end fw-bold py-3">SUBTOTAL</td>
                            <td class="text-end fw-bold py-3" id="edit-boleta-subtotal">¢0.00</td>
                            <td></td>
                        </tr>
                        <tr>
                            <td colspan="2" class="text-end text-success fw-bold py-3">DESCUENTO ESPECIAL</td>
                            <td class="py-2">
                                <div class="input-group input-group-sm ms-auto" style="max-width: 170px;">
                                    <span class="input-group-text bg-white border-success text-success fw-bold">¢</span>
                                    <input type="number" id="edit-boleta-descuento" class="form-control border-success text-success fw-bold text-end" value="{{ floatval($boleta->descuento ?? 0) }}" min="0" step="0.01">
                                </div>
                            </td>
                            <td></td>
                        </tr>
                        <tr>
                            <td colspan="2" class="text-end fw-bold h5 py-3 mb-0">NUEVO TOTAL</td>
                            <td class="text-end fw-bold h5 text-primary py-3 mb-0" id="edit-boleta-total">¢0.00</td>
                            <td></td>
                        </tr>
                        @if (($boleta->monto_pagado ?? 0) > 0)
                            <tr>
                                <td colspan="2" class="text-end text-danger fw-bold py-2">YA PAGADO POR ESTUDIANTE</td>
                                <td class="text-end text-danger fw-bold py-2">-¢{{ number_format($boleta->monto_pagado, 2) }}</td>
                                <td></td>
                            </tr>
                            <tr class="table-success border-top border-success border-2">
                                <td colspan="2" class="text-end fw-bold h5 py-3">NUEVO SALDO PENDIENTE</td>
                                <td class="text-end fw-bold h5 text-success py-3" id="edit-boleta-saldo">¢0.00</td>
                                <td></td>
                            </tr>
                        @endif
                    </tfoot>
                </table>
            </div>
            <div id="edit-alerta-monto-menor" class="alert alert-danger mt-3 py-2 small fw-bold" style="display: none;">
                <i class="bi bi-x-octagon-fill me-1"></i>
                El nuevo total no puede ser menor al monto ya pagado (₡{{ number_format($boleta->monto_pagado ?? 0, 2) }}).
            </div>
        </div>

        <!-- Otros Rubros Adicionales -->
        <div class="mb-4 p-3 rounded-4 border bg-light">
            <h6 class="fw-bold mb-2"><i class="bi bi-bag-plus me-1 text-primary"></i> Otros Rubros / Gastos Adicionales</h6>
            <div class="row g-2 align-items-end mb-3">
                <div class="col-md-5">
                    <label class="small fw-bold text-muted">Rubro del catálogo</label>
                    <select id="edit-otro-rubro-select" class="form-select form-select-sm">
                        <option value="">-- Seleccionar rubro --</option>
                        @foreach ($otrosRubros as $rubro)
                            <option value="{{ $rubro->id ?? $rubro->codigo ?? $rubro->nombre }}" data-codigo="{{ $rubro->codigo ?? 'RUB' }}" data-nombre="{{ $rubro->nombre }}" data-precio="{{ floatval($rubro->precio ?? 0) }}">
                                {{ $rubro->nombre }} (₡{{ number_format($rubro->precio ?? 0, 2) }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="small fw-bold text-muted">Monto (₡)</label>
                    <input type="number" id="edit-otro-rubro-precio" class="form-control form-control-sm" min="0" step="0.01" placeholder="0.00">
                </div>
                <div class="col-md-2">
                    <label class="small fw-bold text-muted">Cantidad</label>
                    <input type="number" id="edit-otro-rubro-cantidad" class="form-control form-control-sm" min="1" value="1">
                </div>
                <div class="col-md-2">
                    <button type="button" id="btn-agregar-otro-rubro" class="btn btn-sm btn-primary w-100 fw-bold">
                        <i class="bi bi-plus-lg"></i> Agregar
                    </button>
                </div>
            </div>
            <div id="edit-otros-rubros-lista" class="d-flex flex-wrap gap-2"></div>
        </div>

        <!-- Razón del descuento -->
        <div class="mb-4 p-3 rounded-4 border bg-light">
            <h6 class="fw-bold text-success mb-2"><i class="bi bi-tag-fill me-1"></i> Razones del Descuento (opcional)</h6>
            <div class="d-flex flex-wrap gap-2 mb-2">
                @foreach ($razonesDescuento as $rd)
                    <label class="btn btn-sm btn-outline-success rounded-pill px-3">
                        <input type="checkbox" class="form-check-input me-1 edit-razon-descuento-chk" value="{{ $rd->nombre }}" {{ in_array($rd->nombre, $razones_descuento_saved, true) ? 'checked' : '' }}>
                        {{ $rd->nombre }}
                    </label>
                @endforeach
            </div>
            <input type="text" id="edit-observacion-descuento" class="form-control form-control-sm" maxlength="255" value="{{ $boleta->observacion_descuento }}" placeholder="Detalle adicional opcional del descuento...">
        </div>

        <!-- Opciones de Cargo y Plan de Cuotas -->
        <div class="row g-4 mb-4">
            <div class="col-md-6">
                <div class="p-3 rounded-4 border-2 border-dashed border-primary bg-primary bg-opacity-10 h-100">
                    <h6 class="fw-bold text-primary mb-3"><i class="bi bi-gear-fill me-1"></i> Opciones de Cargo</h6>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" id="edit-cobrar-inscripcion" {{ $boleta->cobrar_inscripcion ? 'checked' : '' }}>
                        <label class="form-check-label fw-bold small text-dark" for="edit-cobrar-inscripcion">Incluir Inscripción Única (Nuevo Ingreso)</label>
                    </div>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" id="edit-cobrar-biblioteca" {{ $boleta->cobrar_biblioteca ? 'checked' : '' }}>
                        <label class="form-check-label fw-bold small text-dark" for="edit-cobrar-biblioteca">Incluir Uso de Biblioteca Virtual</label>
                    </div>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" id="edit-cobrar-matricula" {{ $boleta->cobrar_matricula ? 'checked' : '' }}>
                        <label class="form-check-label fw-bold small text-danger" for="edit-cobrar-matricula">Cobrar Matrícula de Período</label>
                    </div>

                    <label class="small fw-bold text-muted mb-2 d-block">Rubro de Ingreso / Fondo:</label>
                    <select id="edit-boleta-rubro-ingreso" class="form-select form-select-sm fw-bold rounded-3 mb-3">
                        <option value="">-- Seleccionar Fondo / Rubro --</option>
                        @foreach (['Virtual', 'Presencial', 'Diplomado', 'Viajes'] as $fondoOpt)
                            <option value="{{ $fondoOpt }}" {{ ($boleta->rubro_ingreso ?? '') === $fondoOpt ? 'selected' : '' }}>{{ $fondoOpt }}</option>
                        @endforeach
                    </select>

                    <label class="small fw-bold text-muted mb-2 d-block">Plan de Fraccionamiento (Total de cuotas):</label>
                    <select id="edit-boleta-cuotas" class="form-select form-select-sm fw-bold rounded-3">
                        @for ($c = 1; $c <= 24; $c++)
                            <option value="{{ $c }}" {{ intval($boleta->cuotas ?? 1) === $c ? 'selected' : '' }}>
                                {{ $c === 1 ? 'Pago Único (100% de contado)' : $c . ' Cuotas (Mensualidades)' }}
                            </option>
                        @endfor
                    </select>
                </div>
            </div>
            <div class="col-md-6">
                <div class="p-3 rounded-4 border bg-light h-100">
                    <h6 class="fw-bold text-dark mb-3"><i class="bi bi-calendar-event me-1"></i> Fechas de Vencimiento de Cuotas</h6>
                    <div id="edit-fechas-cuotas-container" class="row g-2" style="max-height: 250px; overflow-y: auto;"></div>
                </div>
            </div>
        </div>

        <!-- Botones de Guardado -->
        <div class="d-flex justify-content-end gap-3 pt-3 border-top">
            <a href="{{ route('boletas.index') }}" class="btn btn-outline-secondary rounded-pill px-4">Cancelar</a>
            <button type="button" id="btn-guardar-edicion-boleta" class="btn btn-warning btn-lg rounded-pill px-5 fw-bold shadow-sm">
                <i class="bi bi-check-circle-fill me-2"></i> Guardar Cambios en Boleta
            </button>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
const currencyFormatter = new Intl.NumberFormat('es-CR', {
    style: 'currency',
    currency: 'CRC',
    minimumFractionDigits: 2
});

const montoYaPagado = {{ floatval($boleta->monto_pagado ?? 0) }};
const fechasGuardadas = @json($fechas_vencimiento_saved);
let montoMatriculaManual = @json($boleta->monto_matricula !== null ? floatval($boleta->monto_matricula) : null);

// Estado en memoria de los cursos de la boleta
let cursosBoleta = @json($cursos_actuales).map(c => ({
    id_plan: parseInt(c.id_plan),
    codigo: c.codigo,
    materia: c.materia,
    nombre_programa: c.nombre_programa,
    precio: Math.max(0, parseFloat(c.precio) || 0),
    costo_matricula: Math.max(0, parseFloat(c.costo_matricula) || 0),
    costo_biblioteca: Math.max(0, parseFloat(c.costo_biblioteca) || 0),
    costo_inscripcion_unica: Math.max(0, parseFloat(c.costo_inscripcion_unica) || 0),
}));

let otrosRubros = @json($otros_rubros_saved).map(r => ({
    codigo: r.codigo || 'RUB',
    nombre: r.nombre || 'Rubro adicional',
    descripcion: r.descripcion || '',
    precio: Math.max(0, parseFloat(r.precio) || 0),
    cantidad: Math.max(1, parseInt(r.cantidad) || 1)
}));

function getPeriodoActual() {
    return `${$('#edit-cuatrimestre').val()} ${$('#edit-anio').val()}`.trim();
}

function toggleCursosPrograma(btn, idPrograma) {
    const container = $(`#edit-cursos-programa-${idPrograma}`);
    if (container.is(':visible')) {
        container.slideUp(150);
        $(btn).html('<i class="bi bi-chevron-down me-1"></i> Ver Cursos');
        return;
    }

    if (container.data('loaded')) {
        syncProgramaCheckboxes();
        container.slideDown(150);
        $(btn).html('<i class="bi bi-chevron-up me-1"></i> Ocultar');
        return;
    }

    $(btn).prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span>');
    $.get(`{{ url('/boletas/cursos-programa') }}/${idPrograma}/ajax`, function(res) {
        $(btn).prop('disabled', false).html('<i class="bi bi-chevron-up me-1"></i> Ocultar');
        if (!res.success || !Array.isArray(res.cursos)) {
            container.html('<div class="text-muted small">Sin cursos disponibles.</div>').show();
            return;
        }
        let html = '<div class="list-group list-group-flush">';
        res.cursos.forEach(c => {
            const precio = Math.max(0, parseFloat(c.precio) || 0);
            html += `
                <label class="list-group-item d-flex justify-content-between align-items-center py-2 px-2">
                    <div>
                        <input type="checkbox" class="form-check-input me-2 edit-curso-catalogo-chk"
                            data-id-plan="${c.id_plan}"
                            data-codigo="${c.codigo}"
                            data-materia="${c.materia}"
                            data-programa="${c.nombre_programa}"
                            data-precio="${precio}"
                            data-matricula="${parseFloat(c.costo_matricula) || 0}"
                            data-biblioteca="${parseFloat(c.costo_biblioteca) || 0}"
                            data-inscripcion="${parseFloat(c.costo_inscripcion_unica) || 0}">
                        <span class="fw-bold text-primary small">${c.codigo}</span>
                        <span class="small fw-semibold ms-1">${c.materia}</span>
                    </div>
                    <span class="badge bg-light text-dark border">${currencyFormatter.format(precio)}</span>
                </label>
            `;
        });
        html += '</div>';
        container.html(html).data('loaded', true).slideDown(150);
        syncProgramaCheckboxes();
    });
}

function syncProgramaCheckboxes() {
    const selectedIds = new Set(cursosBoleta.map(c => c.id_plan));
    $('.edit-curso-catalogo-chk').each(function() {
        const idPlan = parseInt($(this).data('id-plan'));
        $(this).prop('checked', selectedIds.has(idPlan));
    });
}

$(document).on('change', '.edit-curso-catalogo-chk', function() {
    const idPlan = parseInt($(this).data('id-plan'));
    if ($(this).is(':checked')) {
        if (!cursosBoleta.some(c => c.id_plan === idPlan)) {
            cursosBoleta.push({
                id_plan: idPlan,
                codigo: $(this).data('codigo'),
                materia: $(this).data('materia'),
                nombre_programa: $(this).data('programa'),
                precio: Math.max(0, parseFloat($(this).data('precio')) || 0),
                costo_matricula: Math.max(0, parseFloat($(this).data('matricula')) || 0),
                costo_biblioteca: Math.max(0, parseFloat($(this).data('biblioteca')) || 0),
                costo_inscripcion_unica: Math.max(0, parseFloat($(this).data('inscripcion')) || 0),
            });
        }
    } else {
        cursosBoleta = cursosBoleta.filter(c => c.id_plan !== idPlan);
    }
    renderBoletaEditable();
});

function quitarCurso(idPlan) {
    cursosBoleta = cursosBoleta.filter(c => c.id_plan !== idPlan);
    syncProgramaCheckboxes();
    renderBoletaEditable();
}

function quitarOtroRubro(idx) {
    otrosRubros.splice(idx, 1);
    renderBoletaEditable();
}

function renderBoletaEditable() {
    // Chips de cursos seleccionados
    const chips = $('#cursos-seleccionados-chips').empty();
    if (cursosBoleta.length === 0) {
        chips.html('<span class="text-muted small fst-italic">Ningún curso seleccionado (boleta solo de rubros adicionales).</span>');
    } else {
        cursosBoleta.forEach(c => {
            chips.append(`
                <span class="curso-badge-chip">
                    <span>${c.codigo} - ${c.materia}</span>
                    <button type="button" title="Quitar curso" onclick="quitarCurso(${c.id_plan})"><i class="bi bi-x-circle-fill"></i></button>
                </span>
            `);
        });
    }

    // Otros rubros chips
    const rubrosList = $('#edit-otros-rubros-lista').empty();
    otrosRubros.forEach((r, idx) => {
        rubrosList.append(`
            <span class="badge bg-white text-dark border px-3 py-2 d-inline-flex align-items-center gap-2">
                <span>${r.nombre} (x${r.cantidad}) — ${currencyFormatter.format(r.precio * r.cantidad)}</span>
                <button type="button" class="btn-close" style="font-size: 0.6rem;" onclick="quitarOtroRubro(${idx})"></button>
            </span>
        `);
    });

    // Programas y periodo
    const programas = Array.from(new Set(cursosBoleta.map(c => c.nombre_programa).filter(Boolean)));
    $('#edit-boleta-carrera').text(programas.length ? programas.join(', ') : 'Rubros / Servicios Institucionales');
    $('#edit-boleta-periodo-label').text(getPeriodoActual());

    // Tabla de detalle
    const tbody = $('#edit-boleta-detalle-cargos').empty();
    let valorInscripcion = 0;
    let valorBiblioteca = 0;
    let valorMatricula = 0;

    cursosBoleta.forEach(c => {
        if ($('#edit-cobrar-inscripcion').is(':checked') && c.costo_inscripcion_unica > valorInscripcion) {
            valorInscripcion = c.costo_inscripcion_unica;
        }
        if ($('#edit-cobrar-biblioteca').is(':checked') && c.costo_biblioteca > valorBiblioteca) {
            valorBiblioteca = c.costo_biblioteca;
        }
        if ($('#edit-cobrar-matricula').is(':checked') && c.costo_matricula > valorMatricula) {
            valorMatricula = c.costo_matricula;
        }
    });

    if (valorInscripcion > 0) {
        tbody.append(`<tr><td class="fw-bold text-primary">INS-01</td><td>INSCRIPCIÓN ÚNICA</td><td class="text-end fw-bold">${currencyFormatter.format(valorInscripcion)}</td><td></td></tr>`);
    }
    if (valorBiblioteca > 0) {
        tbody.append(`<tr><td class="fw-bold text-primary">BIB-01</td><td>USO DE BIBLIOTECA VIRTUAL</td><td class="text-end fw-bold">${currencyFormatter.format(valorBiblioteca)}</td><td></td></tr>`);
    }
    if (valorMatricula > 0 || $('#edit-cobrar-matricula').is(':checked')) {
        if ($('#edit-cobrar-matricula').is(':checked')) {
            if (montoMatriculaManual !== null && montoMatriculaManual !== undefined) {
                valorMatricula = montoMatriculaManual === '' ? 0 : Math.max(0, parseFloat(montoMatriculaManual) || 0);
            }
            const matVal = (montoMatriculaManual === '')
                ? ''
                : (valorMatricula > 0 ? valorMatricula.toFixed(2) : '');
            tbody.append(`
                <tr>
                    <td class="fw-bold text-primary">ADM-01</td>
                    <td>MATRÍCULA DEL PERÍODO</td>
                    <td class="text-end">
                        <div class="input-group input-group-sm justify-content-end">
                            <span class="input-group-text bg-light fw-bold">₡</span>
                            <input type="number" min="0" step="0.01" id="edit-boleta-monto-matricula" class="form-control form-control-sm text-end fw-bold" placeholder="0.00" value="${matVal}">
                        </div>
                    </td>
                    <td class="text-center">
                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="$('#edit-cobrar-matricula').prop('checked', false).trigger('change');" title="Ocultar matrícula">
                            <i class="bi bi-eye-slash"></i>
                        </button>
                    </td>
                </tr>
            `);
        }
    }

    cursosBoleta.forEach((c, idx) => {
        tbody.append(`
            <tr>
                <td class="fw-bold text-primary">${c.codigo}</td>
                <td>${c.materia}</td>
                <td class="text-end">
                    <div class="input-group input-group-sm justify-content-end">
                        <span class="input-group-text bg-light fw-bold">₡</span>
                        <input type="number" min="0" step="0.01" class="form-control form-control-sm text-end fw-bold edit-curso-precio-input" data-index="${idx}" value="${c.precio.toFixed(2)}">
                    </div>
                </td>
                <td class="text-center">
                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="quitarCurso(${c.id_plan})" title="Quitar curso"><i class="bi bi-trash"></i></button>
                </td>
            </tr>
        `);
    });

    otrosRubros.forEach((r, idx) => {
        const sub = (parseFloat(r.precio) || 0) * (parseInt(r.cantidad) || 1);
        tbody.append(`
            <tr>
                <td class="fw-bold text-primary">${r.codigo || 'RUB'}</td>
                <td>${r.nombre}${r.cantidad > 1 ? ` (x${r.cantidad})` : ''}</td>
                <td class="text-end fw-bold">${currencyFormatter.format(sub)}</td>
                <td class="text-center">
                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="quitarOtroRubro(${idx})" title="Quitar rubro"><i class="bi bi-trash"></i></button>
                </td>
            </tr>
        `);
    });

    recalculateTotals();
}

function recalculateTotals() {
    let subtotal = 0;
    let valorInscripcion = 0;
    let valorBiblioteca = 0;
    let valorMatricula = 0;

    cursosBoleta.forEach(c => {
        subtotal += Math.max(0, parseFloat(c.precio) || 0);
        if ($('#edit-cobrar-inscripcion').is(':checked') && c.costo_inscripcion_unica > valorInscripcion) valorInscripcion = c.costo_inscripcion_unica;
        if ($('#edit-cobrar-biblioteca').is(':checked') && c.costo_biblioteca > valorBiblioteca) valorBiblioteca = c.costo_biblioteca;
        if ($('#edit-cobrar-matricula').is(':checked') && c.costo_matricula > valorMatricula) valorMatricula = c.costo_matricula;
    });

    if ($('#edit-cobrar-matricula').is(':checked') && montoMatriculaManual !== null && montoMatriculaManual !== undefined) {
        valorMatricula = montoMatriculaManual === '' ? 0 : Math.max(0, parseFloat(montoMatriculaManual) || 0);
    }

    subtotal += valorInscripcion + valorBiblioteca + valorMatricula;
    otrosRubros.forEach(r => {
        subtotal += (parseFloat(r.precio) || 0) * (parseInt(r.cantidad) || 1);
    });

    const descuento = Math.max(0, parseFloat($('#edit-boleta-descuento').val()) || 0);
    const total = Math.max(0, subtotal - descuento);
    const saldo = Math.max(0, total - montoYaPagado);

    $('#edit-boleta-subtotal').text(currencyFormatter.format(subtotal));
    $('#edit-boleta-total').text(currencyFormatter.format(total));
    if ($('#edit-boleta-saldo').length) {
        $('#edit-boleta-saldo').text(currencyFormatter.format(saldo));
    }

    const invalido = montoYaPagado > 0 && total < montoYaPagado;
    $('#edit-alerta-monto-menor').toggle(invalido);
    $('#btn-guardar-edicion-boleta').prop('disabled', invalido);

    return { subtotal, descuento, total, saldo };
}

function renderFechasCuotas() {
    const cuotas = parseInt($('#edit-boleta-cuotas').val()) || 1;
    const container = $('#edit-fechas-cuotas-container').empty();
    const hoy = new Date();

    for (let i = 0; i < cuotas; i++) {
        let fechaVal = fechasGuardadas[i] || '';
        if (!fechaVal) {
            const d = new Date(hoy.getFullYear(), hoy.getMonth() + i, hoy.getDate());
            fechaVal = d.toISOString().split('T')[0];
        }
        container.append(`
            <div class="col-6">
                <label class="small fw-bold text-muted">Cuota #${i + 1}</label>
                <input type="date" class="form-control form-control-sm edit-fecha-cuota-input" value="${fechaVal}">
            </div>
        `);
    }
}

$(document).on('input', '.edit-curso-precio-input', function() {
    const idx = parseInt($(this).data('index'));
    if (cursosBoleta[idx]) {
        cursosBoleta[idx].precio = Math.max(0, parseFloat($(this).val()) || 0);
    }
    recalculateTotals();
});

$(document).on('input', '#edit-boleta-monto-matricula', function() {
    const raw = $(this).val();
    montoMatriculaManual = raw === '' ? '' : Math.max(0, parseFloat(raw) || 0);
    recalculateTotals();
});

$('#edit-boleta-descuento').on('input', recalculateTotals);
$('#edit-cobrar-inscripcion, #edit-cobrar-biblioteca, #edit-cobrar-matricula').on('change', renderBoletaEditable);
$('#edit-cuatrimestre, #edit-anio').on('change input', () => $('#edit-boleta-periodo-label').text(getPeriodoActual()));
$('#edit-boleta-cuotas').on('change', renderFechasCuotas);

$('#edit-otro-rubro-select').on('change', function() {
    const precio = $(this).find('option:selected').data('precio');
    if (precio !== undefined) {
        $('#edit-otro-rubro-precio').val(precio);
    }
});

$('#btn-agregar-otro-rubro').on('click', function() {
    const opt = $('#edit-otro-rubro-select').find('option:selected');
    const nombre = opt.data('nombre');
    if (!nombre) return;
    const codigo = opt.data('codigo') || 'RUB';
    const precio = Math.max(0, parseFloat($('#edit-otro-rubro-precio').val()) || 0);
    const cantidad = Math.max(1, parseInt($('#edit-otro-rubro-cantidad').val()) || 1);
    otrosRubros.push({ codigo, nombre, descripcion: '', precio, cantidad });
    renderBoletaEditable();
});

$('#btn-guardar-edicion-boleta').on('click', function() {
    if (cursosBoleta.length === 0 && otrosRubros.length === 0) {
        Swal.fire('Atención', 'Debe mantener al menos un curso o un rubro adicional en la boleta.', 'warning');
        return;
    }

    const { total, descuento } = recalculateTotals();
    if (montoYaPagado > 0 && total < montoYaPagado) {
        Swal.fire('Monto inválido', 'El nuevo total no puede ser menor al monto ya pagado.', 'error');
        return;
    }

    const cursosPrecios = {};
    cursosBoleta.forEach(c => {
        cursosPrecios[c.id_plan] = c.precio;
    });

    const fechasVencimiento = [];
    $('.edit-fecha-cuota-input').each(function() {
        fechasVencimiento.push($(this).val());
    });

    const razonesDescuento = [];
    $('.edit-razon-descuento-chk:checked').each(function() {
        razonesDescuento.push($(this).val());
    });

    const btn = $(this);
    btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span> Guardando...');

    $.ajax({
        url: '{{ route('boletas.actualizar', $boleta->id) }}',
        type: 'POST',
        data: {
            _token: '{{ csrf_token() }}',
            periodo: getPeriodoActual(),
            cursos_ids: cursosBoleta.map(c => c.id_plan),
            cursos_precios: cursosPrecios,
            otros_rubros: otrosRubros,
            descuento: descuento,
            total: total,
            cuotas: $('#edit-boleta-cuotas').val(),
            cobrar_inscripcion: $('#edit-cobrar-inscripcion').is(':checked') ? 1 : 0,
            cobrar_biblioteca: $('#edit-cobrar-biblioteca').is(':checked') ? 1 : 0,
            cobrar_matricula: $('#edit-cobrar-matricula').is(':checked') ? 1 : 0,
            monto_matricula: $('#edit-cobrar-matricula').is(':checked') ? ($('#edit-boleta-monto-matricula').val() || 0) : 0,
            rubro_ingreso: $('#edit-boleta-rubro-ingreso').val(),
            fechas_vencimiento: fechasVencimiento,
            razones_descuento: razonesDescuento,
            observacion_descuento: $('#edit-observacion-descuento').val()
        },
        success: function(res) {
            btn.prop('disabled', false).html('<i class="bi bi-check-circle-fill me-2"></i> Guardar Cambios en Boleta');
            if (res.success) {
                Swal.fire({
                    title: '¡Boleta Actualizada!',
                    text: res.message,
                    icon: 'success',
                    showCancelButton: true,
                    confirmButtonText: 'Ver PDF Actualizado',
                    cancelButtonText: 'Ir al Listado',
                    confirmButtonColor: '#5fb230'
                }).then((result) => {
                    if (result.isConfirmed && res.pdf_url) {
                        window.open(res.pdf_url, '_blank');
                    }
                    window.location.href = '{{ route('boletas.index') }}';
                });
            } else {
                Swal.fire('Error', res.message || 'No se pudo actualizar la boleta.', 'error');
            }
        },
        error: function(xhr) {
            btn.prop('disabled', false).html('<i class="bi bi-check-circle-fill me-2"></i> Guardar Cambios en Boleta');
            const msg = xhr.responseJSON?.message || 'Error al actualizar la boleta.';
            Swal.fire('Error', msg, 'error');
        }
    });
});

$(document).ready(function() {
    renderBoletaEditable();
    renderFechasCuotas();
});
</script>
@endsection
