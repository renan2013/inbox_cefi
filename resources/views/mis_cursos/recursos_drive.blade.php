@extends('layouts.app')

@section('title', 'Gestionar Recursos - ' . $curso->planEstudio->materia)

@section('styles')
<style>
    :root {
        --primary-blue: #0d6efd;
        --primary-blue-hover: #0b5ed7;
        --card-dark-bg: var(--card-dark);
        --border-color: var(--border-dark);
    }

    .main-container {
        padding-top: 2rem;
        padding-bottom: 4rem;
        color: #f8fafc;
    }

    .resource-card {
        background-color: var(--card-dark-bg);
        border: 1px solid var(--border-color);
        border-radius: 1.5rem;
        box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
        padding: 2rem;
        margin-bottom: 2rem;
    }

    .table-custom {
        margin-bottom: 0;
        background-color: transparent !important;
    }

    .table-custom td, .table-custom th {
        background-color: transparent !important;
        color: #cbd5e1 !important;
        border-bottom: 1px solid var(--border-color);
        padding: 1rem;
        vertical-align: middle;
    }

    .table-custom th {
        color: #94a3b8 !important;
        font-weight: 700;
        text-transform: uppercase;
        font-size: 0.75rem;
        letter-spacing: 0.05em;
    }

    .form-control-custom, .form-select-custom {
        background-color: rgba(15, 23, 42, 0.5) !important;
        border: 1px solid var(--border-color) !important;
        color: #f8fafc !important;
        border-radius: 0.5rem !important;
        padding: 0.6rem 1rem !important;
    }

    .form-control-custom:focus, .form-select-custom:focus {
        border-color: var(--primary-blue) !important;
        outline: none !important;
        box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.25) !important;
    }

    .btn-action {
        width: 32px;
        height: 32px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 0.5rem;
        transition: all 0.2s ease;
    }

    .btn-action:hover {
        transform: translateY(-2px);
    }
</style>
@endsection

