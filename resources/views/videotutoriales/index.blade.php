@extends('layouts.app')

@section('title', 'Inbox BPM - Videotutoriales')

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

        .glass-card {
            background-color: var(--card-dark);
            border: 1px solid var(--border-dark);
            border-radius: 1.5rem;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.25);
            margin-bottom: 2rem;
            overflow: hidden;
        }

        .form-control-custom, .form-select-custom {
            background-color: rgba(15, 23, 42, 0.5);
            border: 2px solid var(--border-dark);
            border-radius: 0.75rem;
            color: #f8fafc;
            padding: 0.6rem 0.9rem;
            transition: all 0.3s;
        }

        .form-control-custom:focus, .form-select-custom:focus {
            background-color: rgba(15, 23, 42, 0.7);
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(95, 178, 48, 0.15);
            color: #f8fafc;
            outline: none;
        }

        .form-label-custom {
            font-weight: 600;
            color: var(--text-light);
            margin-bottom: 0.3rem;
            text-transform: uppercase;
            font-size: 0.75rem;
            letter-spacing: 0.5px;
        }

        /* Filter buttons */
        .filter-btn {
            border-radius: 2rem;
            padding: 0.5rem 1.5rem;
            font-weight: 600;
            transition: all 0.3s;
            border: 1px solid var(--border-dark);
            background-color: transparent;
            color: #94a3b8;
        }
        .filter-btn:hover, .filter-btn.active {
            background-color: var(--primary);
            color: white;
            border-color: var(--primary);
            box-shadow: 0 4px 15px rgba(95, 178, 48, 0.3);
        }

        /* Video Card Grid Item */
        .video-card {
            background: rgba(30, 41, 59, 0.3);
            border: 1px solid var(--border-dark);
            border-radius: 1.25rem;
            transition: all 0.3s;
            position: relative;
        }
        .video-card:hover {
            border-color: var(--primary);
            transform: translateY(-3px);
            box-shadow: 0 15px 30px rgba(0,0,0,0.3);
        }

        .video-thumbnail-wrapper {
            position: relative;
            aspect-ratio: 16 / 9;
            background-color: #000;
            display: flex;
            align-items: center;
            justify-content: center;
            border-top-left-radius: 1.25rem;
            border-top-right-radius: 1.25rem;
            overflow: hidden;
            cursor: pointer;
        }
        .video-play-btn {
            font-size: 3rem;
            color: var(--primary);
            transition: transform 0.2s;
        }
        .video-thumbnail-wrapper:hover .video-play-btn {
            transform: scale(1.15);
        }
    </style>
@endsection

