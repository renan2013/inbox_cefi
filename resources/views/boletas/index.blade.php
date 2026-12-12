@extends('layouts.app')

@section('title', 'Inbox BPM - Historial de Boletas')

@section('styles')
    <style>
        .page-header {
            background: linear-gradient(135deg, rgba(30, 41, 59, 0.9) 0%, rgba(15, 23, 42, 0.95) 100%);
            border: 1px solid var(--border-dark);
            border-radius: 1.5rem;
            padding: 2.5rem;
            margin-bottom: 2rem;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.25);
        }

        .filter-section {
            background-color: var(--card-dark);
            border: 1px solid var(--border-dark);
            border-radius: 1.25rem;
            padding: 1.5rem;
            margin-bottom: 2rem;
        }

        .table-container {
            background-color: var(--card-dark);
            border: 1px solid var(--border-dark);
            border-radius: 1.5rem;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
        }

        .table-custom {
            margin-bottom: 0;
            background-color: transparent !important;
        }

        .table-custom thead th {
            background-color: rgba(255, 255, 255, 0.02) !important;
            color: var(--text-muted) !important;
            text-transform: uppercase;
            font-size: 0.75rem;
            font-weight: 700;
            letter-spacing: 1px;
            padding: 1.25rem 1.5rem;
            border-bottom: 2px solid var(--border-dark);
        }

        .table-custom tbody tr {
            border-bottom: 1px solid var(--border-dark);
            transition: all 0.2s;
        }

        .table-custom tbody tr:last-child {
            border-bottom: none;
        }

        .table-custom tbody tr:hover {
            background-color: rgba(255, 255, 255, 0.02);
        }

        .table-custom td {
            background-color: transparent !important;
            padding: 1.25rem 1.5rem;
            vertical-align: middle;
            color: #e2e8f0 !important;
        }

        .form-control-custom {
            background-color: rgba(15, 23, 42, 0.5);
            border: 2px solid var(--border-dark);
            border-radius: 0.75rem;
            color: #f8fafc;
            padding: 0.6rem 1rem;
            transition: all 0.3s;
        }

        .form-control-custom:focus {
            background-color: rgba(15, 23, 42, 0.7);
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(95, 178, 48, 0.15);
            color: #f8fafc;
            outline: none;
        }

        .btn-search {
            background-color: var(--primary);
            border: none;
            color: white;
            padding: 0.6rem 1.5rem;
            border-radius: 0.75rem;
            font-weight: 600;
            transition: all 0.3s;
        }

        .btn-search:hover {
            background-color: var(--primary-dark);
            transform: translateY(-1px);
            box-shadow: 0 5px 15px rgba(95, 178, 48, 0.25);
        }

        .btn-clear {
            background-color: transparent;
            border: 2px solid var(--border-dark);
            color: var(--text-muted);
            padding: 0.6rem 1.5rem;
            border-radius: 0.75rem;
            font-weight: 600;
            transition: all 0.3s;
        }

        .btn-clear:hover {
            background-color: rgba(255, 255, 255, 0.05);
            color: #f8fafc;
            border-color: #f8fafc;
        }

        .fondo-summary-card {
            background-color: var(--card-dark);
            border: 1px solid var(--border-dark);
            border-radius: 1rem;
            padding: 1rem 1.15rem;
            transition: transform 0.15s ease, box-shadow 0.15s ease;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.04);
        }

        .fondo-summary-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.08);
        }

        .fondo-summary-amount {
            color: #0f172a;
            font-size: 1.05rem;
            font-weight: 700;
        }

        .fondo-summary-sub {
            color: #64748b;
            font-size: 0.74rem;
        }

        body.dark-mode .fondo-summary-amount,
        [data-bs-theme="dark"] .fondo-summary-amount {
            color: #f8fafc;
        }

        body.dark-mode .fondo-summary-sub,
        [data-bs-theme="dark"] .fondo-summary-sub {
            color: #94a3b8;
        }

        /* Pagination design override */
        .pagination {
            margin-bottom: 0;
        }

        .page-link {
            background-color: rgba(30, 41, 59, 0.5);
            border-color: var(--border-dark);
            color: var(--text-muted);
            padding: 0.5rem 1rem;
            transition: all 0.2s;
        }

        .page-link:hover {
            background-color: var(--primary);
            color: #fff;
            border-color: var(--primary);
        }

        .page-item.active .page-link {
            background-color: var(--primary);
            border-color: var(--primary);
            color: #fff;
        }

        .status-badge {
            font-weight: 600;
            font-size: 0.75rem;
            padding: 0.4rem 0.8rem;
            border-radius: 2rem;
            border: 1px solid rgba(255, 255, 255, 0.1);
            white-space: nowrap;
            display: inline-block;
        }

        .status-pendiente {
            background-color: rgba(245, 158, 11, 0.15) !important;
            color: #f59e0b !important;
            border-color: rgba(245, 158, 11, 0.3);
        }

        .status-pagada {
            background-color: rgba(16, 185, 129, 0.15) !important;
            color: #10b981 !important;
            border-color: rgba(16, 185, 129, 0.3);
        }

        .status-parcial {
            background-color: rgba(59, 130, 246, 0.15) !important;
            color: #3b82f6 !important;
            border-color: rgba(59, 130, 246, 0.3);
        }

        .status-anulada {
            background-color: rgba(239, 68, 68, 0.15) !important;
            color: #ef4444 !important;
            border-color: rgba(239, 68, 68, 0.3);
        }

        /* Estilos para el resumen del modal de pago */
        .modal-pago-summary {
            background-color: rgba(15, 23, 42, 0.6);
            border: 1px solid var(--border-dark);
            border-radius: 0.85rem;
        }

        .modal-pago-label {
            color: var(--text-muted);
            font-size: 0.85rem;
            font-weight: 500;
        }

        .modal-pago-value {
            color: var(--text-light);
            font-weight: 700;
        }

        /* Soporte para tema claro en boletas index y modal de pago */
        [data-theme="light"] .modal-pago-summary {
            background-color: #f1f5f9 !important;
            border-color: #cbd5e1 !important;
        }

        [data-theme="light"] .modal-pago-label {
            color: #64748b !important;
        }

        [data-theme="light"] .modal-pago-value {
            color: #0f172a !important;
        }

        [data-theme="light"] .modal-content {
            background-color: #ffffff !important;
            border-color: #e2e8f0 !important;
        }

        [data-theme="light"] .form-control-custom {
            background-color: #ffffff !important;
            border-color: #cbd5e1 !important;
            color: #0f172a !important;
        }

        [data-theme="light"] .form-control-custom:focus {
            background-color: #ffffff !important;
            border-color: var(--primary) !important;
            color: #0f172a !important;
        }

        [data-theme="light"] .btn-close-white {
            filter: none !important;
        }
    </style>
