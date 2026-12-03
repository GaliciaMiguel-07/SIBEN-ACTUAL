@extends('layouts.siben.siben')

@section('titulo', 'Bajas Definitivas — SIBEN')

@section('content')

    <div class="contenedor"
        style="flex: 1; padding: 32px 16px; max-width: 1200px; margin: 0 auto; width: 100%; box-sizing: border-box;">

        <div style="margin-bottom: 20px; display: flex; justify-content: flex-start;">
            <a href="{{ $anterior ?? route('alumnos.index') }}" class="boton__secundario"
                style="text-decoration: none; padding: 6px 14px; font-size: 0.9rem; display: inline-block;">
                &larr; Regresar
            </a>
        </div>

        <div style="padding: 24px; background: #fff; border: 1px solid var(--neutro400); border-radius: 4px;">

            <div style="border-bottom: 1px solid var(--neutro400); padding-bottom: 12px; margin-bottom: 20px;">
                <h3 style="font-size: 1.25rem; font-weight: 600; margin: 0; color: var(--neutro800);">
                    Bajas Definitivas
                </h3>
            </div>

            <div style="margin-bottom: 24px; border: 1px solid var(--neutro300); border-radius: 4px; overflow: hidden;">

                <div style="background: var(--principal, #811331); color: #fff; padding: 10px 16px; font-weight: 600;">
                    Filtros de búsqueda
                </div>

                <div
                    style="padding: 16px; display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; background-color: #fff;">

                    <div>
                        <label for="BajaIdEscuela"
                            style="display:block; font-size:0.9rem; color:var(--neutro800); font-weight:600; margin-bottom:6px;">Escuela:</label>
                        <select id="BajaIdEscuela" name="Baja[id_escuela]"
                            style="width:100%; padding:8px 12px; border:1px solid var(--neutro400); border-radius:4px; font-size:0.9rem;">
                            <option value="">Seleccione una escuela</option>
                            @foreach ($escuelas as $id => $nombre)
                                <option value="{{ $id }}">{{ $nombre }}</option>
                            @endforeach
                        </select>
                    </div>

                </div>

            </div>

        </div>
    </div>

@endsection
