@extends('layouts.siben.siben')

@section('titulo', 'Listados e Informes')

@section('content')
<div class="contenedor" style="flex: 1; padding: 32px 16px; max-width: 1000px; margin: 0 auto; width: 100%; box-sizing: border-box;">

    <div class="buscar01" style="margin-bottom: 24px;">

        <div style="border-bottom: 1px solid var(--neutro400); padding-bottom: 12px; margin-bottom: 20px;">
            <h2 class="patria" style="font-size: 1.8rem; margin: 0; color: var(--neutro900);">
                Listados e Informes
            </h2>

            <p style="margin: 8px 0 0; color: var(--neutro600);">
                Consulta los listados oficiales y la información registrada de la escuela seleccionada.
            </p>
        </div>

        <div style="padding: 16px; margin-bottom: 24px; background: var(--neutro100); border: 1px solid var(--neutro300); border-radius: 6px;">
            <div style="font-weight: 600; color: var(--neutro800); margin-bottom: 6px;">
                Escuela seleccionada
            </div>

            <div style="color: var(--neutro900); font-size: 1.05rem;">
                {{ $escuela->escuela ?? 'Escuela sin nombre registrado' }}
            </div>

            <div style="color: var(--neutro600); margin-top: 5px;">
                Clave:
                {{ $escuela->clave_escuela ?? $escuela->clave_institucion ?? 'No disponible' }}
            </div>
        </div>

        @php
            $rutas = [
                'listadoAlumnos' => 'informes.listado_alumnos',
                'estadisticaAlumnos' => 'informes.estadistica_alumnos',
                'listadoDocentes' => 'informes.listado_docentes',
                'estadisticaDocentes' => 'informes.estadistica_docentes',
                'listadoPersonal' => 'informes.listado_personal',
                'estadisticaPersonal' => 'informes.estadistica_personal',
                'datosEscuela' => 'informes.datos_escuela',
                'listaCurp' => 'informes.lista_curp',
                'listaCurpPer' => 'informes.lista_curp_personal',
                'listadoContra' => 'informes.listado_contra',
                'listadoAsignatura' => 'informes.listado_asignatura',
                'listadoEgresados' => 'informes.listado_egresados',
            ];
        @endphp

        <h3 style="font-size: 1.15rem; color: var(--neutro800); margin-bottom: 12px;">
            Informes disponibles
        </h3>

        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; text-align: left;">
                <thead>
                    <tr style="border-bottom: 2px solid var(--neutro400);">
                        <th style="padding: 12px 16px;">Opción</th>
                        <th style="padding: 12px 16px; text-align: center; width: 160px;">
                            Acceso
                        </th>
                    </tr>
                </thead>

                <tbody>
                    @foreach ($opcionesMenu as $opcion)
                        @php
                            $accion = $opcion[2] ?? '';
                            $nombreRuta = $rutas[$accion] ?? null;
                            $disponible = $nombreRuta
                                && \Illuminate\Support\Facades\Route::has($nombreRuta);
                        @endphp

                        <tr style="border-bottom: 1px solid var(--neutro300);">
                            <td style="padding: 14px 16px;">
                                {{ $opcion[1] ?? '' }}
                            </td>

                            <td style="padding: 14px 16px; text-align: center;">
                                @if ($disponible)
                                    <a href="{{ route($nombreRuta) }}"
                                       class="boton__primario"
                                       style="padding: 6px 16px; font-size: .9rem; text-decoration: none; display: inline-block;">
                                        Acceder
                                    </a>
                                @else
                                    <span class="text-muted">
                                        No disponible
                                    </span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

    </div>

    <div style="text-align: center; margin-top: 20px;">
        <a href="{{ route('consultas.escuelas') }}"
           class="boton__secundario"
           style="text-decoration: none; padding: 8px 18px; display: inline-block;">
            Regresar a selección de escuelas
        </a>
    </div>

</div>
@endsection