@section('content')
<div class="container-fluid px-md-5 main-container">
    
    <!-- Breadcrumb -->
    <nav aria-label="breadcrumb" class="mb-4">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('dashboard') }}" class="text-decoration-none text-white-50"><i class="bi bi-house-door"></i> Inicio</a></li>
            <li class="breadcrumb-item"><a href="{{ route('mis_cursos.index') }}" class="text-decoration-none text-white-50">Mis Cursos</a></li>
            <li class="breadcrumb-item"><a href="{{ route('mis_cursos.ver', $curso->id_curso_activo) }}" class="text-decoration-none text-white-50">{{ $curso->planEstudio->materia }}</a></li>
            <li class="breadcrumb-item active text-white" aria-current="page">Recursos del Curso</li>
        </ol>
    </nav>

    <!-- Header Panel -->
    <div class="resource-card">
        <div class="row align-items-center">
            <div class="col-md-9">
                <h1 class="h2 fw-bold text-white mb-1"><i class="bi bi-cloud-arrow-up-fill text-primary me-2"></i> Gestión de Recursos del Curso</h1>
                <p class="text-white-50 mb-0">Suba materiales de clase y recursos directamente a la base de datos de la plataforma.</p>
            </div>
            <div class="col-md-3 text-md-end mt-3 mt-md-0">
                <a href="{{ route('mis_cursos.ver', $curso->id_curso_activo) }}" class="btn btn-outline-light rounded-pill px-4" id="btn_volver_curso">
                    <i class="bi bi-arrow-left me-1"></i> Volver al Curso
                </a>
            </div>
        </div>
    </div>

    @if (session('success'))
        <div class="alert alert-success border-0 rounded-4 d-flex align-items-center mb-4" style="background-color: rgba(16, 185, 129, 0.1); color: #34d399; border: 1px solid rgba(16, 185, 129, 0.2) !important;">
            <i class="bi bi-check-circle-fill fs-4 me-3"></i>
            <div>{{ session('success') }}</div>
        </div>
    @endif

    @if (session('error'))
        <div class="alert alert-danger border-0 rounded-4 d-flex align-items-center mb-4" style="background-color: rgba(239, 68, 68, 0.1); color: #f87171; border: 1px solid rgba(239, 68, 68, 0.2) !important;">
            <i class="bi bi-exclamation-triangle-fill fs-4 me-3"></i>
            <div>{{ session('error') }}</div>
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger border-0 rounded-4 d-flex align-items-center mb-4" style="background-color: rgba(239, 68, 68, 0.1); color: #f87171; border: 1px solid rgba(239, 68, 68, 0.2) !important;">
            <i class="bi bi-exclamation-triangle-fill fs-4 me-3"></i>
            <div>{{ $errors->first() }}</div>
        </div>
    @endif

    <div class="row g-4">
        <!-- Formulario de Subida -->
        <div class="col-lg-4">
            <div class="resource-card h-100">
                <h4 class="h5 fw-bold text-white mb-4"><i class="bi bi-file-earmark-plus me-2 text-primary"></i> Subir Nuevo Archivo</h4>
                
                <form action="{{ route('mis_cursos.recursos_drive.guardar', $curso->id_curso_activo) }}" method="POST" enctype="multipart/form-data" id="form_subir_recurso">
                    @csrf
                    
                    <div class="row g-2 mb-3">
                        <div class="col-7">
                            <label class="form-label text-white-50 small fw-bold">Categoría</label>
                            <select name="categoria" id="selectCategoriaRecurso" class="form-select form-control-custom w-100">
                                <option value="lectura">📖 Lecturas / PDFs</option>
                                <option value="video_clase">🎬 Videos de Clase</option>
                                <option value="guia_estudiante">🎓 Guías Estudiantes</option>
                                <option value="material_apoyo">📎 Material de Apoyo</option>
                            </select>
                        </div>
                        <div class="col-5">
                            <label class="form-label text-white-50 small fw-bold">Semana</label>
                            <select name="semana" id="selectSemanaRecurso" class="form-select form-control-custom w-100">
                                <option value="0">General</option>
                                @for ($sw = 1; $sw <= 16; $sw++)
                                    <option value="{{ $sw }}">Semana {{ $sw }}</option>
                                @endfor
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label text-white-50 small fw-bold">Arrastra o Selecciona Archivo(s)</label>
                        <div id="dropZoneRecursos" class="border border-2 rounded-3 p-3 text-center bg-black bg-opacity-25" style="cursor: pointer; border-style: dashed !important; border-color: rgba(96,165,250,0.6) !important;">
                            <i class="bi bi-cloud-arrow-up fs-2 text-info d-block mb-1"></i>
                            <div class="small fw-semibold text-white">Suelta tus archivos aquí</div>
                            <div class="x-small text-white-50 mb-2">o haz clic para seleccionar varios</div>
                            <input type="file" name="archivo_drive[]" class="form-control form-control-custom w-100" id="archivo_drive" multiple required>
                        </div>
                        <div id="resumenSeleccion" class="small text-info mt-2 d-none"></div>
                        <div class="d-flex justify-content-between align-items-center mt-2">
                            <div class="form-text text-white-50 x-small mb-0">
                                Puedes seleccionar varios archivos a la vez. Máx. por archivo: <strong id="label_max_mb">{{ $maxMb ?? 20 }}MB</strong>.
                            </div>
                            @if (!empty($es_admin))
                                <button type="button" class="btn btn-sm btn-link text-primary p-0 text-decoration-none fw-bold small" onclick="cambiarLimiteMb()">
                                    <i class="bi bi-sliders me-1"></i> Ajustar límite
                                </button>
                            @endif
                        </div>
                    </div>

                    <div id="uploadProgressBox" class="mb-3 p-3 rounded-3 border border-secondary bg-black bg-opacity-25 d-none">
                        <div class="d-flex justify-content-between align-items-center small mb-1">
                            <span id="uploadProgressText" class="text-white fw-semibold">Preparando subida...</span>
                            <span id="uploadProgressPct" class="text-success fw-bold">0%</span>
                        </div>
                        <div class="progress" style="height: 10px;">
                            <div id="uploadProgressBar" class="progress-bar progress-bar-striped progress-bar-animated bg-success" role="progressbar" style="width: 0%"></div>
                        </div>
                        <div id="uploadDetailText" class="text-white-50 mt-1" style="font-size: 0.75rem;"></div>
                    </div>

                    <div class="form-check form-switch mb-4">
                        <input class="form-check-input" type="checkbox" name="es_compartido" id="es_compartido" value="1">
                        <label class="form-check-label text-white-50 small fw-bold" for="es_compartido">Compartir con otros profesores</label>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 rounded-pill py-2.5 fw-bold" id="btn_subir_archivo">
                        <i class="bi bi-cloud-upload me-2"></i> Subir Recursos
                    </button>
                </form>

                <hr class="border-secondary my-4">
                <h5 class="h6 fw-bold text-white mb-3"><i class="bi bi-link-45deg text-info me-1"></i> Agregar Enlace de Video / Web</h5>
                <form action="{{ route('mis_cursos.recursos_drive.guardar', $curso->id_curso_activo) }}" method="POST" onsubmit="return validarUrlRecursoCefi()">
                    @csrf
                    <input type="hidden" name="action" value="agregar_link">
                    <div class="mb-2">
                        <input type="text" name="titulo_link" class="form-control form-control-sm form-control-custom" placeholder="Título (ej: Video Clase Semana 1)" required>
                    </div>
                    <div class="mb-2">
                        <input type="url" id="inputUrlLinkRecurso" name="url_link" class="form-control form-control-sm form-control-custom" placeholder="https://youtu.be/..." required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <select name="categoria" class="form-select form-select-sm form-control-custom">
                                <option value="video_clase">Video de Clase</option>
                                <option value="lectura">Lectura Web</option>
                                <option value="material_apoyo">Material de Apoyo</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <select name="semana" class="form-select form-select-sm form-control-custom">
                                <option value="0">General</option>
                                @for ($sw = 1; $sw <= 16; $sw++)
                                    <option value="{{ $sw }}">Semana {{ $sw }}</option>
                                @endfor
                            </select>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-outline-info btn-sm w-100 rounded-pill fw-bold">
                        <i class="bi bi-plus-circle me-1"></i> Guardar Enlace
                    </button>
                </form>
            </div>
        </div>

        <!-- Listado de Archivos -->
        <div class="col-lg-8">
            <div class="resource-card h-100 p-0 overflow-hidden">
                <div class="p-4 border-bottom border-secondary d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <h4 class="h5 fw-bold text-white mb-0"><i class="bi bi-folder2-open me-2 text-primary"></i> Archivos Vinculados</h4>
                    <div class="d-flex align-items-center gap-2">
                        <select id="filtroSemanaRecursos" class="form-select form-select-sm form-control-custom" style="width: auto;">
                            <option value="all">Todas las semanas</option>
                            <option value="0">General</option>
                            @for ($sw = 1; $sw <= 16; $sw++)
                                <option value="{{ $sw }}">Semana {{ $sw }}</option>
                            @endfor
                        </select>
                        <span class="badge bg-primary rounded-pill px-3">{{ count($recursos) }} Recursos</span>
                    </div>
                </div>
                
                <div class="table-responsive">
                    <table class="table table-custom table-hover align-middle">
                        <thead>
                            <tr>
                                <th class="ps-4" style="width: 55%;">Nombre del Recurso</th>
                                <th style="width: 25%;">Fecha</th>
                                <th class="text-end pe-4" style="width: 20%;">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            @if (count($recursos) > 0)
                                @foreach ($recursos as $r)
                                    @php
                                        $semRec = (int) ($r->semana ?? 0);
                                    @endphp
                                    <tr class="recurso-row-cefi" data-semana="{{ $semRec }}">
                                        <td class="ps-4">
                                            <div class="d-flex align-items-center">
                                                <i class="bi bi-file-earmark-arrow-up text-primary fs-3 me-3"></i>
                                                <div>
                                                    <div class="fw-bold text-white">{{ $r->nombre_archivo }}</div>
                                                    <div class="d-flex gap-2 align-items-center mt-1">
                                                        <small class="text-white-50 x-small">ID Local: {{ substr($r->id_drive, 0, 8) }}</small>
                                                        @php
                                                            $catRec = $r->categoria ?? 'lectura';
                                                            $catLabels = [
                                                                'lectura' => 'Lectura / PDF',
                                                                'video_clase' => 'Video de Clase',
                                                                'guia_estudiante' => 'Guía Estudiante',
                                                                'material_apoyo' => 'Material de Apoyo',
                                                            ];
                                                        @endphp
                                                        <span class="badge bg-info bg-opacity-25 text-info rounded-pill" style="font-size: 0.65rem;">{{ $catLabels[$catRec] ?? 'Lectura / PDF' }}</span>
                                                        <span class="badge bg-light text-dark rounded-pill" style="font-size: 0.65rem;">{{ $semRec > 0 ? "Semana {$semRec}" : 'General' }}</span>
                                                        @if (($r->id_drive ?? '') === 'LINK')
                                                            <span class="badge bg-primary bg-opacity-25 text-primary rounded-pill" style="font-size: 0.65rem;">Enlace Externo</span>
                                                        @endif
                                                        @if ($r->es_compartido)
                                                            <span class="badge bg-success rounded-pill x-small" style="font-size: 0.6rem;"><i class="bi bi-share-fill"></i> Compartido</span>
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="text-white-50 small">
                                            {{ \Carbon\Carbon::parse($r->fecha_subida)->format('d/m/Y g:i a') }}
                                        </td>
                                        <td class="text-end pe-4">
                                            <div class="d-inline-flex gap-1">
                                                <button class="btn btn-action btn-outline-primary" onclick="copyToClipboard('{{ $r->link_publico }}')" title="Copiar Enlace" id="btn_copiar_{{ $r->id }}">
                                                    <i class="bi bi-link-45deg"></i>
                                                </button>
                                                <a href="{{ $r->link_publico }}" target="_blank" class="btn btn-action btn-outline-success" title="Descargar" id="btn_bajar_{{ $r->id }}">
                                                    <i class="bi bi-download"></i>
                                                </a>
                                                <a href="{{ route('mis_cursos.recursos_drive.eliminar', [$curso->id_curso_activo, $r->id]) }}" 
                                                   class="btn btn-action btn-outline-danger" 
                                                   onclick="return confirm('¿Está seguro de eliminar este recurso del curso?')"
                                                   title="Eliminar" id="btn_eliminar_{{ $r->id }}">
                                                    <i class="bi bi-trash"></i>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            @else
                                <tr>
                                    <td colspan="3" class="text-center py-5 text-white-50">
                                        <i class="bi bi-folder-x fs-1 d-block mb-3 opacity-50"></i>
                                        No hay recursos vinculados a este curso todavía.
                                    </td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
    function copyToClipboard(text) {
        navigator.clipboard.writeText(text).then(() => {
            Swal.fire({
                icon: 'success',
                title: 'Enlace copiado',
                text: 'El enlace de descarga se ha copiado al portapapeles.',
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 3000
            });
        });
    }

    document.getElementById('filtroSemanaRecursos')?.addEventListener('change', function() {
        const sem = this.value;
        document.querySelectorAll('.recurso-row-cefi').forEach(row => {
            row.style.display = (sem === 'all' || row.dataset.semana === sem) ? '' : 'none';
        });
    });

    (function() {
        const dz = document.getElementById('dropZoneRecursos');
        const inp = document.getElementById('archivo_drive');
        if (!dz || !inp) return;
        ['dragenter', 'dragover'].forEach(ev => dz.addEventListener(ev, e => {
            e.preventDefault();
            dz.classList.add('border-info');
        }));
        ['dragleave', 'drop'].forEach(ev => dz.addEventListener(ev, e => {
            e.preventDefault();
            dz.classList.remove('border-info');
        }));
        dz.addEventListener('drop', e => {
            if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) {
                const dt = new DataTransfer();
                Array.from(e.dataTransfer.files).forEach(f => dt.items.add(f));
                inp.files = dt.files;
                inp.dispatchEvent(new Event('change'));
            }
        });
    })();

    function validarUrlRecursoCefi() {
        const url = (document.getElementById('inputUrlLinkRecurso')?.value || '').trim();
        if (!/^https?:\/\/.+/i.test(url)) {
            Swal.fire('URL inválida', 'El enlace debe comenzar con https:// o http://', 'warning');
            return false;
        }
        return true;
    }

    let currentMaxMb = {{ $maxMb ?? 20 }};
    function cambiarLimiteMb() {
        Swal.fire({
            title: 'Límite de Subida para este Curso (MB)',
            text: 'Todos los demás cursos mantienen 20 MB por defecto. Defina el límite exclusivo para este curso:',
            input: 'number',
            inputValue: currentMaxMb,
            inputAttributes: {
                min: 1,
                max: 1024,
                step: 1
            },
            showCancelButton: true,
            confirmButtonText: 'Guardar para este Curso',
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#0d6efd'
        }).then((result) => {
            if (result.isConfirmed && result.value) {
                fetch("{{ route('mis_cursos.recursos_drive.limite') }}", {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({
                        id_curso: {{ (int) $curso->id_curso_activo }},
                        max_mb: parseInt(result.value, 10)
                    })
                })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        currentMaxMb = data.max_mb;
                        const lbl = document.getElementById('label_max_mb');
                        if (lbl) lbl.innerText = data.max_mb + 'MB';
                        Swal.fire({
                            icon: 'success',
                            title: 'Parámetro actualizado',
                            text: data.message,
                            toast: true,
                            position: 'top-end',
                            showConfirmButton: false,
                            timer: 2500
                        });
                    } else {
                        Swal.fire('Error', data.message || 'No se pudo actualizar el límite.', 'error');
                    }
                })
                .catch(() => {
                    Swal.fire('Error', 'Error de conexión al guardar el parámetro.', 'error');
                });
            }
        });
    }

    document.getElementById('filtroSemanaRecursos')?.addEventListener('change', function() {
        const sem = this.value;
        document.querySelectorAll('.recurso-row-cefi').forEach(row => {
            row.style.display = (sem === 'all' || row.dataset.semana === sem) ? '' : 'none';
        });
    });

    (function() {
        const dz = document.getElementById('dropZoneRecursos');
        const inp = document.getElementById('archivo_drive');
        if (!dz || !inp) return;
        ['dragenter', 'dragover'].forEach(ev => dz.addEventListener(ev, e => {
            e.preventDefault();
            dz.classList.add('border-info');
        }));
        ['dragleave', 'drop'].forEach(ev => dz.addEventListener(ev, e => {
            e.preventDefault();
            dz.classList.remove('border-info');
        }));
        dz.addEventListener('drop', e => {
            if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) {
                const dt = new DataTransfer();
                Array.from(e.dataTransfer.files).forEach(f => dt.items.add(f));
                inp.files = dt.files;
                inp.dispatchEvent(new Event('change'));
            }
        });
    })();

    function validarUrlRecursoCefi() {
        const url = (document.getElementById('inputUrlLinkRecurso')?.value || '').trim();
        if (!/^https?:\/\/.+/i.test(url)) {
            Swal.fire('URL inválida', 'El enlace debe comenzar con https:// o http://', 'warning');
            return false;
        }
        return true;
    }

    // Subida múltiple con barra de progreso en tiempo real
    const inputArchivos = document.getElementById('archivo_drive');
    const resumenSeleccion = document.getElementById('resumenSeleccion');
    const formSubir = document.getElementById('form_subir_recurso');

    function formatBytes(bytes) {
        if (bytes < 1024) return bytes + ' B';
        if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
        return (bytes / (1024 * 1024)).toFixed(2) + ' MB';
    }

    inputArchivos?.addEventListener('change', function() {
        const files = Array.from(this.files || []);
        if (files.length === 0) {
            resumenSeleccion.classList.add('d-none');
            resumenSeleccion.textContent = '';
            return;
        }
        const totalSize = files.reduce((acc, f) => acc + f.size, 0);
        resumenSeleccion.textContent = `${files.length} archivo(s) seleccionado(s) • Peso total: ${formatBytes(totalSize)}`;
        resumenSeleccion.classList.remove('d-none');
    });

    formSubir?.addEventListener('submit', async function(e) {
        const files = Array.from(inputArchivos?.files || []);
        if (files.length === 0) return;
        e.preventDefault();

        const btnSubmit = document.getElementById('btn_subir_archivo');
        const progressBox = document.getElementById('uploadProgressBox');
        const progressText = document.getElementById('uploadProgressText');
        const progressPct = document.getElementById('uploadProgressPct');
        const progressBar = document.getElementById('uploadProgressBar');
        const detailText = document.getElementById('uploadDetailText');

        btnSubmit.disabled = true;
        progressBox.classList.remove('d-none');

        const totalBytes = files.reduce((acc, f) => acc + Math.max(1, f.size), 0);
        const loadedPerFile = new Array(files.length).fill(0);
        let completados = 0;
        const errores = [];
        const categoria = document.getElementById('selectCategoriaRecurso')?.value || 'lectura';
        const compartido = document.getElementById('es_compartido')?.checked ? '1' : '0';
        const uploadUrl = formSubir.getAttribute('action');

        function updateProgress() {
            const loaded = loadedPerFile.reduce((a, b) => a + b, 0);
            const pct = Math.min(100, Math.round((loaded / totalBytes) * 100));
            progressPct.textContent = pct + '%';
            progressBar.style.width = pct + '%';
            progressText.textContent = `Subiendo ${completados} de ${files.length} archivo(s)...`;
        }

        function uploadSingle(file, idx) {
            return new Promise((resolve) => {
                const fd = new FormData();
                fd.append('_token', '{{ csrf_token() }}');
                fd.append('ajax_upload', '1');
                fd.append('categoria', categoria);
                fd.append('semana', document.getElementById('selectSemanaRecurso')?.value || '0');
                if (compartido === '1') fd.append('es_compartido', '1');
                fd.append('archivo_drive[]', file);

                const xhr = new XMLHttpRequest();
                xhr.open('POST', uploadUrl, true);
                xhr.setRequestHeader('Accept', 'application/json');

                xhr.upload.onprogress = function(ev) {
                    if (ev.lengthComputable) {
                        loadedPerFile[idx] = Math.min(file.size, ev.loaded);
                        updateProgress();
                    }
                };

                xhr.onload = function() {
                    loadedPerFile[idx] = Math.max(1, file.size);
                    completados++;
                    updateProgress();
                    detailText.textContent = `Último procesado: ${file.name}`;
                    try {
                        const json = JSON.parse(xhr.responseText || '{}');
                        if (!json.ok) {
                            errores.push(json.error || `Error en ${file.name}`);
                        }
                    } catch {
                        if (xhr.status >= 400) errores.push(`Error HTTP ${xhr.status} en ${file.name}`);
                    }
                    resolve();
                };

                xhr.onerror = function() {
                    loadedPerFile[idx] = Math.max(1, file.size);
                    completados++;
                    errores.push(`Error de red al subir ${file.name}`);
                    updateProgress();
                    resolve();
                };

                xhr.send(fd);
            });
        }

        let nextIdx = 0;
        const concurrency = Math.min(2, files.length);
        const workers = Array.from({ length: concurrency }, async () => {
            while (nextIdx < files.length) {
                const current = nextIdx++;
                await uploadSingle(files[current], current);
            }
        });

        await Promise.all(workers);

        if (errores.length === 0) {
            Swal.fire({
                icon: 'success',
                title: '¡Subida completada!',
                text: `${files.length} archivo(s) subido(s) correctamente.`,
                confirmButtonColor: '#5fb230'
            }).then(() => window.location.reload());
        } else {
            btnSubmit.disabled = false;
            Swal.fire({
                icon: 'warning',
                title: 'Subida finalizada con observaciones',
                html: errores.join('<br>'),
                confirmButtonColor: '#5fb230'
            }).then(() => window.location.reload());
        }
    });
</script>
@endsection