@endsection

@section('content')
    <div class="container py-5">
        
        <!-- Header -->
        <div class="page-header d-flex justify-content-between align-items-center flex-wrap g-3">
            <div>
                <h1 class="display-6 fw-bold mb-1">Historial de Boletas</h1>
                <p class="text-white-50 mb-0">Visualiza, consulta y descarga los comprobantes y facturas de matrícula de los estudiantes.</p>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <a href="{{ route('boletas.reporte_semanal') }}" class="btn btn-outline-success rounded-3 px-3 fw-bold d-inline-flex align-items-center">
                    <i class="bi bi-file-earmark-spreadsheet-fill me-2"></i> Reporte Semanal (Excel)
                </a>
                <a href="{{ route('boletas.generar') }}" class="btn btn-search">
                    <i class="bi bi-plus-circle me-1"></i> Generar Nueva Boleta
                </a>
            </div>
        </div>

        <!-- Alerta destacada de boletas firmadas esperando oficialización -->
        @if (isset($count_firmadas) && $count_firmadas > 0)
            <div class="alert alert-success d-flex flex-wrap align-items-center justify-content-between p-3 rounded-4 shadow-sm mb-4 border-2 border-success">
                <div class="d-flex align-items-center gap-3">
                    <i class="bi bi-pen-fill fs-2 text-success"></i>
                    <div>
                        <h5 class="fw-bold mb-0 text-success">Tiene {{ $count_firmadas }} boleta(s) firmada(s) por estudiantes</h5>
                        <p class="mb-0 text-muted small">Los estudiantes completaron su firma digital y están a la espera de que la administración oficialice el trámite.</p>
                    </div>
                </div>
                <a href="{{ route('boletas.index', ['estado' => 'firmada']) }}" class="btn btn-success rounded-pill px-4 fw-bold shadow-sm">
                    <i class="bi bi-filter me-1"></i> Ver Firmadas ({{ $count_firmadas }})
                </a>
            </div>
        @endif

        <!-- Filter Form -->
        <div class="filter-section">
            <form action="{{ route('boletas.index') }}" method="GET" class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label for="search" class="form-label text-white-50 fw-semibold mb-2">Buscar</label>
                    <div class="input-group">
                        <span class="input-group-text bg-transparent border-end-0 border-2" style="border-color: var(--border-dark); border-top-left-radius: 0.75rem; border-bottom-left-radius: 0.75rem; color: var(--text-muted);">
                            <i class="bi bi-search"></i>
                        </span>
                        <input type="text" name="search" id="search" class="form-control form-control-custom border-start-0 ps-0" placeholder="Número de boleta, estudiante..." value="{{ request('search') }}">
                    </div>
                </div>

                <div class="col-md-3">
                    <label for="estado" class="form-label text-white-50 fw-semibold mb-2">Estado de Boleta</label>
                    <select name="estado" id="estado" class="form-select form-control-custom">
                        <option value="">Todos los Estados</option>
                        <option value="firmada" {{ request('estado') == 'firmada' ? 'selected' : '' }}>Firmada (Lista para Oficializar)</option>
                        <option value="pendiente_firma" {{ request('estado') == 'pendiente_firma' ? 'selected' : '' }}>Pendiente de Firma</option>
                        <option value="pendiente" {{ request('estado') == 'pendiente' ? 'selected' : '' }}>Pendiente</option>
                        <option value="pago_parcial" {{ request('estado') == 'pago_parcial' ? 'selected' : '' }}>Pago Parcial</option>
                        <option value="pagada" {{ request('estado') == 'pagada' ? 'selected' : '' }}>Pagada</option>
                        <option value="anulada" {{ request('estado') == 'anulada' ? 'selected' : '' }}>Anulada</option>
                    </select>
                </div>

                <div class="col-md-2">
                    <label for="rubro_ingreso" class="form-label text-white-50 fw-semibold mb-2">Fondo / Rubro</label>
                    <select name="rubro_ingreso" id="rubro_ingreso" class="form-select form-control-custom">
                        <option value="">Todos los Fondos</option>
                        @foreach (['Virtual', 'Presencial', 'Diplomado', 'Viajes'] as $fondoOpt)
                            <option value="{{ $fondoOpt }}" {{ request('rubro_ingreso') == $fondoOpt ? 'selected' : '' }}>{{ $fondoOpt }}</option>
                        @endforeach
                        <option value="sin_asignar" {{ request('rubro_ingreso') == 'sin_asignar' ? 'selected' : '' }}>Sin asignar</option>
                    </select>
                </div>

                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-search flex-grow-1">
                        <i class="bi bi-funnel me-1"></i> Filtrar
                    </button>
                    <a href="{{ route('boletas.index') }}" class="btn btn-clear flex-grow-1 text-center">
                        <i class="bi bi-x-circle me-1"></i> Limpiar
                    </a>
                </div>
            </form>
        </div>

        <!-- Resumen Seccionado por Fondo / Rubro de Ingreso -->
        @if (!empty($resumen_fondos))
            <div class="row g-3 mb-4">
                @php
                    $fondoStyles = [
                        'Virtual' => ['icon' => 'bi-laptop', 'color' => '#0284c7'],
                        'Presencial' => ['icon' => 'bi-building', 'color' => '#059669'],
                        'Diplomado' => ['icon' => 'bi-award', 'color' => '#7c3aed'],
                        'Viajes' => ['icon' => 'bi-airplane', 'color' => '#d97706'],
                        'Sin asignar' => ['icon' => 'bi-question-circle', 'color' => '#64748b'],
                    ];
                @endphp
                @foreach ($resumen_fondos as $fondoNombre => $datosFondo)
                    @if ($fondoNombre !== 'Sin asignar' || $datosFondo['cantidad'] > 0)
                        @php
                            $st = $fondoStyles[$fondoNombre] ?? ['icon' => 'bi-folder', 'color' => '#64748b'];
                            $filtroVal = $fondoNombre === 'Sin asignar' ? 'sin_asignar' : $fondoNombre;
                            $isSelected = request('rubro_ingreso') === $filtroVal;
                        @endphp
                        <div class="col-6 col-md">
                            <a href="{{ route('boletas.index', array_merge(request()->except('page'), ['rubro_ingreso' => $isSelected ? '' : $filtroVal])) }}"
                               class="text-decoration-none d-block h-100 fondo-summary-card"
                               style="{{ $isSelected ? 'border-color: ' . $st['color'] . '; border-width: 2px;' : '' }}">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span class="fw-bold small" style="color: {{ $st['color'] }};">
                                        <i class="bi {{ $st['icon'] }} me-1"></i>{{ $fondoNombre }}
                                    </span>
                                    <span class="badge rounded-pill" style="background: rgba(100, 116, 139, 0.14); color: {{ $st['color'] }};">{{ $datosFondo['cantidad'] }}</span>
                                </div>
                                <div class="fondo-summary-amount">₡{{ number_format($datosFondo['recaudado'], 2) }}</div>
                                <div class="fondo-summary-sub">
                                    Facturado: ₡{{ number_format($datosFondo['facturado'], 2) }}
                                </div>
                            </a>
                        </div>
                    @endif
                @endforeach
            </div>
        @endif

        <!-- Table -->
        <div class="table-container">
            <div class="table-responsive">
                <table class="table table-custom">
                    <thead>
                        <tr>
                            <th>Número Boleta</th>
                            <th>Estudiante</th>
                            <th>Período</th>
                            <th>Total Cobrado</th>
                            <th>Saldo Pendiente</th>
                            <th>Estado</th>
                            <th>Fecha Creación</th>
                            <th>Próximo Vencimiento</th>
                            <th class="text-end">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($boletas as $boleta)
                            @php
                                $cuotaActiva = $boleta->proximaCuota;
                                $totalCuotas = $boleta->seguimientoPagos ? $boleta->seguimientoPagos->count() : ($boleta->cuotas ?: 1);
                                if ($totalCuotas <= 0) $totalCuotas = 1;

                                $vencimientoStr = null;
                                if ($cuotaActiva && $cuotaActiva->fecha_vencimiento) {
                                    $vencimientoStr = $cuotaActiva->fecha_vencimiento;
                                } elseif (!empty($boleta->fechas_vencimiento_json)) {
                                    $fechasArr = json_decode($boleta->fechas_vencimiento_json, true);
                                    if (is_array($fechasArr) && count($fechasArr) > 0) {
                                        $vencimientoStr = $fechasArr[0];
                                    }
                                }
                            @endphp
                            <tr>
                                <td>
                                    <strong class="text-white d-block">{{ $boleta->numero_boleta }}</strong>
                                    @if (!empty($boleta->rubro_ingreso))
                                        <span class="badge bg-info bg-opacity-25 text-info border border-info border-opacity-25 mt-1" style="font-size: 0.7rem;">
                                            {{ $boleta->rubro_ingreso }}
                                        </span>
                                    @endif
                                </td>
                                <td>
                                    <div class="fw-bold" style="color: #f8fafc;">
                                        {{ $boleta->estudiante->nombre ?? 'Desconocido' }} {{ $boleta->estudiante->apellidos ?? '' }}
                                    </div>
                                    <small class="text-white-50">{{ $boleta->estudiante->email ?? '' }}</small>
                                </td>
                                <td>
                                    <span class="text-white-50">{{ $boleta->periodo }}</span>
                                </td>
                                <td>
                                    <strong class="text-white">₡{{ number_format($boleta->total, 2) }}</strong>
                                </td>
                                <td>
                                    <span class="{{ $boleta->saldo_pendiente > 0 ? 'text-danger' : 'text-success' }} fw-bold">
                                        ₡{{ number_format($boleta->saldo_pendiente, 2) }}
                                    </span>
                                </td>
                                <td>
                                    @php
                                        $statusClass = 'status-badge';
                                        if ($boleta->estado == 'firmada') {
                                            $statusClass .= ' bg-success text-white border border-success';
                                        } elseif ($boleta->estado == 'pendiente_firma') {
                                            $statusClass .= ' bg-warning text-dark border border-warning';
                                        } elseif ($boleta->estado == 'pendiente') {
                                            $statusClass .= ' status-pendiente';
                                        } elseif ($boleta->estado == 'pagada') {
                                            $statusClass .= ' status-pagada';
                                        } elseif ($boleta->estado == 'anulada') {
                                            $statusClass .= ' status-anulada';
                                        } else {
                                            $statusClass .= ' status-parcial';
                                        }
                                    @endphp
                                    <span class="{{ $statusClass }}">
                                        @if ($boleta->estado == 'firmada')
                                            <i class="bi bi-pen me-1"></i> Firmada
                                        @elseif ($boleta->estado == 'pendiente_firma')
                                            <i class="bi bi-hourglass-split me-1"></i> Pendiente Firma
                                        @else
                                            {{ ucfirst(str_replace('_', ' ', $boleta->estado)) }}
                                        @endif
                                    </span>
                                </td>
                                <td>
                                    <span class="text-white-50">{{ $boleta->fecha_creacion ? $boleta->fecha_creacion->format('Y-m-d H:i') : 'N/D' }}</span>
                                </td>
                                <td>
                                    @if ($boleta->estado === 'pagada' || $boleta->saldo_pendiente <= 0)
                                        <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 rounded-pill px-2.5 py-1 fw-bold" style="font-size: 0.75rem;">
                                            <i class="bi bi-check-circle-fill me-1"></i> Al día / Pagada
                                        </span>
                                    @elseif ($boleta->estado === 'anulada')
                                        <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25 rounded-pill px-2 py-1" style="font-size: 0.75rem;">
                                            Anulada
                                        </span>
                                    @elseif ($boleta->estado === 'pendiente_firma')
                                        <span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25 rounded-pill px-2 py-1 fw-semibold" style="font-size: 0.75rem;">
                                            <i class="bi bi-hourglass-split me-1"></i> Pendiente Firma
                                        </span>
                                    @elseif ($vencimientoStr)
                                        @php
                                            $fechaVenc = \Carbon\Carbon::parse($vencimientoStr)->startOfDay();
                                            $hoy = \Carbon\Carbon::today();
                                            $diffDias = (int)$hoy->diffInDays($fechaVenc, false);
                                            $numCuota = $cuotaActiva ? $cuotaActiva->numero_cuota : 1;
                                        @endphp

                                        @if ($diffDias < 0)
                                            {{-- Vencida --}}
                                            <div class="d-flex flex-column">
                                                <span class="fw-bold text-danger" style="font-size: 0.88rem;">
                                                    <i class="bi bi-exclamation-triangle-fill me-1"></i>{{ $fechaVenc->format('d/m/Y') }}
                                                </span>
                                                <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 rounded-pill px-2 py-0 mt-1 align-self-start fw-bold" style="font-size: 0.7rem;">
                                                    Venció hace {{ abs($diffDias) }} d (Cuota {{ $numCuota }}/{{ $totalCuotas }})
                                                </span>
                                            </div>
                                        @elseif ($diffDias === 0)
                                            {{-- Vence Hoy --}}
                                            <div class="d-flex flex-column">
                                                <span class="fw-bold text-danger" style="font-size: 0.88rem;">
                                                    <i class="bi bi-bell-fill me-1"></i>{{ $fechaVenc->format('d/m/Y') }}
                                                </span>
                                                <span class="badge bg-danger text-white rounded-pill px-2 py-0 mt-1 align-self-start fw-bold" style="font-size: 0.7rem;">
                                                    ¡Vence Hoy! (Cuota {{ $numCuota }}/{{ $totalCuotas }})
                                                </span>
                                            </div>
                                        @elseif ($diffDias <= 5)
                                            {{-- Vence Pronto (1 a 5 días) --}}
                                            <div class="d-flex flex-column">
                                                <span class="fw-bold text-warning" style="font-size: 0.88rem;">
                                                    <i class="bi bi-clock-history me-1"></i>{{ $fechaVenc->format('d/m/Y') }}
                                                </span>
                                                <span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25 rounded-pill px-2 py-0 mt-1 align-self-start fw-bold" style="font-size: 0.7rem;">
                                                    Vence en {{ $diffDias }} d (Cuota {{ $numCuota }}/{{ $totalCuotas }})
                                                </span>
                                            </div>
                                        @else
                                            {{-- Al día, fecha futura --}}
                                            <div class="d-flex flex-column">
                                                <span class="fw-bold text-white" style="font-size: 0.88rem;">
                                                    <i class="bi bi-calendar-check me-1 text-success"></i>{{ $fechaVenc->format('d/m/Y') }}
                                                </span>
                                                <span class="text-white-50 small mt-1" style="font-size: 0.75rem;">
                                                    Cuota {{ $numCuota }} de {{ $totalCuotas }} (en {{ $diffDias }} d)
                                                </span>
                                            </div>
                                        @endif
                                    @else
                                        <span class="badge bg-secondary bg-opacity-25 text-white-50 rounded-pill px-2 py-1" style="font-size: 0.75rem;" title="Boleta de contado o sin cuotas fraccionadas registradas">
                                            <i class="bi bi-dash-circle me-1"></i>Sin letras
                                        </span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    <div class="d-flex justify-content-end gap-1 flex-wrap">
                                        @if ($boleta->estado == 'firmada')
                                            <a href="{{ route('boletas.procesar', $boleta->id) }}" class="btn btn-sm btn-success fw-bold px-2" title="Procesar y Oficializar Boleta Firmada">
                                                <i class="bi bi-patch-check-fill me-1"></i> Oficializar
                                            </a>
                                        @elseif ($boleta->estado == 'pendiente_firma')
                                            <a href="{{ route('boletas.procesar', $boleta->id) }}" class="btn btn-sm btn-outline-warning" title="Ver Detalles">
                                                <i class="bi bi-eye"></i>
                                            </a>
                                            @if (!empty($boleta->token_firma))
                                                <button type="button" class="btn btn-sm btn-outline-light btn-copy-firma" 
                                                    data-link="{{ route('boletas.firmar_publico', $boleta->token_firma) }}" 
                                                    title="Copiar Enlace de Firma Digital">
                                                    <i class="bi bi-link-45deg"></i>
                                                </button>
                                            @endif
                                        @endif

                                        <a href="{{ route('boletas.pdf', $boleta->id) }}" target="_blank" class="btn btn-sm btn-outline-success" title="Ver Boleta Oficial en PDF">
                                            <i class="bi bi-file-earmark-pdf"></i>
                                        </a>

                                        @if ($boleta->estado !== 'anulada')
                                            <a href="{{ route('boletas.editar', $boleta->id) }}" class="btn btn-sm btn-outline-secondary" title="Editar Cursos, Montos y Parámetros de Boleta">
                                                <i class="bi bi-pencil-square"></i>
                                            </a>
                                        @endif

                                        @if ($boleta->estado !== 'anulada')
                                            @php $waHabilitado = config('modules.modules.whatsapp_n8n', false); @endphp
                                            <button type="button"
                                                class="btn btn-sm {{ $waHabilitado ? 'btn-outline-info btn-enviar-wa-boleta' : 'btn-outline-secondary opacity-50 btn-wa-bloqueado' }}"
                                                data-id="{{ $boleta->id }}" 
                                                data-numero="{{ $boleta->numero_boleta }}" 
                                                data-estudiante="{{ $boleta->estudiante->nombre ?? '' }} {{ $boleta->estudiante->apellidos ?? '' }}" 
                                                title="{{ $waHabilitado ? 'Notificar Boleta por WhatsApp' : 'Acceso no permitido — Servicio de WhatsApp no contratado' }}">
                                                <i class="bi bi-whatsapp"></i>
                                            </button>
                                        @endif

                                        @if ($boleta->estado !== 'anulada' && !empty($boleta->estudiante?->email))
                                            <button type="button" class="btn btn-sm btn-outline-warning btn-enviar-email-boleta" 
                                                data-id="{{ $boleta->id }}" 
                                                data-numero="{{ $boleta->numero_boleta }}" 
                                                data-email="{{ $boleta->estudiante->email }}" 
                                                data-estado="{{ $boleta->estado }}"
                                                title="Enviar Boleta por Correo Electrónico ({{ $boleta->estudiante->email }})">
                                                <i class="bi bi-envelope"></i>
                                            </button>
                                        @endif

                                        @if ($boleta->estado !== 'anulada' && $boleta->saldo_pendiente > 0 && $boleta->estado !== 'pendiente_firma')
                                            <button type="button" class="btn btn-sm btn-outline-primary btn-pago" 
                                                data-id="{{ $boleta->id }}" 
                                                data-numero="{{ $boleta->numero_boleta }}" 
                                                data-saldo="{{ $boleta->saldo_pendiente }}" 
                                                data-interes="{{ $boleta->interes_acumulado ?? 0 }}"
                                                data-vencimiento="{{ $vencimientoStr ? \Carbon\Carbon::parse($vencimientoStr)->format('d/m/Y') : '' }}"
                                                data-cuota-num="{{ $cuotaActiva ? $cuotaActiva->numero_cuota : 1 }}"
                                                data-cuotas-total="{{ $totalCuotas }}"
                                                title="Registrar Pago / Abono">
                                                <i class="bi bi-cash-stack"></i>
                                            </button>
                                        @endif

                                        <button type="button" class="btn btn-sm btn-outline-danger btn-eliminar-boleta" 
                                            data-id="{{ $boleta->id }}" 
                                            data-numero="{{ $boleta->numero_boleta }}" 
                                            title="Eliminar Boleta de Prueba">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="text-center py-5 text-white-50">
                                    <i class="bi bi-receipt display-4 d-block mb-3 text-muted"></i>
                                    No se encontraron boletas en el historial.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <!-- Pagination Footer -->
            @if ($boletas->hasPages())
                <div class="d-flex justify-content-between align-items-center p-4 border-top" style="border-color: var(--border-dark) !important;">
                    <div class="text-white-50" style="font-size: 0.9rem;">
                        Mostrando registros del <strong>{{ $boletas->firstItem() }}</strong> al <strong>{{ $boletas->lastItem() }}</strong> de un total de <strong>{{ $boletas->total() }}</strong>
                    </div>
                    <div>
                        {{ $boletas->links('pagination::bootstrap-5') }}
                    </div>
                </div>
            @endif
        </div>

    </div>

    <!-- Modal Registrar Pago -->
    <div class="modal fade" id="modalPago" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg" style="background-color: var(--card-dark); border: 1px solid var(--border-dark); border-radius: 1.25rem;">
                <div class="modal-header border-bottom" style="border-color: var(--border-dark) !important;">
                    <h5 class="modal-title text-white fw-bold">
                        <i class="bi bi-cash-stack text-success me-2"></i>Registrar Pago / Abono
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="formPago">
                    <input type="hidden" id="pago_boleta_id">
                    <div class="modal-body p-4">
                        <div class="modal-pago-summary p-3 mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="modal-pago-label"><i class="bi bi-receipt me-1"></i> Boleta:</span>
                                <span class="modal-pago-value fs-6 font-monospace" id="pago_boleta_numero"></span>
                            </div>
                            <div class="d-flex justify-content-between align-items-center mb-1" id="row_pago_vencimiento" style="display: none;">
                                <span class="modal-pago-label"><i class="bi bi-calendar-event me-1"></i> Cuota / Vencimiento:</span>
                                <span class="modal-pago-value fs-6 font-monospace text-primary" id="pago_vencimiento_display">-</span>
                            </div>
                            <div class="d-flex justify-content-between align-items-center mb-1" id="row_pago_interes" style="display: none;">
                                <span class="modal-pago-label text-warning"><i class="bi bi-exclamation-triangle-fill me-1"></i> Interés Moratorio:</span>
                                <span class="fw-bold text-warning" id="pago_interes_display">¢0.00</span>
                            </div>
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="modal-pago-label"><i class="bi bi-clock-history me-1"></i> Saldo a Cancelar:</span>
                                <span class="fw-bold text-danger fs-5" id="pago_saldo_display"></span>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label text-white-50 fw-semibold">Monto a Cancelar (¢)</label>
                            <input type="number" step="0.01" min="0.01" id="pago_monto" class="form-control form-control-custom" required>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <label class="form-label text-white-50 fw-semibold">Método de Pago</label>
                                <select id="pago_metodo" class="form-select form-control-custom">
                                    <option value="Transferencia / SINPE">Transferencia / SINPE Móvil</option>
                                    <option value="Tarjeta de Débito/Crédito">Tarjeta de Débito / Crédito</option>
                                    <option value="Efectivo">Efectivo</option>
                                    <option value="Depósito Bancario">Depósito Bancario</option>
                                    <option value="Otro">Otro</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label text-white-50 fw-semibold">Cuenta de Registro</label>
                                <select id="pago_cuenta_registro" class="form-select form-control-custom">
                                    <option value="BCR CEFI">BCR CEFI</option>
                                    <option value="BN CEFI">BN CEFI</option>
                                    <option value="BAC CEFI">BAC CEFI</option>
                                    <option value="CAJA EFECTIVO">CAJA EFECTIVO</option>
                                </select>
                            </div>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-md-7">
                                <label class="form-label text-white-50 fw-semibold">Descripción Contable</label>
                                <select id="pago_descripcion" class="form-select form-control-custom">
                                    <option value="MENSUALIDAD">MENSUALIDAD</option>
                                    <option value="ABONO DE MENSUALIDAD">ABONO DE MENSUALIDAD</option>
                                    <option value="SALDO DE MENSUALIDAD">SALDO DE MENSUALIDAD</option>
                                    <option value="MATRÍCULA">MATRÍCULA</option>
                                    <option value="OTRO RUBRO">OTRO RUBRO</option>
                                </select>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label text-white-50 fw-semibold">Comisión Datáfono (%)</label>
                                <input type="number" step="0.01" min="0" max="100" id="pago_comision" class="form-control form-control-custom" value="0">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label text-white-50 fw-semibold">Comprobante / Referencia (Ej: SP-86794293)</label>
                            <input type="text" id="pago_referencia" class="form-control form-control-custom" placeholder="# Comprobante o Detalle">
                        </div>

                        <div class="form-check form-switch mb-2" id="contenedor_pago_condonar">
                            <input class="form-check-input" type="checkbox" id="pago_condonar">
                            <label class="form-check-label text-warning small fw-semibold" for="pago_condonar">
                                Condonar morosidad acumulada en cuotas pendientes (<span id="pago_condonar_monto">¢0.00</span>)
                            </label>
                        </div>
                    </div>
                    <div class="modal-footer border-top" style="border-color: var(--border-dark) !important;">
                        <button type="button" class="btn btn-clear" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-search">
                            <i class="bi bi-check-circle me-1"></i> Confirmar Pago
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@section('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const modalPagoEl = document.getElementById('modalPago');
            const modalPago = modalPagoEl ? new bootstrap.Modal(modalPagoEl) : null;

            let saldoActualModal = 0;
            let interesActualModal = 0;

            function actualizarMontoPagoConCondonacion() {
                const condonar = document.getElementById('pago_condonar').checked;
                const saldoEfectivo = condonar ? Math.max(0, saldoActualModal - interesActualModal) : saldoActualModal;

                document.getElementById('pago_saldo_display').textContent = '¢' + saldoEfectivo.toLocaleString('es-CR', {minimumFractionDigits: 2});
                document.getElementById('pago_monto').value = saldoEfectivo.toFixed(2);
                document.getElementById('pago_monto').max = saldoEfectivo.toFixed(2);
            }

            document.getElementById('pago_condonar')?.addEventListener('change', actualizarMontoPagoConCondonacion);

            document.querySelectorAll('.btn-pago').forEach(btn => {
                btn.addEventListener('click', function() {
                    const id = this.dataset.id;
                    const numero = this.dataset.numero;
                    saldoActualModal = parseFloat(this.dataset.saldo || 0);
                    interesActualModal = parseFloat(this.dataset.interes || 0);

                    document.getElementById('pago_boleta_id').value = id;
                    document.getElementById('pago_boleta_numero').textContent = numero;
                    document.getElementById('pago_condonar').checked = false;
                    document.getElementById('pago_referencia').value = '';

                    const rowInteres = document.getElementById('row_pago_interes');
                    const contCondonar = document.getElementById('contenedor_pago_condonar');
                    const txtCondonarMonto = document.getElementById('pago_condonar_monto');
                    const rowVenc = document.getElementById('row_pago_vencimiento');
                    const vencimiento = this.dataset.vencimiento;
                    const cuotaNum = this.dataset.cuotaNum;
                    const cuotasTotal = this.dataset.cuotasTotal;

                    if (vencimiento) {
                        rowVenc.style.display = 'flex';
                        document.getElementById('pago_vencimiento_display').textContent = `Cuota ${cuotaNum}/${cuotasTotal} (${vencimiento})`;
                    } else {
                        rowVenc.style.display = 'none';
                    }

                    if (interesActualModal > 0) {
                        rowInteres.style.display = 'flex';
                        document.getElementById('pago_interes_display').textContent = '¢' + interesActualModal.toLocaleString('es-CR', {minimumFractionDigits: 2});
                        contCondonar.style.display = 'block';
                        txtCondonarMonto.textContent = '¢' + interesActualModal.toLocaleString('es-CR', {minimumFractionDigits: 2});
                    } else {
                        rowInteres.style.display = 'none';
                        contCondonar.style.display = 'none';
                    }

                    actualizarMontoPagoConCondonacion();
                    modalPago.show();
                });
            });

            document.getElementById('pago_metodo')?.addEventListener('change', function() {
                const esTarjeta = this.value.toLowerCase().includes('tarjeta');
                const inpCom = document.getElementById('pago_comision');
                if (inpCom) {
                    inpCom.value = esTarjeta ? '4.90' : '0';
                }
            });

            document.getElementById('formPago')?.addEventListener('submit', async function(e) {
                e.preventDefault();
                const id = document.getElementById('pago_boleta_id').value;
                const monto = document.getElementById('pago_monto').value;
                const metodo = document.getElementById('pago_metodo').value;
                const cuenta_registro = document.getElementById('pago_cuenta_registro')?.value || 'BCR CEFI';
                const descripcion_pago = document.getElementById('pago_descripcion')?.value || 'MENSUALIDAD';
                const comision_porcentaje = document.getElementById('pago_comision')?.value || 0;
                const referencia = document.getElementById('pago_referencia').value;
                const condonar = document.getElementById('pago_condonar').checked;

                Swal.fire({
                    title: 'Procesando pago...',
                    text: 'Por favor espere un momento',
                    allowOutsideClick: false,
                    didOpen: () => Swal.showLoading()
                });

                try {
                    const res = await fetch(`/boletas/${id}/pago`, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify({
                            monto: monto,
                            metodo: metodo,
                            cuenta_registro: cuenta_registro,
                            descripcion_pago: descripcion_pago,
                            comision_porcentaje: comision_porcentaje,
                            referencia: referencia,
                            condonar_interes: condonar
                        })
                    });
                    const data = await res.json();
                    if (data.success) {
                        modalPago.hide();
                        Swal.fire({
                            icon: 'success',
                            title: '¡Pago Registrado!',
                            text: data.message,
                            confirmButtonColor: '#5fb230'
                        }).then(() => window.location.reload());
                    } else {
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: data.message || 'No se pudo procesar el pago'
                        });
                    }
                } catch (err) {
                    Swal.fire({
                        icon: 'error',
                        title: 'Error de Red',
                        text: err.message
                    });
                }
            });

            // Eliminar Boleta Individual (Requiere clave de autorización de administrador)
            document.querySelectorAll('.btn-eliminar-boleta, .btn-anular').forEach(btn => {
                btn.addEventListener('click', function() {
                    const id = this.dataset.id;
                    const numero = this.dataset.numero;
                    const isLight = (document.documentElement.getAttribute('data-theme') || localStorage.getItem('theme')) === 'light';

                    Swal.fire({
                        title: '¿Eliminar Boleta ' + numero + '?',
                        html: `
                            <div class="text-start">
                                <div class="alert alert-danger py-2 px-3 small fw-bold mb-3" style="border-radius: 0.5rem;">
                                    <i class="bi bi-exclamation-octagon-fill me-1"></i> Esta acción es <strong>irreversible</strong> y eliminará permanentemente la boleta <u>${numero}</u>, sus cuotas de pago, comprobantes y matrículas asociadas.
                                </div>
                                <label class="form-label small fw-bold mb-1" style="color: ${isLight ? '#0f172a' : '#f8fafc'};">
                                    Ingrese clave de administrador para autorizar:
                                </label>
                                <input type="password" id="swal_boleta_admin_pwd" class="form-control text-center" placeholder="Clave de administrador" autocomplete="new-password" style="background-color: ${isLight ? '#ffffff' : '#0f172a'}; color: ${isLight ? '#0f172a' : '#f8fafc'}; border: 2px solid ${isLight ? '#cbd5e1' : '#334155'}; border-radius: 0.75rem; padding: 0.65rem 1rem; font-size: 1rem;">
                            </div>
                        `,
                        icon: 'warning',
                        iconColor: '#ef4444',
                        showCancelButton: true,
                        confirmButtonColor: '#dc3545',
                        cancelButtonColor: '#6c757d',
                        confirmButtonText: '<i class="bi bi-trash-fill me-1"></i> Sí, autorizar y eliminar',
                        cancelButtonText: 'Cancelar',
                        background: isLight ? '#ffffff' : '#1e293b',
                        color: isLight ? '#0f172a' : '#f8fafc',
                        didOpen: () => {
                            const input = document.getElementById('swal_boleta_admin_pwd');
                            if (input) {
                                input.focus();
                                input.addEventListener('keyup', (ev) => {
                                    if (ev.key === 'Enter') {
                                        Swal.clickConfirm();
                                    }
                                });
                            }
                        },
                        preConfirm: () => {
                            const pwd = document.getElementById('swal_boleta_admin_pwd').value.trim();
                            if (!pwd) {
                                Swal.showValidationMessage('Debe ingresar la clave de administrador para autorizar');
                                return false;
                            }
                            return pwd;
                        }
                    }).then(async (result) => {
                        if (result.isConfirmed && result.value) {
                            Swal.fire({
                                title: 'Eliminando boleta...',
                                text: 'Verificando autorización y limpiando registros contables...',
                                allowOutsideClick: false,
                                didOpen: () => Swal.showLoading()
                            });

                            try {
                                const res = await fetch(`/boletas/${id}/eliminar`, {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/json',
                                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                        'Accept': 'application/json'
                                    },
                                    body: JSON.stringify({
                                        admin_password: result.value
                                    })
                                });

                                let data;
                                try {
                                    data = await res.json();
                                } catch (e) {
                                    data = { success: false, message: 'Respuesta del servidor (HTTP ' + res.status + ')' };
                                }

                                if (res.ok && data.success) {
                                    Swal.fire({
                                        icon: 'success',
                                        title: '¡Boleta Eliminada!',
                                        text: data.message,
                                        confirmButtonColor: '#5fb230'
                                    }).then(() => window.location.reload());
                                } else {
                                    Swal.fire({
                                        icon: 'error',
                                        title: 'Error al Eliminar',
                                        text: data.message || ('Error ' + res.status + ': No se pudo eliminar la boleta')
                                    });
                                }
                            } catch (err) {
                                Swal.fire({
                                    icon: 'error',
                                    title: 'Error de Red',
                                    text: err.message
                                });
                            }
                        }
                    });
                });
            });

            // Botón de WhatsApp bloqueado cuando el módulo no está contratado
            document.querySelectorAll('.btn-wa-bloqueado').forEach(btn => {
                btn.addEventListener('click', function() {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Acceso no permitido',
                        text: 'El servicio de envío de notificaciones por WhatsApp no está habilitado en tu suscripción actual. Contacta a soporte para activarlo.',
                        confirmButtonColor: '#64748b',
                        confirmButtonText: 'Entendido'
                    });
                });
            });

            // Enviar Boleta por WhatsApp
            document.querySelectorAll('.btn-enviar-wa-boleta').forEach(btn => {
                btn.addEventListener('click', function() {
                    const id = this.dataset.id;
                    const numero = this.dataset.numero;
                    const estudiante = this.dataset.estudiante;

                    Swal.fire({
                        title: 'Notificar por WhatsApp',
                        text: `¿Desea enviar la boleta ${numero} al estudiante ${estudiante} por WhatsApp?`,
                        icon: 'question',
                        showCancelButton: true,
                        confirmButtonColor: '#25d366',
                        cancelButtonColor: '#6c757d',
                        confirmButtonText: '<i class="bi bi-send-fill me-1"></i> Sí, enviar',
                        cancelButtonText: 'Cancelar'
                    }).then(async (result) => {
                        if (result.isConfirmed) {
                            Swal.fire({
                                title: 'Enviando WhatsApp...',
                                text: 'Despachando notificación vía n8n...',
                                allowOutsideClick: false,
                                didOpen: () => Swal.showLoading()
                            });

                            try {
                                const res = await fetch(`/boletas/${id}/enviar-whatsapp`, {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/json',
                                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                                    }
                                });
                                const data = await res.json();
                                if (data.success) {
                                    Swal.fire({
                                        icon: 'success',
                                        title: '¡Notificación Enviada!',
                                        text: data.message,
                                        confirmButtonColor: '#25d366'
                                    });
                                } else {
                                    Swal.fire({
                                        icon: 'warning',
                                        title: 'No se pudo enviar automáticamente',
                                        text: data.message,
                                        showCancelButton: true,
                                        confirmButtonColor: '#25d366',
                                        confirmButtonText: 'Abrir WhatsApp Web',
                                        cancelButtonText: 'Cerrar'
                                    }).then((subRes) => {
                                        if (subRes.isConfirmed && data.wa_link) {
                                            window.open(data.wa_link, '_blank');
                                        }
                                    });
                                }
                            } catch (err) {
                                Swal.fire('Error de Red', err.message, 'error');
                            }
                        }
                    });
                });
            });

            // Enviar Boleta por Correo Electrónico
            document.querySelectorAll('.btn-enviar-email-boleta').forEach(btn => {
                btn.addEventListener('click', function() {
                    const id = this.dataset.id;
                    const numero = this.dataset.numero;
                    const email = this.dataset.email;
                    const estado = this.dataset.estado;
                    const esFirma = (estado === 'pendiente_firma');

                    Swal.fire({
                        title: 'Enviar por Correo Electrónico',
                        html: `
                            <div class="text-start">
                                <p class="mb-2">¿Desea enviar la boleta <strong>${numero}</strong> por correo electrónico?</p>
                                <div class="p-3 rounded bg-light text-dark mb-2 small border">
                                    <div class="mb-1"><strong>Destinatario:</strong> <span class="text-primary">${email}</span></div>
                                    <div><strong>Modalidad:</strong> ${esFirma ? '<span class="badge bg-warning text-dark">Enlace de Firma Digital</span>' : '<span class="badge bg-success">Boleta Oficial (PDF Adjunto)</span>'}</div>
                                </div>
                            </div>
                        `,
                        icon: 'question',
                        showCancelButton: true,
                        confirmButtonColor: '#1066ad',
                        cancelButtonColor: '#6c757d',
                        confirmButtonText: '<i class="bi bi-envelope-fill me-1"></i> Sí, Enviar Correo',
                        cancelButtonText: 'Cancelar'
                    }).then(async (result) => {
                        if (result.isConfirmed) {
                            Swal.fire({
                                title: 'Enviando correo...',
                                text: `Conectando con el servidor de correo institucional para enviar a ${email}...`,
                                allowOutsideClick: false,
                                didOpen: () => Swal.showLoading()
                            });

                            try {
                                const res = await fetch(`/boletas/${id}/enviar-email`, {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/json',
                                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                                    }
                                });
                                const data = await res.json();
                                if (data.success) {
                                    Swal.fire({
                                        icon: 'success',
                                        title: '¡Correo Enviado!',
                                        text: data.message,
                                        confirmButtonColor: '#1066ad'
                                    });
                                } else {
                                    Swal.fire({
                                        icon: 'error',
                                        title: 'Error de Envío',
                                        text: data.message || 'No se pudo enviar el correo'
                                    });
                                }
                            } catch (err) {
                                Swal.fire('Error de Conexión', err.message, 'error');
                            }
                        }
                    });
                });
            });

            // Copiar enlace de firma digital
            document.querySelectorAll('.btn-copy-firma').forEach(btn => {
                btn.addEventListener('click', function() {
                    const link = this.dataset.link;
                    if (navigator.clipboard && window.isSecureContext) {
                        navigator.clipboard.writeText(link).then(() => {
                            Swal.fire({
                                icon: 'success',
                                title: '¡Enlace Copiado!',
                                text: 'El enlace de firma digital fue copiado al portapapeles.',
                                timer: 2000,
                                showConfirmButton: false,
                                toast: true,
                                position: 'top-end'
                            });
                        });
                    } else {
                        prompt('Copie el siguiente enlace para que el estudiante firme la boleta:', link);
                    }
                });
            });
        });
    </script>
@endsection
