@extends('layouts.app')

@section('title', 'Inbox BPM - Reporte Semanal Contable CEFI')

@section('styles')
<style>
    .rep-card {
        background-color: var(--card-dark);
        border: 1px solid var(--border-dark);
        border-radius: 1.25rem;
        padding: 1.35rem;
    }
    .rep-title {
        color: #0f172a;
    }
    .rep-muted {
        color: #64748b;
    }
    body.dark-mode .rep-title,
    [data-bs-theme="dark"] .rep-title,
    [data-theme="dark"] .rep-title {
        color: #f8fafc;
    }
    body.dark-mode .rep-muted,
    [data-bs-theme="dark"] .rep-muted,
    [data-theme="dark"] .rep-muted {
        color: #94a3b8;
    }
    .table-cefi-excel {
        font-size: 0.79rem;
        white-space: nowrap;
        margin-bottom: 0;
    }
    .table-cefi-excel thead th {
        background-color: #92D050 !important;
        color: #0f172a !important;
        font-weight: 800;
        text-transform: uppercase;
        border: 1px solid #65a30d !important;
        padding: 0.65rem 0.75rem;
        vertical-align: middle;
    }
    .table-cefi-excel thead th.th-yellow {
        background-color: #FFFF00 !important;
        color: #0f172a !important;
        border: 1px solid #ca8a04 !important;
    }
    .table-cefi-excel tbody td {
        padding: 0.55rem 0.75rem;
        vertical-align: middle;
        border: 1px solid rgba(148, 163, 184, 0.25);
    }
    .td-cuenta-bn {
        background-color: rgba(217, 234, 211, 0.55) !important;
        color: #14532d !important;
        font-weight: 700;
    }
</style>
@endsection

