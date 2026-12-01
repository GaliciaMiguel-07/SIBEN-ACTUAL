@extends('layouts.siben.siben')

@section('titulo', 'Informes de escuelas')

@section('content')
<div class="contenedor" style="flex: 1; padding: 32px 16px; max-width: 1100px; margin: 0 auto; width: 100%; box-sizing: border-box;">

    <div class="buscar01">

        <div style="border-bottom: 1px solid var(--neutro400); padding-bottom: 12px; margin-bottom: 24px;">
            <h2 class="patria" style="font-size: 1.8rem; margin: 0; color: var(--neutro900);">
                Informes de escuelas
            </h2>
            <p style="margin: 8px 0 0; color: var(--neutro600);">
                Selecciona una entidad y posteriormente la escuela cuyos informes deseas consultar.
            </p>
        </div>

        @if ($dgespe)
            <form method="GET" action="{{ route('consultas.escuelas') }}" style="margin-bottom: 28px;">
                <div style="display: flex; flex-wrap: wrap; align-items: end; gap: 12px;">

                    <div style="flex: 1; min-width: 240px;">
                        <label for="id_entidad" style="display: block; margin-bottom: 8px; font-weight: 600;">
                            Entidad federativa
                        </label>

                        <select
                            name="id_entidad"
                            id="id_entidad"
                            class="form-control"
                            style="width: 100%; padding: 10px;"
                            required
                        >
                            <option value="">Selecciona una entidad</option>

                            @foreach ($entidades as $id => $nombre)
                                <option value="{{ $id }}"
                                    {{ (string) $id_entidad === (string) $id ? 'selected' : '' }}>
                                    {{ $nombre }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <button type="submit" class="boton__primario"
                        style="padding: 10px 22px; border: none; cursor: pointer;">
                        Consultar escuelas
                    </button>
                </div>
            </form>
        @endif

        @if ($id_entidad !== null)
            <div style="margin-bottom: 16px;">
                <h3 style="font-size: 1.15rem; color: var(--neutro800);">
                    Escuelas disponibles
                </h3>
            </div>

            @if ($escuelas->isNotEmpty())
                <div style="overflow-x: auto;">
                    <table style="width: 100%; border-collapse: collapse; text-align: left;">
                        <thead>
                            <tr style="border-bottom: 2px solid var(--neutro400);">
                                <th style="padding: 12px;">Escuela</th>
                                <th style="padding: 12px;">Clave</th>
                                
                                <th style="padding: 12px; text-align: center;">Acceso</th>
                            </tr>
                        </thead>

                        <tbody>
                            @foreach ($escuelas as $escuela)
                                <tr style="border-bottom: 1px solid var(--neutro300);">
                                    <td style="padding: 12px;">
                                        {{ $escuela->escuela }}
                                    </td>

                                    <td style="padding: 12px;">
                                        {{ $escuela->escuela_key }}
                                    </td>

                                    <td style="padding: 12px; text-align: center;">
                                        <a
                                            href="{{ route('consultas.listados', ['id_escuela' => $escuela->id]) }}"
                                            class="boton__primario"
                                            style="padding: 6px 16px; font-size: .9rem; text-decoration: none; display: inline-block;"
                                        >
                                            Seleccionar
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p style="padding: 18px; text-align: center; color: var(--neutro600);">
                    No se encontraron escuelas activas para la entidad y módulo seleccionados.
                </p>
            @endif
        @else
            <p style="padding: 18px; text-align: center; color: var(--neutro600);">
                Selecciona una entidad para consultar sus escuelas.
            </p>
        @endif

    </div>

    <div style="text-align: center; margin-top: 24px;">
        <a href="{{ route('siben.index') }}"
           class="boton__secundario"
           style="text-decoration: none; padding: 8px 18px; display: inline-block;">
            Regresar
        </a>
    </div>

</div>
@endsection
