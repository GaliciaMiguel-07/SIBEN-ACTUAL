@extends('layouts.siben.siben')

@section('titulo', $title ?? 'Listado de alumnos')

@section('content')
<div class="container-fluid py-3 listado-alumnos">

    <div class="d-flex justify-content-between align-items-center mb-3 no-print">
        <div>
            <h2 class="mb-1">Listado de alumnos</h2>
            <p class="text-muted mb-0">
                Relación de alumnos inscritos en la institución.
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

            <h4 class="fw-bold mb-2">Listado de alumnos</h4>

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

    {{-- Avisos de firmas y pendientes --}}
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

    {{-- Relación de alumnos por licenciatura y especialidad --}}
    @php
        $totalAlumnos = 0;
    @endphp

    @forelse($escuelaLicenciaturas as $programa)

        @php
            $idLicenciatura = data_get($programa, 'id_licenciatura')
                ?? data_get($programa, 'EscuelaLicenciatura.id_licenciatura');

            $idEspecialidad = data_get($programa, 'id_especialidad')
                ?? data_get($programa, 'EscuelaLicenciatura.id_especialidad');

            $nombreLicenciatura = data_get($programa, 'licenciatura.licenciatura')
                ?? data_get($programa, 'Licenciatura.licenciatura')
                ?? ($idLicenciatura == 7 ? 'Especial' : 'Licenciatura');

            $nombreEspecialidad = data_get($programa, 'especialidad.especialidad')
                ?? data_get($programa, 'Especialidad.especialidad')
                ?? ($idEspecialidad == 0 ? 'No aplica' : ($especialidades[$idEspecialidad] ?? 'Sin especialidad'));

            $alumnosPrograma = $programa['Alumno'] ?? [];
            $totalPrograma = count($alumnosPrograma);

            $totalAlumnos += $totalPrograma;
        @endphp

        <div class="card mb-4">
            <div class="card-header">
                <div class="d-flex flex-wrap justify-content-between align-items-center">
                    <div>
                        <h5 class="mb-1 fw-bold">
                            {{ $nombreLicenciatura }}
                        </h5>

                        <span class="text-muted">
                            Especialidad: {{ $nombreEspecialidad }}
                        </span>
                    </div>

                    <span class="badge bg-primary">
                        {{ $totalPrograma }} alumnos
                    </span>
                </div>
            </div>

            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-striped table-hover table-bordered align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="text-center">N.º</th>
                                <th>NID</th>
                                <th>CURP</th>
                                <th>Apellido paterno</th>
                                <th>Apellido materno</th>
                                <th>Nombre</th>
                                <th class="text-center">Semestre</th>
                                <th class="text-center">Modalidad</th>
                            </tr>
                        </thead>

                        <tbody>
                            @forelse($alumnosPrograma as $indice => $alumno)
                                <tr>
                                    <td class="text-center">
                                        {{ $indice + 1 }}
                                    </td>

                                    <td>
                                        {{ $alumno['nid'] ?? '' }}
                                    </td>

                                    <td>
                                        {{ $alumno['curp'] ?? '' }}
                                    </td>

                                    <td>
                                        {{ $alumno['apellido_paterno'] ?? '' }}
                                    </td>

                                    <td>
                                        {{ $alumno['apellido_materno'] ?? '' }}
                                    </td>

                                    <td>
                                        {{ $alumno['nombre'] ?? '' }}
                                    </td>

                                    <td class="text-center">
                                        {{ $alumno['semestre'] ?? '' }}
                                    </td>

                                    <td class="text-center">
                                        @switch($alumno['modalidad'] ?? '')
                                            @case('e')
                                                Escolarizada
                                                @break
                                            @case('m')
                                                Mixta
                                                @break
                                            @default
                                                {{ $alumno['modalidad'] ?? '' }}
                                        @endswitch
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="text-center text-muted py-3">
                                        No hay alumnos registrados en este programa.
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
            No se encontraron alumnos para la captura actual.
        </div>
    @endforelse

    {{-- Total general --}}
    <div class="card mb-4">
        <div class="card-body text-end">
            <h5 class="mb-0">
                Total general de alumnos:
                <span class="badge bg-primary">
                    {{ number_format($totalAlumnos) }}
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
    .listado-alumnos .firma-linea {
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

        .listado-alumnos {
            width: 100% !important;
            max-width: 100% !important;
            padding: 0 !important;
            margin: 0 !important;
        }

        .listado-alumnos .card {
            border: 1px solid #999 !important;
            box-shadow: none !important;
            break-inside: avoid;
        }

        .listado-alumnos .table {
            font-size: 9px;
        }

        .listado-alumnos .table th,
        .listado-alumnos .table td {
            padding: 4px;
        }

        .listado-alumnos .badge {
            border: 1px solid #777;
            color: #000 !important;
            background: transparent !important;
        }

        .listado-alumnos .text-muted {
            color: #555 !important;
        }
    }
</style>
@endsection