@section('content')
    <div class="container py-5">
        
        <!-- Breadcrumb -->
        <nav aria-label="breadcrumb" class="mb-4">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="{{ route('dashboard') }}" class="text-decoration-none text-white-50"><i class="bi bi-house-door"></i> Inicio</a></li>
                <li class="breadcrumb-item active text-white" aria-current="page">Videotutoriales</li>
            </ol>
        </nav>

        <!-- Header -->
        <div class="page-header d-flex justify-content-between align-items-center flex-wrap g-3">
            <div>
                <h1 class="display-6 fw-bold mb-1">Videotutoriales de Capacitación</h1>
                <p class="text-white-50 mb-0">Suite autoinstruccional para el dominio integral de los hitos y procesos académicos en Inbox.</p>
            </div>
            
            @if ($es_admin)
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-outline-light rounded-pill px-3" data-bs-toggle="modal" data-bs-target="#modalCategorias">
                        <i class="bi bi-tags me-1"></i> Categorías
                    </button>
                    <button type="button" class="btn btn-success rounded-pill px-4" style="background-color: var(--primary); border: none;" onclick="abrirNuevoVideo()">
                        <i class="bi bi-plus-circle me-2"></i> Registrar Video
                    </button>
                </div>
            @endif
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

        <!-- FILTER CATEGORY BAR -->
        <div class="d-flex flex-wrap gap-2 mb-5">
            <button class="filter-btn active" onclick="filterCategory('todos', this)">Todos los Temas</button>
            @foreach ($categorias_map as $slug => $nombreCat)
                <button class="filter-btn" onclick="filterCategory('{{ $slug }}', this)">{{ $nombreCat }}</button>
            @endforeach
        </div>

        <!-- VIDEOS GRID -->
        <div class="row g-4" id="videosContainer">
            @if (count($videos) > 0)
                @foreach ($videos as $v)
                    <div class="col-lg-4 col-md-6 video-item-card" data-category="{{ $v->categoria }}">
                        <div class="card video-card text-white h-100 d-flex flex-column justify-content-between">
                            
                            @if ($es_admin)
                                <div class="position-absolute top-0 end-0 p-2 d-flex gap-1" style="z-index: 10;">
                                    <button class="btn btn-xs btn-outline-light border-0" onclick='editarVideo({{ json_encode($v) }})'><i class="bi bi-pencil-fill"></i></button>
                                    <form action="{{ route('videotutoriales.delete', $v->id) }}" method="POST" onsubmit="return confirm('¿Seguro que desea eliminar este videotutorial?')">
                                        @csrf
                                        <button type="submit" class="btn btn-xs btn-outline-danger border-0"><i class="bi bi-trash3-fill"></i></button>
                                    </form>
                                </div>
                            @endif

                            <div class="video-thumbnail-wrapper" onclick="playVideo({{ json_encode($v->video_url) }}, {{ json_encode($v->titulo) }})">
                                <i class="bi bi-play-circle-fill video-play-btn"></i>
                                <span class="badge bg-dark position-absolute bottom-0 end-0 m-2 rounded-1 small">{{ $v->duracion ?: '0:00' }}</span>
                            </div>

                            <div class="card-body p-4">
                                <div class="d-flex flex-wrap gap-1 mb-2">
                                    <span class="badge bg-secondary bg-opacity-25 text-white-50 x-small text-uppercase">{{ $categorias_map[$v->categoria] ?? $v->categoria }}</span>
                                    @if (!empty($v->visible_estudiantes) || $v->categoria === 'estudiantes-moodle')
                                        <span class="badge bg-info bg-opacity-25 text-info x-small"><i class="bi bi-mortarboard me-1"></i>Moodle Sección 0</span>
                                    @endif
                                </div>
                                <h5 class="fw-bold mb-2 text-white">{{ $v->titulo }}</h5>
                                <p class="text-white-50 small mb-0">{{ $v->descripcion }}</p>
                            </div>
                        </div>
                    </div>
                @endforeach
            @else
                <div class="col-12">
                    <div class="text-center text-white-50 py-5">No hay videotutoriales de capacitación registrados.</div>
                </div>
            @endif
        </div>

    </div>

    <!-- PLAYER MODAL -->
    <div class="modal fade" id="playerModal" tabindex="-1" aria-labelledby="playerModalLabel" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content bg-dark border border-secondary text-white rounded-4">
                <div class="modal-header border-secondary">
                    <h5 class="modal-title" id="playerModalLabel">Reproductor</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close" onclick="stopVideo()"></button>
                </div>
                <div class="modal-body p-0 bg-black">
                    <div class="ratio ratio-16x9">
                        <video id="modalVideoPlayer" controls src=""></video>
                        <iframe id="modalIframePlayer" class="d-none w-100 h-100 border-0" src="" allow="autoplay; fullscreen; encrypted-media" allowfullscreen></iframe>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- VIDEO MANAGEMENT MODAL (ADMIN) -->
    @if ($es_admin)
        <div class="modal fade" id="modalVideo" tabindex="-1" aria-labelledby="modalVideoLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content bg-dark border border-secondary text-white rounded-4">
                    <form action="{{ route('videotutoriales.store') }}" method="POST" id="formVideo">
                        @csrf
                        <input type="hidden" name="_method" id="videoMethod" value="POST">
                        <div class="modal-header border-secondary">
                            <h5 class="modal-title" id="modalVideoLabel">Registrar Videotutorial</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <div class="mb-3">
                                <label class="form-label-custom">Título del Video *</label>
                                <input type="text" name="titulo" id="videoTitulo" class="form-control form-control-custom w-100" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label-custom">Categoría *</label>
                                <select name="categoria" id="videoCategoria" class="form-select form-select-custom w-100" required>
                                    @foreach ($categorias_map as $slug => $nombreCat)
                                        <option value="{{ $slug }}">{{ $nombreCat }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label-custom">URL del Video (MP4 / Google Drive / YouTube / Loom) *</label>
                                <input type="url" name="video_url" id="videoUrl" class="form-control form-control-custom w-100" placeholder="https://drive.google.com/file/d/.../view" required>
                                <small class="text-white-50" style="font-size: 0.72rem;">Si usas Google Drive, asegúrate de que el enlace sea público.</small>
                            </div>
                            <div class="mb-3">
                                <label class="form-label-custom">Duración *</label>
                                <input type="text" name="duracion" id="videoDuracion" class="form-control form-control-custom w-100" placeholder="Ej: 2:30" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label-custom">Descripción Detallada</label>
                                <textarea name="descripcion" id="videoDesc" class="form-control form-control-custom w-100" rows="3"></textarea>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="visible_estudiantes" id="videoVisibleEstudiantes" value="1">
                                <label class="form-check-label small text-white-50" for="videoVisibleEstudiantes">Inyectar como guía rápida de estudiantes en Moodle (Sección 0)</label>
                            </div>
                        </div>
                        <div class="modal-footer border-secondary">
                            <button type="button" class="btn btn-outline-light rounded-pill px-4" data-bs-dismiss="modal">Cancelar</button>
                            <button type="submit" class="btn btn-success rounded-pill px-4" style="background-color: var(--primary); border: none;">Guardar</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- CATEGORIES MANAGEMENT MODAL (ADMIN) -->
        <div class="modal fade" id="modalCategorias" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content bg-dark border border-secondary text-white rounded-4">
                    <div class="modal-header border-secondary">
                        <h5 class="modal-title"><i class="bi bi-tags me-2 text-primary"></i>Gestionar Categorías</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <form action="{{ route('videotutoriales.categorias.store') }}" method="POST" class="d-flex gap-2 mb-4">
                            @csrf
                            <input type="text" name="nombre" class="form-control form-control-custom" placeholder="Nombre de nueva categoría..." required>
                            <button type="submit" class="btn btn-primary rounded-pill px-3 text-nowrap fw-bold">
                                <i class="bi bi-plus-lg me-1"></i>Crear
                            </button>
                        </form>

                        <div class="d-flex flex-column gap-2">
                            @foreach ($categorias as $cat)
                                @php $cntCat = $videos->where('categoria', $cat->slug)->count(); @endphp
                                <div class="d-flex justify-content-between align-items-center p-2 px-3 rounded-3 border border-secondary bg-black bg-opacity-25">
                                    <div>
                                        <span class="fw-semibold text-white">{{ $cat->nombre }}</span>
                                        <span class="badge bg-secondary ms-2">{{ $cntCat }} video(s)</span>
                                    </div>
                                    @if ($cntCat === 0)
                                        <form action="{{ route('videotutoriales.categorias.delete', $cat->id) }}" method="POST" onsubmit="return confirm('¿Eliminar esta categoría?')">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill px-2 py-0">
                                                <i class="bi bi-trash3"></i>
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif
@endsection

@section('scripts')
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        function filterCategory(category, btnEl) {
            $('.filter-btn').removeClass('active');
            if (btnEl) btnEl.classList.add('active');

            if (category === 'todos') {
                $('.video-item-card').removeClass('d-none');
            } else {
                $('.video-item-card').addClass('d-none');
                $(`.video-item-card[data-category="${category}"]`).removeClass('d-none');
            }
        }

        function resolverEmbedUrl(url) {
            if (!url) return null;
            const trimmed = String(url).trim();

            const driveMatch = trimmed.match(/drive\.google\.com\/(?:file\/(?:u\/\d+\/)?d\/|open\?[^#]*?\bid=|uc\?[^#]*?\bid=)([a-zA-Z0-9_-]+)/i);
            if (driveMatch && driveMatch[1]) {
                return `https://drive.google.com/file/d/${driveMatch[1]}/preview`;
            }

            const ytMatch = trimmed.match(/(?:youtube\.com\/(?:watch\?v=|embed\/|shorts\/)|youtu\.be\/)([a-zA-Z0-9_-]{6,})/i);
            if (ytMatch && ytMatch[1]) {
                return `https://www.youtube.com/embed/${ytMatch[1]}?autoplay=1&rel=0`;
            }

            const loomMatch = trimmed.match(/loom\.com\/(?:share|embed)\/([a-zA-Z0-9]+)/i);
            if (loomMatch && loomMatch[1]) {
                return `https://www.loom.com/embed/${loomMatch[1]}`;
            }

            return null;
        }

        function getPlayerModal() {
            return bootstrap.Modal.getOrCreateInstance(document.getElementById('playerModal'));
        }

        function playVideo(url, title) {
            $('#playerModalLabel').text(title);
            const video = document.getElementById('modalVideoPlayer');
            const iframe = document.getElementById('modalIframePlayer');
            const embedUrl = resolverEmbedUrl(url);

            if (embedUrl) {
                video.pause();
                video.src = "";
                video.classList.add('d-none');
                iframe.src = embedUrl;
                iframe.classList.remove('d-none');
                getPlayerModal().show();
            } else {
                iframe.src = "";
                iframe.classList.add('d-none');
                video.classList.remove('d-none');
                video.src = url;
                video.load();
                getPlayerModal().show();
                setTimeout(() => video.play().catch(() => {}), 300);
            }
        }

        function stopVideo() {
            const video = document.getElementById('modalVideoPlayer');
            const iframe = document.getElementById('modalIframePlayer');
            video.pause();
            video.src = "";
            iframe.src = "";
        }

        document.getElementById('playerModal')?.addEventListener('hidden.bs.modal', stopVideo);

        @if ($es_admin)
            function abrirNuevoVideo() {
                $('#formVideo').attr('action', "{{ route('videotutoriales.store') }}");
                $('#modalVideoLabel').text('Registrar Videotutorial');
                $('#videoMethod').val('POST');
                document.getElementById('formVideo').reset();
                $('#videoVisibleEstudiantes').prop('checked', false);
                bootstrap.Modal.getOrCreateInstance(document.getElementById('modalVideo')).show();
            }

            function editarVideo(v) {
                $('#formVideo').attr('action', "{{ route('videotutoriales.update', ':id') }}".replace(':id', v.id));
                $('#modalVideoLabel').text('Editar Videotutorial');
                $('#videoMethod').val('POST');
                $('#videoTitulo').val(v.titulo);
                $('#videoCategoria').val(v.categoria);
                $('#videoUrl').val(v.video_url);
                $('#videoDuracion').val(v.duracion);
                $('#videoDesc').val(v.descripcion);
                $('#videoVisibleEstudiantes').prop('checked', !!(v.visible_estudiantes == 1 || v.categoria === 'estudiantes-moodle'));

                bootstrap.Modal.getOrCreateInstance(document.getElementById('modalVideo')).show();
            }
        @endif
    </script>
@endsection
