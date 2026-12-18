@extends('layouts.app')

@section('title', 'Inbox BPM - Mis Cursos')

@section('styles')
    <style>
        .page-header {
            background-color: var(--card-dark);
            border: 1px solid var(--border-dark);
            border-radius: 1.5rem;
            padding: 2rem 2.5rem;
            margin-bottom: 2rem;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.08);
        }

        .glass-card {
            background-color: var(--card-dark);
            border: 1px solid var(--border-dark);
            border-radius: 1.5rem;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.08);
            margin-bottom: 2rem;
            overflow: hidden;
        }

        .form-select-custom {
            background-color: var(--card-dark);
            border: 1px solid var(--border-dark);
            border-radius: 0.75rem;
            color: var(--text-light);
            padding: 0.5rem 1rem;
            transition: all 0.3s;
        }

        .form-select-custom:focus {
            background-color: var(--card-dark);
            border-color: var(--primary);
            color: var(--text-light);
            outline: none;
        }

        /* Course Item Card */
        .course-item-card {
            background-color: var(--card-dark);
            border: 1px solid var(--border-dark);
            border-radius: 1.25rem;
            padding: 1.75rem;
            margin-bottom: 1.5rem;
            transition: all 0.3s ease;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.06);
        }

        .course-item-card:hover {
            border-color: var(--primary);
            transform: translateY(-3px);
            box-shadow: 0 15px 30px rgba(95, 178, 48, 0.15);
        }

        .course-program-title {
            color: var(--primary) !important;
            font-size: 0.75rem;
            font-weight: 800;
            letter-spacing: 0.5px;
            text-transform: uppercase;
        }

        .course-materia-title {
            color: var(--text-light) !important;
            font-size: 1.25rem;
            font-weight: 700;
        }

        .course-details-text {
            color: var(--text-muted) !important;
            font-size: 0.875rem;
        }

        .badge-code {
            background-color: rgba(100, 116, 139, 0.2) !important;
            color: var(--text-light) !important;
            border: 1px solid var(--border-dark) !important;
            font-weight: 700;
            padding: 0.4rem 0.8rem;
            border-radius: 2rem;
            font-size: 0.7rem;
        }

        .badge-checklist {
            font-size: 0.65rem;
            padding: 0.4rem 0.8rem;
            border-radius: 2rem;
            font-weight: 700;
            letter-spacing: 0.5px;
            text-transform: uppercase;
        }

        .badge-checklist-active {
            background-color: rgba(95, 178, 48, 0.15) !important;
            color: #5fb230 !important;
            border: 1px solid rgba(95, 178, 48, 0.3) !important;
        }

        .badge-checklist-inactive {
            background-color: rgba(100, 116, 139, 0.1) !important;
            color: var(--text-muted) !important;
            border: 1px solid var(--border-dark) !important;
        }

        [data-theme="light"] .badge-checklist-active {
            background-color: rgba(95, 178, 48, 0.15) !important;
            color: #2e6b17 !important;
            border: 1px solid rgba(95, 178, 48, 0.4) !important;
        }

        [data-theme="light"] .badge-checklist-inactive {
            background-color: #f1f5f9 !important;
            color: #64748b !important;
            border: 1px solid #cbd5e1 !important;
        }

        .btn-course-panel {
            background-color: var(--primary) !important;
            color: #ffffff !important;
            border: none !important;
            padding: 0.65rem 1.25rem;
            border-radius: 0.75rem;
            font-weight: 700;
            box-shadow: 0 4px 12px rgba(95, 178, 48, 0.25);
            transition: all 0.2s ease;
        }

        .btn-course-panel:hover {
            background-color: var(--primary-dark) !important;
            color: #ffffff !important;
            transform: translateY(-1px);
            box-shadow: 0 6px 16px rgba(95, 178, 48, 0.35);
        }
    </style>
@endsection