@section('content')
<div class="container-fluid px-md-4 py-4">
    <!-- Encabezado -->
    <div class="rep-card mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-1 small">
                    <li class="breadcrumb-item"><a href="{{ route('boletas.index') }}">Boletas</a></li>
                    <li class="breadcrumb-item active">Reporte Semanal Contable</li>
                </ol>
            </nav>
            <h2 class="fw-bold mb-1 rep-title">
                <i class="bi bi-file-earmark-spreadsheet-fill text-success me-2"></i>Reporte Semanal Contable y Financiero
            </h2>
            <p class="rep-muted mb-0 small">
                Control de ingresos por semana, programa, método/comprobante, cuenta bancaria, fondo (Presencial, Virtual, Diplomado, Viajes) y comisión de datáfono.
            </p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('boletas.reporte_semanal_excel', request()->query()) }}" class="btn btn-success rounded-pill px-4 fw-bold shadow-sm">
                <i class="bi bi-download me-2"></i> Descargar Excel Oficial CEFI (.xls)
            </a>
            <a href="{{ route('boletas.index') }}" class="btn btn-outline-secondary rounded-pill px-3">
                <i class="bi bi-arrow-left me-1"></i> Volver a Boletas
            </a>
        </div>
    </div>

    <!-- Accesos rápidos de período + Filtros -->
    <div class="rep-card mb-4">
        <div class="d-flex flex-wrap gap-2 mb-3">
            <a href="{{ route('boletas.reporte_semanal', ['rango' => 'semana_actual']) }}" class="btn btn-sm rounded-pill px-3 fw-semibold {{ $rango === 'semana_actual' && !request()->filled('fecha_desde') ? 'btn-primary' : 'btn-outline-secondary' }}">
                <i class="bi bi-calendar-week me-1"></i> Esta Semana
            </a>
            <a href="{{ route('boletas.reporte_semanal', ['rango' => 'semana_anterior']) }}" class="btn btn-sm rounded-pill px-3 fw-semibold {{ $rango === 'semana_anterior' && !request()->filled('fecha_desde') ? 'btn-primary' : 'btn-outline-secondary' }}">
                Semana Anterior
            </a>
            <a href="{{ route('boletas.reporte_semanal', ['rango' => 'mes_actual']) }}" class="btn btn-sm rounded-pill px-3 fw-semibold {{ $rango === 'mes_actual' && !request()->filled('fecha_desde') ? 'btn-primary' : 'btn-outline-secondary' }}">
                Este Mes
            </a>
            <a href="{{ route('boletas.reporte_semanal', ['rango' => 'todo']) }}" class="btn btn-sm rounded-pill px-3 fw-semibold {{ $rango === 'todo' && !request()->filled('fecha_desde') ? 'btn-primary' : 'btn-outline-secondary' }}">
                Todo el Historial
            </a>
        </div>

        <form method="GET" action="{{ route('boletas.reporte_semanal') }}" class="row g-3 align-items-end">
            <div class="col-md-2">
                <label class="form-label small fw-bold rep-muted">Desde</label>
                <input type="date" name="fecha_desde" value="{{ $fecha_desde }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold rep-muted">Hasta</label>
                <input type="date" name="fecha_hasta" value="{{ $fecha_hasta }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold rep-muted">Fondo / Rubro</label>
                <select name="fondo" class="form-select form-select-sm">
                    <option value="">Todos los Fondos</option>
                    @foreach (['PRESENCIAL', 'VIRTUAL', 'DIPLOMADO', 'VIAJES', 'SIN ASIGNAR'] as $fOpt)
                        <option value="{{ $fOpt }}" {{ strtoupper($fondo_filtro) === $fOpt ? 'selected' : '' }}>{{ $fOpt }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold rep-muted">Cuenta de Registro</label>
                <select name="cuenta" class="form-select form-select-sm">
                    <option value="">Todas las Cuentas</option>
                    @foreach (['BCR CEFI', 'BN CEFI', 'BAC CEFI', 'CAJA EFECTIVO'] as $cOpt)
                        <option value="{{ $cOpt }}" {{ strtoupper($cuenta_filtro) === $cOpt ? 'selected' : '' }}>{{ $cOpt }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold rep-muted">Método</label>
                <select name="metodo" class="form-select form-select-sm">
                    <option value="">Todos</option>
                    <option value="Efectivo" {{ $metodo_filtro === 'Efectivo' ? 'selected' : '' }}>Efectivo</option>
                    <option value="Tarjeta" {{ $metodo_filtro === 'Tarjeta' ? 'selected' : '' }}>Tarjeta</option>
                    <option value="SINPE" {{ $metodo_filtro === 'SINPE' ? 'selected' : '' }}>SINPE / Transferencia</option>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-success fw-bold flex-grow-1">
                    <i class="bi bi-funnel me-1"></i> Filtrar
                </button>
                <a href="{{ route('boletas.reporte_semanal') }}" class="btn btn-sm btn-outline-secondary">Limpiar</a>
            </div>
        </form>
    </div>

    <!-- KPIs Financieros y Seccionado por Fondo / Cuenta -->
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="rep-card h-100 border-start border-4 border-primary">
                <span class="small fw-bold text-uppercase rep-muted d-block">Ingreso Bruto ({{ count($filas) }} pagos)</span>
                <h3 class="fw-bold rep-title mb-0 mt-1">₡{{ number_format($total_bruto, 2) }}</h3>
            </div>
        </div>
        <div class="col-md-4">
            <div class="rep-card h-100 border-start border-4 border-warning">
                <span class="small fw-bold text-uppercase rep-muted d-block">Comisión de Datáfono</span>
                <h3 class="fw-bold text-warning mb-0 mt-1">-₡{{ number_format($total_comision, 2) }}</h3>
            </div>
        </div>
        <div class="col-md-4">
            <div class="rep-card h-100 border-start border-4 border-success">
                <span class="small fw-bold text-uppercase rep-muted d-block">Ingreso Neto Real</span>
                <h3 class="fw-bold text-success mb-0 mt-1">₡{{ number_format($total_neto, 2) }}</h3>
            </div>
        </div>
    </div>

    <!-- Desglose por Fondo y por Cuenta Bancaria -->
    <div class="row g-3 mb-4">
        <div class="col-lg-7">
            <div class="rep-card h-100">
                <h6 class="fw-bold rep-title mb-3"><i class="bi bi-pie-chart-fill text-primary me-1"></i> Ingresos Seccionados por Fondo</h6>
                <div class="row g-2">
                    @foreach ($resumen_fondos as $fNombre => $fData)
                        @if ($fNombre !== 'SIN ASIGNAR' || $fData['cantidad'] > 0)
                            <div class="col-6 col-md-3">
                                <div class="p-2 rounded-3 border">
                                    <div class="small fw-bold rep-muted">{{ $fNombre }} ({{ $fData['cantidad'] }})</div>
                                    <div class="fw-bold text-success">₡{{ number_format($fData['neto'], 0) }}</div>
                                    <div class="rep-muted" style="font-size: 0.7rem;">Bruto: ₡{{ number_format($fData['bruto'], 0) }}</div>
                                </div>
                            </div>
                        @endif
                    @endforeach
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="rep-card h-100">
                <h6 class="fw-bold rep-title mb-3"><i class="bi bi-bank text-success me-1"></i> Ingresos por Cuenta de Registro</h6>
                <div class="row g-2">
                    @forelse ($resumen_cuentas as $cNombre => $cData)
                        <div class="col-6">
                            <div class="p-2 rounded-3 border">
                                <div class="small fw-bold rep-muted">{{ $cNombre }} ({{ $cData['cantidad'] }})</div>
                                <div class="fw-bold rep-title">₡{{ number_format($cData['neto'], 0) }}</div>
                                <div class="rep-muted" style="font-size: 0.7rem;">Bruto: ₡{{ number_format($cData['bruto'], 0) }}</div>
                            </div>
                        </div>
                    @empty
                        <div class="col-12 small rep-muted fst-italic">Sin movimientos en el rango seleccionado.</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <!-- Tabla Oficial Modelo Excel CEFI (16 columnas) -->
    <div class="rep-card p-0 overflow-hidden">
        <div class="table-responsive">
            <table class="table table-cefi-excel">
                <thead>
                    <tr>
                        <th class="th-yellow text-center">WK</th>
                        <th>FECHA</th>
                        <th>MES ACTUAL</th>
                        <th>DESCRIPCIÓN DEL PAGO</th>
                        <th>PROGRAMA</th>
                        <th>REGISTRO ANTIGUO</th>
                        <th>NOMBRE</th>
                        <th>BOLETA</th>
                        <th>COMPROBANTE</th>
                        <th>CUENTA DE REGISTRO</th>
                        <th>PERTENECE VIRTUAL/PRESENCIAL</th>
                        <th class="text-end">INGRESO BRUTO</th>
                        <th class="text-center">COMISIÓN DE DATÁFONO</th>
                        <th class="text-end">INGRESO NETO</th>
                        <th class="th-yellow">REFERENCIA</th>
                        <th class="th-yellow">CURSO / MATERIA</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($filas as $f)
                        <tr>
                            <td class="text-center fw-bold">{{ $f['wk'] }}</td>
                            <td>{{ $f['fecha'] }}</td>
                            <td>{{ $f['mes_actual'] }}</td>
                            <td>{{ $f['descripcion_pago'] }}</td>
                            <td class="fw-semibold">{{ $f['programa'] }}</td>
                            <td>{{ $f['registro_antiguo'] }}</td>
                            <td class="fw-bold">{{ $f['nombre'] }}</td>
                            <td class="fw-bold text-primary">{{ $f['boleta'] }}</td>
                            <td>{{ $f['comprobante'] }}</td>
                            <td class="{{ stripos($f['cuenta_registro'], 'BN') !== false ? 'td-cuenta-bn' : 'fw-semibold' }}">{{ $f['cuenta_registro'] }}</td>
                            <td class="fw-bold">{{ $f['fondo'] }}</td>
                            <td class="text-end fw-semibold">₡{{ number_format($f['ingreso_bruto'], 0) }}</td>
                            <td class="text-center">{{ $f['comision_pct'] > 0 ? rtrim(rtrim(number_format($f['comision_pct'], 2), '0'), '.') . '%' : '0%' }}</td>
                            <td class="text-end fw-bold text-success">₡{{ number_format($f['ingreso_neto'], 0) }}</td>
                            <td>{{ $f['referencia'] }}</td>
                            <td>{{ $f['codigos'] ? ($f['codigos'] . ' — ') : '' }}{{ $f['materias'] }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="16" class="text-center py-5 rep-muted">
                                <i class="bi bi-inbox fs-2 d-block mb-2"></i>
                                No hay pagos registrados en este rango de fechas. Puedes cambiar arriba a <strong>Este Mes</strong> o <strong>Todo el Historial</strong>.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                @if (count($filas) > 0)
                    <tfoot>
                        <tr class="fw-bold" style="background: rgba(146, 208, 80, 0.18);">
                            <td colspan="11" class="text-end">TOTALES DEL REPORTE:</td>
                            <td class="text-end">₡{{ number_format($total_bruto, 0) }}</td>
                            <td class="text-center">-₡{{ number_format($total_comision, 0) }}</td>
                            <td class="text-end text-success">₡{{ number_format($total_neto, 0) }}</td>
                            <td colspan="2"></td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>
</div>
@endsection
