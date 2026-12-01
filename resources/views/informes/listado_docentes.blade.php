@extends('layouts.siben.siben')

@section('titulo', $title ?? 'Listado de docentes')

@section('content')
<div class="container-fluid py-3 listado-docentes">

    <div class="d-flex justify-content-between align-items-center mb-3 no-print">
        <div>
            <h2 class="mb-1">Listado de docentes</h2>
            <p class="text-muted mb-0">
                Relación de docentes y asignaturas curriculares de la institución.
            </p>
        </div>

        <button type="button" class="btn btn-primary" onclick="window.print()">
            <i class="bi bi-printer"></i> Imprimir listado
        </button>
    </div>

    {{-- Encabezado institucional --}}
    <div class="card mb-3">
        <div class="card-body text-center">
            <h5 class="text-uppercase fw-bold mb-1">
                Sistema de Información Básica de la Educación Normal
            </h5>

            <h4 class="fw-bold mb-2">Listado de docentes</h4>

            <h5 class="mb-1">
                {{ $escuela->escuela ?? 'Institución educativa' }}
            </h5>

            <p class="mb-0 text-muted">
                {{ $escuela->escuela_key ?? '' }}
            </p>

            @if(!empty($escuela->clave_escuela))
                <p class="mb-0">
                    Clave de centro de trabajo:
                    <strong>{{ $escuela->clave_escuela }}</strong>
                </p>
            @endif

            @if(!empty($escuela->entidad->entidad))
                <p class="mb-0">
                    Entidad: {{ $escuela->entidad->entidad }}
                </p>
            @endif
        </div>
    </div>

    {{-- Información de captura --}}
    <div class="card mb-3">
        <div class="card-header fw-bold">
            Información del listado
        </div>

        <div class="card-body">
            <div class="row">
                <div class="col-md-4 mb-2">
                    <strong>Captura:</strong>
                    {{ $captura ?? 'No disponible' }}
                </div>

                <div class="col-md-4 mb-2">
                    <strong>Fecha de oficialización:</strong>
                    {{ $oficializar_fecha ?? 'No disponible' }}
                </div>

                <div class="col-md-4 mb-2">
                    <strong>Estado:</strong>

                    @if($oficializar)
                        <span class="badge bg-success">Oficializado</span>
                    @else
                        <span class="badge bg-secondary">No oficializado</span>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Avisos de firmas pendientes --}}
    @if(isset($firmas) && !$firmas)
        <div class="alert alert-warning">
            <strong>Pendientes de inscripción:</strong>
            {{ $mensaje_firmas ?? 'Existen alumnos pendientes de revisión.' }}
        </div>
    @endif

    @if(isset($firmas2) && !$firmas2)
        <div class="alert alert-warning">
            <strong>Pendientes de egreso:</strong>
            {{ $mensaje_firmas2 ?? 'Existen alumnos pendientes de revisión de egreso.' }}
        </div>
    @endif

    {{-- Docentes agrupados por licenciatura --}}
    @php
        $totalDocentes = 0;
    @endphp

    @forelse($escuelaLicenciaturas as $programa)

        @php
            $idLicenciatura = data_get($programa, 'id_licenciatura')
                ?? data_get($programa, 'EscuelaLicenciatura.id_licenciatura');

            $nombreLicenciatura = data_get($programa, 'licenciatura.licenciatura')
                ?? data_get($programa, 'Licenciatura.licenciatura')
                ?? 'Licenciatura sin nombre';

            $docentesPrograma = $programa['Docente'] ?? [];
            $totalPrograma = count($docentesPrograma);

            $totalDocentes += $totalPrograma;
        @endphp

        <div class="card mb-4">
            <div class="card-header">
                <div class="d-flex flex-wrap justify-content-between align-items-center">
                    <h5 class="mb-1 fw-bold">
                        {{ $nombreLicenciatura }}
                    </h5>

                    <span class="badge bg-primary">
                        {{ $totalPrograma }} registros
                    </span>
                </div>
            </div>

            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-striped table-hover table-bordered align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="text-center">N.º</th>
                                <th>CURP</th>
                                <th>Apellido paterno</th>
                                <th>Apellido materno</th>
                                <th>Nombre</th>
                                <th>Género</th>
                                <th>Asignatura curricular</th>
                            </tr>
                        </thead>

                        <tbody>
                            @forelse($docentesPrograma as $indice => $docente)
                                <tr>
                                    <td class="text-center">
                                        {{ $indice + 1 }}
                                    </td>

                                    <td>{{ $docente['curp'] ?? '' }}</td>

                                    <td>{{ $docente['apellido_paterno'] ?? '' }}</td>

                                    <td>{{ $docente['apellido_materno'] ?? '' }}</td>

                                    <td>{{ $docente['nombre'] ?? '' }}</td>

                                    <td class="text-center">
                                        {{ $docente['genero'] ?? '' }}
                                    </td>

                                    <td>
                                        {{ $docente['curricular'] ?? 'Sin asignatura registrada' }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-3">
                                        No hay docentes registrados en esta licenciatura.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    @empty
        <div class="alert alert-info">
            No se encontraron licenciaturas o docentes registrados para esta escuela.
        </div>
    @endforelse

    {{-- Total general --}}
    <div class="card mb-4">
        <div class="card-body text-end">
            <h5 class="mb-0">
                Total de registros de docentes:
                <span class="badge bg-primary">
                    {{ number_format($totalDocentes) }}
                </span>
            </h5>
        </div>
    </div>

    {{-- Responsables --}}
    <div class="card mb-4">
        <div class="card-header fw-bold">
            Responsables de la información
        </div>

        <div class="card-body">
            <div class="row text-center">

                <div class="col-md-4 mb-4">
                    <div class="firma-linea"></div>
                    <strong>{{ $enlace ?? 'No registrado' }}</strong>
                    <p class="text-muted mb-0">Enlace estatal</p>
                </div>

                <div class="col-md-4 mb-4">
                    <div class="firma-linea"></div>
                    <strong>{{ $supervisor ?? 'No registrado' }}</strong>
                    <p class="text-muted mb-0">Supervisor</p>
                </div>

                <div class="col-md-4 mb-4">
                    <div class="firma-linea"></div>
                    <strong>{{ $capturista ?? 'No registrado' }}</strong>
                    <p class="text-muted mb-0">Capturista</p>
                </div>

            </div>
        </div>
    </div>

    <div class="text-end text-muted small mb-3">
        Documento generado por el Sistema de Información Básica de la Educación Normal.
    </div>

</div>

<style>
    .listado-docentes .firma-linea {
        border-top: 1px solid #333;
        margin: 45px 15px 8px;
    }

    @media print {
        @page {
            size: landscape;
            margin: 12mm;
        }

        body {
            background: #fff !important;
        }

        .no-print,
        nav,
        footer,
        .sidebar,
        .navbar {
            display: none !important;
        }

        .listado-docentes {
            width: 100% !important;
            max-width: 100% !important;
            padding: 0 !important;
            margin: 0 !important;
        }

        .listado-docentes .card {
            border: 1px solid #999 !important;
            box-shadow: none !important;
            break-inside: avoid;
        }

        .listado-docentes .table {
            font-size: 9px;
        }

        .listado-docentes .table th,
        .listado-docentes .table td {
            padding: 4px;
        }

        .listado-docentes .badge {
            border: 1px solid #777;
            color: #000 !important;
            background: transparent !important;
        }

        .listado-docentes .text-muted {
            color: #555 !important;
        }
    }
</style>
@endsection