@section('content')
    <div class="container py-5">
        
        <!-- Breadcrumb -->
        <nav aria-label="breadcrumb" class="mb-4">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="{{ route('dashboard') }}" class="text-decoration-none text-white-50"><i class="bi bi-house-door"></i> Inicio</a></li>
                <li class="breadcrumb-item active text-white" aria-current="page">Mis Cursos</li>
            </ol>
        </nav>

        <!-- Header -->
        <div class="page-header d-flex justify-content-between align-items-end flex-wrap g-3">
            <div>
                <h1 class="display-6 fw-bold mb-1 text-white">
                    {{ $es_admin ? 'Todos los Cursos Programados' : 'Mis Cursos Asignados' }}
                </h1>
                <p class="text-white-50 mb-0">Gestión docente, control de rúbricas y entrega de actas oficiales.</p>
            </div>
            
            <div>
                @php
                    $totalDisp = count($periodos);
                    $totalSel = count($periodos_seleccionados ?? []);
                    if ($totalSel === 1) {
                        $textoBtnPeriodo = $periodos_seleccionados[0];
                    } elseif ($totalDisp > 0 && $totalSel >= $totalDisp) {
                        $textoBtnPeriodo = "Todos los períodos ({$totalSel})";
                    } else {
                        $textoBtnPeriodo = "{$totalSel} períodos seleccionados";
                    }
                @endphp
                <form action="{{ route('mis_cursos.index') }}" method="GET" id="form-filtro-periodos" class="dropdown">
                    <button type="button"
                            class="form-select form-select-custom text-start d-flex align-items-center justify-content-between"
                            style="min-width: 260px;"
                            data-bs-toggle="dropdown"
                            data-bs-auto-close="outside"
                            aria-expanded="false">
                        <span class="text-truncate" style="max-width: 220px;">{{ $textoBtnPeriodo }}</span>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end p-2 shadow-lg" style="min-width: 280px; max-height: 340px; overflow-y: auto; background-color: var(--card-dark); border: 1px solid var(--border-dark);">
                        <div class="d-flex justify-content-between align-items-center px-2 pb-2 mb-2" style="border-bottom: 1px solid var(--border-dark);">
                            <span class="small fw-bold text-white-50">Seleccionar períodos</span>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none text-info" onclick="toggleTodosPeriodos(true)">Todos</button>
                                <span class="text-white-50 small">|</span>
                                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none text-secondary" onclick="toggleTodosPeriodos(false)">Limpiar</button>
                            </div>
                        </div>
                        <div class="d-flex flex-column gap-1 mb-2">
                            @foreach ($periodos as $idx => $p)
                                @php $checked = in_array($p, $periodos_seleccionados ?? [], true); @endphp
                                <label class="d-flex align-items-center gap-2 px-2 py-2 rounded-2 mb-0" style="cursor: pointer;" for="chk-cefi-periodo-{{ $idx }}">
                                    <input class="form-check-input m-0 flex-shrink-0 chk-periodo-item"
                                           style="width: 1.15em; height: 1.15em; cursor: pointer; border: 1.5px solid #64748b;"
                                           type="checkbox"
                                           name="periodos[]"
                                           value="{{ $p }}"
                                           id="chk-cefi-periodo-{{ $idx }}"
                                           {{ $checked ? 'checked' : '' }}>
                                    <span class="small text-white">{{ $p }}</span>
                                </label>
                            @endforeach
                        </div>
                        <div class="pt-2" style="border-top: 1px solid var(--border-dark);">
                            <button type="submit" class="btn btn-primary btn-sm w-100 fw-bold">
                                <i class="bi bi-funnel-fill me-1"></i> Mostrar seleccionados
                            </button>
                        </div>
                    </div>
                </form>
                <script>
                    function toggleTodosPeriodos(marcar) {
                        document.querySelectorAll('.chk-periodo-item').forEach(function(chk) {
                            chk.checked = marcar;
                        });
                    }
                    document.getElementById('form-filtro-periodos')?.addEventListener('submit', function(e) {
                        if (document.querySelectorAll('.chk-periodo-item:checked').length === 0) {
                            e.preventDefault();
                            alert('Seleccione al menos un período para mostrar.');
                        }
                    });
                </script>
            </div>
        </div>

        <!-- LISTADO DE CURSOS -->
        <div class="row g-4">
            @if (count($cursos) > 0)
                @foreach ($cursos as $c)
                    <div class="col-lg-6">
                        <div class="course-item-card">
                            <div class="d-flex justify-content-between align-items-start mb-3">
                                <div class="pe-2">
                                    <span class="course-program-title d-block mb-1">
                                        {{ $c->planEstudio->programa->nombre_programa ?? 'Programa no definido' }}
                                    </span>
                                    <h4 class="course-materia-title mb-0">{{ $c->planEstudio->materia }}</h4>
                                </div>
                                <span class="badge badge-code flex-shrink-0">
                                    {{ $c->planEstudio->codigo }}
                                </span>
                            </div>

                            <p class="course-details-text mb-3">
                                <i class="bi bi-clock me-1"></i> Horario: <strong>{{ $c->horario ?: 'Sin horario asignado' }}</strong><br>
                                <i class="bi bi-person-fill me-1"></i> Docente: <strong>{{ $c->profesor->nombre ?? 'N/A' }} {{ $c->profesor->apellidos ?? '' }}</strong>
                            </p>

                            <!-- Checklist metrics badges -->
                            <div class="d-flex flex-wrap gap-1.5 mb-4">
                                <span class="badge badge-checklist {{ $c->check_recursos ? 'badge-checklist-active' : 'badge-checklist-inactive' }}">Recursos</span>
                                <span class="badge badge-checklist {{ $c->check_portada ? 'badge-checklist-active' : 'badge-checklist-inactive' }}">Portada</span>
                                <span class="badge badge-checklist {{ $c->check_moodle ? 'badge-checklist-active' : 'badge-checklist-inactive' }}">Moodle</span>
                                <span class="badge badge-checklist {{ $c->check_estudiantes ? 'badge-checklist-active' : 'badge-checklist-inactive' }}">Alumnos</span>
                                <span class="badge badge-checklist {{ $c->check_actividades ? 'badge-checklist-active' : 'badge-checklist-inactive' }}">Act.</span>
                                <span class="badge badge-checklist {{ $c->check_calificaciones ? 'badge-checklist-active' : 'badge-checklist-inactive' }}">Notas</span>
                                <span class="badge badge-checklist {{ $c->check_acta ? 'badge-checklist-active' : 'badge-checklist-inactive' }}">Acta</span>
                                <span class="badge badge-checklist {{ $c->check_pago ? 'badge-checklist-active' : 'badge-checklist-inactive' }}">Pago</span>
                            </div>

                            <div class="d-flex flex-wrap gap-2">
                                <a href="{{ route('mis_cursos.ver', $c->id_curso_activo) }}" class="btn btn-course-panel text-center flex-grow-1">
                                    <i class="bi bi-gear-wide-connected me-1"></i> Abrir Panel de Curso
                                </a>
                                <a href="{{ route('mis_cursos.informe_ejecutivo', $c->id_curso_activo) }}" target="_blank" class="btn btn-outline-info rounded-3 px-3 d-inline-flex align-items-center" title="Informe Ejecutivo y Nómina Oficial">
                                    <i class="bi bi-file-earmark-text me-1"></i> Informe Ejecutivo
                                </a>
                                <a href="{{ route('mis_cursos.cortina', $c->id_curso_activo) }}" target="_blank" class="btn btn-outline-warning rounded-3 px-3 d-inline-flex align-items-center" title="Pantalla de Bienvenida / Zoom">
                                    <i class="bi bi-display"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                @endforeach
            @else
                <div class="col-12">
                    <div class="card glass-card p-5 text-center text-white-50">
                        <i class="bi bi-book display-4 d-block mb-3"></i>
                        No se encontraron cursos programados o asignados para el periodo seleccionado.
                    </div>
                </div>
            @endif
        </div>

    </div>
@endsection
