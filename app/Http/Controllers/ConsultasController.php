<?php
namespace App\Http\Controllers;

use App\Models\Escuela2;
use App\Models\Escuela;
use App\Models\Entidad;
use App\Models\Alumno;
use Illuminate\Http\Request;

class ConsultasController extends sibenController
{
    /**
     * listaEscuelas
     * muestra la lista de escuelas deacuerdo a la entidad
     */
    
public function listaEscuelas(?Request $request = null)
{
    $request = $request ?? request();

    $ctx = $this->contexto();
    $nivel = $ctx['nivel'] ?? null;
    $modulo = $ctx['modulo'] ?? null;
    $id_renapo = $ctx['id_renapo'] ?? null;

    $dgespe = false;
    $entidades = collect();
    $escuelas = collect();

    $id_entidad = $request->input('id_entidad');

    switch ($nivel) {
        case 1:
        case 5:
            $dgespe = true;

            $entidades = Entidad::where('id', '<', 33)
                ->orderBy('entidad')
                ->pluck('entidad', 'id');

            // Solo aceptar entidades registradas en el catálogo.
            if (!$entidades->has((int) $id_entidad)) {
                $id_entidad = null;
            }

            break;

        case 2:
        case 6:
            $entidad = Entidad::where('id_renapo', $id_renapo)->first();

            if ($entidad) {
                $id_entidad = $entidad->id;
            }

            break;

        case 3:
        case 4:
            return redirect()->route('siben.index');

        default:
            return redirect()->route('siben.index');
    }

    // Consultar escuelas únicamente cuando existe una entidad válida.
    if ($id_entidad !== null) {
        $escuelas = Escuela2::where('id_entidad', $id_entidad)
            ->where('status', 'a')
            ->where('unica', '<', 2)
            ->where('modulo', $modulo)
            ->orderBy('escuela')
            ->get();
    }

    return view('consultas.lista_escuelas', compact(
        'escuelas',
        'dgespe',
        'entidades',
        'id_entidad'
    ));
}



    /**
     * listados
     * Muestra el menú de opciones e informes de la escuela seleccionada
     */
    public function listados($id_escuela = null)
    {
        $ctx = $this->contexto();
        $nivel = (int) ($ctx['nivel'] ?? 0);
        $modulo = $ctx['modulo'] ?? null;

        if ($nivel !== 1) {
            abort(403, 'No tienes permiso para consultar estos informes.');
        }

        $id_escuela = $id_escuela ?? request()->query('id_escuela');

        if (!$id_escuela || !is_numeric($id_escuela)) {
            return redirect()->route('consultas.escuelas');
        }

        $escuela = Escuela2::query()
            ->where('id', (int) $id_escuela)
            ->where('modulo', $modulo)
            ->where('status', 'a')
            ->where('unica', '<', 2)
            ->first();

        if (!$escuela) {
            abort(403, 'La escuela seleccionada no está disponible para tu módulo.');
        }

        if (!Escuela::where('id', $escuela->id)->exists()) {
            abort(403, 'La escuela no existe en el catálogo de escuelas.');
        }

        session(['Usuario.id_escuela' => $escuela->id]);

        $opcionesMenu = [
            1  => ['informes', 'Listado Alumnos', 'listadoAlumnos', 1],
            2  => ['informes', 'Estadística Alumnos', 'estadisticaAlumnos', 1],
            3  => ['informes', 'Listado Docentes', 'listadoDocentes', 1],
            4  => ['informes', 'Estadística Docentes', 'estadisticaDocentes', 1],
            5  => ['informes', 'Listado Personal', 'listadoPersonal', 1],
            6  => ['informes', 'Estadística Personal', 'estadisticaPersonal', 1],
            7  => ['informes', 'Datos Escuela', 'datosEscuela', 1],
            9  => ['informes', 'Lista Alumnos NO CURP', 'listaCurp', 1],
            10 => ['informes', 'Lista Personal NO CURP', 'listaCurpPer', 1],
            11 => ['informes', 'Contrataciones Docente', 'listadoContra', 1],
            12 => ['informes', 'Asignaturas Docente', 'listadoAsignatura', 1],
            13 => ['informes', 'Alumnos No egresados', 'listadoEgresados', 1],
        ];

        $anterior = true;

        return view('consultas.listados', compact(
            'opcionesMenu',
            'anterior',
            'escuela'
        ));
    }
    /**
     * buscaAlumnos
     * Permite la búsqueda de alumnos (exclusivo para nivel 5)
     */
    public function buscaAlumnos(Request $request)
    {
        $ctx = $this->contexto();
        $nivel = $ctx['nivel'] ?? null;

        if ($nivel != 5) {
            return redirect()->route('siben.index');
        }

        $alumnos = [];
        if ($request->isMethod('post') && !empty($request->all())) {
            $curp = $request->input('Alumno.curp');
            $matricula = $request->input('Alumno.matricula');

            $query = Alumno::query();
            
            if (!empty($curp)) {
                $query->where('curp', 'LIKE', "%{$curp}%");
            }
            if (!empty($matricula)) {
                $query->where('numero_identificador', $matricula);
            }

            $alumnos = $query->get();
        }

        return view('consultas.busca_alumnos', compact('alumnos'));
    }
}
