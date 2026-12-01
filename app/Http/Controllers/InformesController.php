<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\Escuela;
use App\Models\Escuela2;
use App\Models\EscuelaStatus;
use App\Models\EscuelaLicenciatura;
use App\Models\Historia;
use App\Models\Alumno;
use App\Models\AlumnoC;
use App\Models\Personal;
use App\Models\PersonalC;
use App\Models\Usuario;
use App\Models\Licenciatura;
use App\Models\Especialidad;
use App\Models\Entidad;
use App\Models\Municipio;
use App\Models\Localidad;
use App\Models\DomicilioEscuela;
use App\Models\Construccion;
use App\Models\SeguridadSocial;
use App\Models\Directorio;
use App\Models\Disfuncion;
use App\Models\ListaBeca;
use App\Models\RegistroEgresados;
use App\Models\Funcion;
use App\Models\EducacionAdicional;

class InformesController extends sibenController
{

        /**
     * Completa el contexto del administrador con la escuela seleccionada.
     */
    protected function contexto(): array
    {
        $ctx = parent::contexto();

        // Los demás niveles conservan su contexto original.
        if ((int) ($ctx['nivel'] ?? 0) !== 1) {
            return $ctx;
        }

        $idEscuela = session('Usuario.id_escuela');

        if (!$idEscuela || !is_numeric($idEscuela)) {
            $ctx['id_escuela'] = null;
            $ctx['id_entidad'] = null;
            $ctx['escuela'] = null;

            return $ctx;
        }

        // Volvemos a validar la escuela y el módulo del administrador.
        $escuela = Escuela2::query()
            ->where('id', (int) $idEscuela)
            ->where('modulo', $ctx['modulo'] ?? null)
            ->where('status', 'a')
            ->where('unica', '<', 2)
            ->first(['id', 'id_entidad', 'escuela']);

        if (!$escuela) {
            session()->forget('Usuario.id_escuela');

            $ctx['id_escuela'] = null;
            $ctx['id_entidad'] = null;
            $ctx['escuela'] = null;

            return $ctx;
        }

        $ctx['id_escuela'] = $escuela->id;
        $ctx['id_entidad'] = $escuela->id_entidad;
        $ctx['escuela'] = $escuela->escuela;

        return $ctx;
    }
    
    /**
     * Obtiene la verificación de firmas pendientes.
     */
    protected function obtenerStatusFirmas(mixed $id_escuela, mixed $captura_actual): array
    {
        $cuenta = Historia::where('id_escuela', $id_escuela)
            ->where('captura', $captura_actual)
            ->where('status', 'x')
            ->where('modalidad', 'e')
            ->count();

        $firmas = $cuenta <= 0;
        $mensaje_firmas = $cuenta > 0
            ? "Hay pendientes {$cuenta} alumnos en status X (No Inscritos)"
            : '';

        $cuenta2 = RegistroEgresados::where('id_escuela', $id_escuela)
            ->where('status', 'x')
            ->count();

        $firmas2 = $cuenta2 <= 0;
        $mensaje_firmas2 = $cuenta2 > 0
            ? "Hay pendientes {$cuenta2} alumnos en status X (No Egresados)"
            : '';

        return compact('firmas', 'mensaje_firmas', 'firmas2', 'mensaje_firmas2');
    }

    /**
     * listadoAlumnos
     */
    public function listadoAlumnos()
    {
        $ctx = $this->contexto();

        $nivel = (int) ($ctx['nivel'] ?? 0);
        $id_escuela = $ctx['id_escuela'] ?? null;
        $id_entidad = $ctx['id_entidad'] ?? null;
        $modulo = $ctx['modulo'] ?? null;

        if (!$id_escuela) {
            abort(403, 'No hay una escuela seleccionada para generar el reporte.');
        }

        if (!in_array($nivel, [1, 2, 3, 4, 6], true)) {
            abort(403, 'No tienes permiso para consultar este listado.');
        }

        $escuela = Escuela::with('entidad')
            ->where('id', $id_escuela)
            ->select('id', 'escuela_key', 'escuela', 'clave_escuela', 'id_entidad')
            ->firstOrFail();

        if (
            in_array($nivel, [2, 6], true) &&
            (string) $escuela->id_entidad !== (string) $id_entidad
        ) {
            abort(403, 'La escuela no pertenece a tu entidad.');
        }

        $status = EscuelaStatus::where('id_escuela', $id_escuela)
            ->where('modulo', $modulo)
            ->first();

        // El ciclo escolar y el indicador de apertura son datos distintos.
        $captura = $this->captura_actual;
        $capturaAbierta = $status->captura ?? null;
        $oficializar = $status->oficializar ?? null;
        $oficializar_fecha = $status->oficializar_fecha ?? null;

        $id_renapo = $escuela->entidad->id_renapo ?? '';

        $encargadosOriginales = $this->obtenerEncargados(
            $id_escuela,
            $modulo,
            $id_renapo
        );

        $encargados = [
            'capturista' => '',
            'supervisor' => '',
            'enlace' => '',
        ];

        if (is_array($encargadosOriginales)) {
            $encargados['capturista'] = $encargadosOriginales['capturista']
                ?? $encargadosOriginales[4]
                ?? '';
            $encargados['supervisor'] = $encargadosOriginales['supervisor']
                ?? $encargadosOriginales[3]
                ?? '';
            $encargados['enlace'] = $encargadosOriginales['enlace']
                ?? $encargadosOriginales[2]
                ?? '';
        }

        $escuelaLicenciaturas = EscuelaLicenciatura::with([
            'licenciatura',
            'especialidad',
        ])
            ->where('id_escuela', $id_escuela)
            ->select('id_licenciatura', 'id_especialidad')
            ->groupBy('id_licenciatura', 'id_especialidad')
            ->get()
            ->toArray();

        $escuelaLicenciaturas[] = [
            'id_licenciatura' => 7,
            'id_especialidad' => 0,
            'licenciatura' => ['licenciatura' => 'Especial'],
            'especialidad' => ['especialidad' => 'n/a'],
        ];

        foreach ($escuelaLicenciaturas as $i => $escuelaLicenciatura) {
            $id_lic = $escuelaLicenciatura['id_licenciatura'] ?? null;
            $id_esp = $escuelaLicenciatura['id_especialidad'] ?? null;

            $alumnos = Historia::where('id_escuela', $id_escuela)
                ->where('status', 'i')
                ->where('id_licenciatura', $id_lic)
                ->where('id_especialidad', $id_esp)
                ->where('captura', $captura)
                ->orderBy('semestre')
                ->orderBy('grupo')
                ->orderBy('apellido_paterno')
                ->orderBy('apellido_materno')
                ->orderBy('nombre')
                ->select(
                    'id',
                    'nid',
                    'apellido_paterno',
                    'apellido_materno',
                    'nombre',
                    'curp',
                    'id_escuela',
                    'id_licenciatura',
                    'id_especialidad',
                    'semestre',
                    'grupo',
                    'genero',
                    'modalidad',
                    'status'
                )
                ->get()
                ->toArray();

            if (empty($alumnos)) {
                unset($escuelaLicenciaturas[$i]);
            } else {
                $escuelaLicenciaturas[$i]['Alumno'] = $alumnos;
            }
        }

        $escuelaLicenciaturas = array_values($escuelaLicenciaturas);

        // A4 horizontal ofrece espacio suficiente para las ocho columnas.
        $pdf = new \TCPDF('L', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('SIBEN');
        $pdf->SetAuthor('SIBEN');
        $pdf->SetTitle('Listado de Alumnos');
        $pdf->SetSubject('Listado oficial de alumnos');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(true);
        $pdf->SetMargins(8, 10, 8);
        $pdf->SetFooterMargin(8);
        $pdf->SetAutoPageBreak(true, 15);
        $pdf->SetFont('helvetica', '', 7);
        $pdf->AddPage();

        $escapar = function ($valor) {
            return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
        };

        $nombreEscuela = $escapar($escuela->escuela);
        $claveEscuela = $escapar($escuela->clave_escuela);
        $entidad = $escapar($escuela->entidad->entidad ?? '');

        $html = '
        <h2 style="text-align:center;">Secretaría de Educación Pública</h2>
        <h3 style="text-align:center;">
            Subsecretaría de Educación Superior<br>
            Dirección General de Educación Superior para el Magisterio
        </h3>
        <h3 style="text-align:center;">
            Sistema de Información Básica de la Educación Normal
        </h3>
        <h3 style="text-align:center;">Listado General de Alumnos</h3>
        <br>
        <table cellpadding="2" width="100%">
            <tr>
                <td width="50%"><b>Fecha:</b> ' . date('d/m/Y') . '</td>
                <td width="50%"><b>Hora:</b> ' . date('H:i') . '</td>
            </tr>
            <tr><td colspan="2"><b>Estado:</b> ' . $entidad . '</td></tr>
            <tr><td colspan="2"><b>Clave del Centro de Trabajo:</b> ' . $claveEscuela . '</td></tr>
            <tr><td colspan="2"><b>Nombre de la Escuela:</b> ' . $nombreEscuela . '</td></tr>
        </table>
        <br>';

        foreach ($escuelaLicenciaturas as $programa) {
            $licenciatura = $programa['licenciatura']['licenciatura']
                ?? $programa['Licenciatura']['licenciatura']
                ?? 'Sin nombre';
            $especialidad = $programa['especialidad']['especialidad']
                ?? $programa['Especialidad']['especialidad']
                ?? '';
            $alumnos = $programa['Alumno'] ?? [];

            $hombres = 0;
            $mujeres = 0;
            $totalAlumnos = count($alumnos);

            $html .= '
            <table cellpadding="2" width="100%">
                <tr>
                    <td align="center"><b>' . $escapar(mb_strtoupper($licenciatura)) . '</b></td>
                </tr>';

            if ($especialidad !== '' && $especialidad !== 'n/a') {
                $html .= '
                <tr><td align="center"><b>Especialidad: '
                    . $escapar($especialidad) . '</b></td></tr>';
            }

            $html .= '
            </table>
            <table border="1" cellpadding="2" cellspacing="0" width="100%">
                <thead>
                    <tr style="background-color:#e9ecef;">
                        <th width="4%" align="center"><b>No.</b></th>
                        <th width="9%" align="center"><b>NID</b></th>
                        <th width="17%" align="center"><b>CURP</b></th>
                        <th width="15%" align="center"><b>AP. PATERNO</b></th>
                        <th width="15%" align="center"><b>AP. MATERNO</b></th>
                        <th width="22%" align="center"><b>NOMBRE</b></th>
                        <th width="9%" align="center"><b>SEM.</b></th>
                        <th width="9%" align="center"><b>GRUPO</b></th>
                    </tr>
                </thead>
                <tbody>';

            $numero = 1;
            foreach ($alumnos as $alumno) {
                $genero = strtolower((string) ($alumno['genero'] ?? ''));
                if ($genero === 'h') {
                    $hombres++;
                } elseif ($genero === 'm') {
                    $mujeres++;
                }

                $html .= '
                    <tr>
                        <td width="4%" align="center">' . $numero++ . '</td>
                        <td width="9%" align="center">' . $escapar($alumno['nid'] ?? '') . '</td>
                        <td width="17%" align="center">' . $escapar($alumno['curp'] ?? '') . '</td>
                        <td width="15%">' . $escapar($alumno['apellido_paterno'] ?? '') . '</td>
                        <td width="15%">' . $escapar($alumno['apellido_materno'] ?? '') . '</td>
                        <td width="22%">' . $escapar($alumno['nombre'] ?? '') . '</td>
                        <td width="9%" align="center">' . $escapar($alumno['semestre'] ?? '') . '</td>
                        <td width="9%" align="center">' . $escapar($alumno['grupo'] ?? '') . '</td>
                    </tr>';
            }

            $html .= '
                </tbody>
            </table>
            <br>
            <table border="1" cellpadding="3" cellspacing="0" width="100%">
                <tr style="background-color:#e9ecef;">
                    <th width="33.33%" align="center"><b>Hombres</b></th>
                    <th width="33.33%" align="center"><b>Mujeres</b></th>
                    <th width="33.34%" align="center"><b>Total de Alumnos</b></th>
                </tr>
                <tr>
                    <td align="center">' . $hombres . '</td>
                    <td align="center">' . $mujeres . '</td>
                    <td align="center">' . $totalAlumnos . '</td>
                </tr>
            </table>
            <br>';
        }

        if (empty($escuelaLicenciaturas)) {
            $html .= '
            <p align="center">No se encontraron alumnos inscritos para la captura actual.</p>';
        }

        if ($capturaAbierta) {
            $html .= '
            <p style="text-align:center;color:red;">
                <b>Este informe no será admitido hasta que finalice la captura.</b>
            </p>';
        }

        $html .= '
        <br>
        <table cellpadding="3" width="100%">
            <tr><td><b>CAPTURÓ:</b> ' . $escapar($encargados['capturista']) . '</td></tr>
            <tr><td><b>SUPERVISÓ:</b> ' . $escapar($encargados['supervisor']) . '</td></tr>
            <tr><td><b>ENLACE DE LA AUTORIDAD EDUCATIVA ESTATAL:</b> '
                . $escapar($encargados['enlace']) . '</td></tr>
        </table>';

        if ($oficializar) {
            $fechaOficializacion = $oficializar_fecha
                ? date('d/m/Y', strtotime($oficializar_fecha))
                : '';
            $html .= '
            <br>
            <p style="text-align:center;">
                Este informe fue oficializado por el supervisor de la escuela
                el día: ' . $escapar($fechaOficializacion) . '
            </p>';
        }

        $pdf->writeHTML($html, true, false, true, false, '');

        $nombreArchivo = 'Listado_alumnos_' .
            preg_replace('/[^A-Za-z0-9_-]/', '_', $escuela->clave_escuela) .
            '.pdf';

        return response($pdf->Output($nombreArchivo, 'S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $nombreArchivo . '"',
        ]);
    }

    /**
     * listadoDocentes
     */
    

public function listadoDocentes()
{
    $ctx = $this->contexto();
    $this->validarAccesoInformeEscuela($ctx);

    $id_escuela = $ctx['id_escuela'] ?? null;
    $modulo = $ctx['modulo'] ?? null;

    $escuela = Escuela::with('entidad')
        ->where('id', $id_escuela)
        ->select('id', 'escuela_key', 'escuela', 'clave_escuela', 'id_entidad')
        ->firstOrFail();

    $status = EscuelaStatus::where('id_escuela', $id_escuela)
        ->where('modulo', $modulo)
        ->first();

    $captura = $status->captura ?? null;
    $oficializar = $status->oficializar ?? null;
    $oficializar_fecha = $status->oficializar_fecha ?? null;

    $id_renapo = $escuela->entidad->id_renapo ?? '';

    $encargados = $this->obtenerEncargados(
        $id_escuela,
        $modulo,
        $id_renapo
    );

    $escuelaLicenciaturas = EscuelaLicenciatura::with([
        'licenciatura',
        'especialidad',
    ])
        ->where('id_escuela', $id_escuela)
        ->select('id_licenciatura')
        ->groupBy('id_licenciatura')
        ->get();

    // Obtener docentes activos de cada licenciatura.
    foreach ($escuelaLicenciaturas as $licenciatura) {
        $id_lic = $licenciatura->id_licenciatura;

        $docentes = DB::select("
            SELECT
                Personal.id,
                Personal.nombre,
                Personal.apellido_paterno,
                Personal.apellido_materno,
                Personal.curp,
                Personal.genero,
                Personal.id_escuela,
                Personal.id_funcion,
                Personal.status,
                Docente.id AS docente_id,
                Docente.id_personal,
                AsignaturaDocente.id AS asignatura_docente_id,
                AsignaturaDocente.id_docente,
                AsignaturaDocente.id_asignatura,
                Asignatura.curricular
            FROM personal2 AS Personal
            JOIN docentes AS Docente
                ON Docente.id_personal = Personal.id
            JOIN asignaturas_docentes AS AsignaturaDocente
                ON AsignaturaDocente.id_docente = Docente.id_personal
            JOIN cat_asignaturas AS Asignatura
                ON AsignaturaDocente.id_asignatura = Asignatura.id
            WHERE Personal.id_escuela = ?
                AND AsignaturaDocente.id_licenciatura = ?
                AND Personal.status = 'a'
            ORDER BY Personal.curp ASC, Asignatura.curricular DESC
        ", [$id_escuela, $id_lic]);

        $licenciatura->docentes = $docentes;
    }

    // Configuración del PDF.
    $pdf = new \TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);

    $pdf->SetCreator('SIBEN');
    $pdf->SetAuthor('SIBEN');
    $pdf->SetTitle('Listado Docentes');
    $pdf->SetSubject('Listado General de Docentes');

    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(true);

    $pdf->SetMargins(10, 10, 10);
    $pdf->SetFooterMargin(8);
    $pdf->SetAutoPageBreak(true, 15);
    $pdf->SetFont('helvetica', '', 8);
    $pdf->setCellHeightRatio(1.15);

    $escapar = function ($valor) {
        return htmlspecialchars(
            (string) ($valor ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    };

    $nombreEscuela = $escapar($escuela->escuela);
    $claveEscuela = $escapar($escuela->clave_escuela);
    $entidad = $escapar($escuela->entidad->entidad ?? '');

    // Los avisos utilizan la captura actual del sistema.
    $firmasData = $this->obtenerStatusFirmas(
        $id_escuela,
        $this->captura_actual
    );

    $capturaAbierta = !empty($captura);

    // Anchos de las seis columnas.
    $anchos = [
        5,
        10,
        24,
        40,
        13,
        8,
    ];

    // Ancho útil de la página A4:
    // 210 mm menos 10 mm de cada margen.
    $anchoPagina = 190;

    // Encabezado independiente para imprimirlo manualmente.
    // No utilizamos thead para evitar la repetición automática.
    $encabezadoTabla = '
    <table border="1" cellpadding="2" cellspacing="0" width="100%">
        <tr nobr="true" style="font-weight:bold;text-align:center;">
            <td width="5%" align="center">No.</td>
            <td width="10%" align="center">ID DGESPE</td>
            <td width="24%" align="center">CURP</td>
            <td width="40%" align="center">NOMBRE</td>
            <td width="13%" align="center">CURRICULAR</td>
            <td width="8%" align="center">SEXO</td>
        </tr>
    </table>';

    // Una página inicial por licenciatura.
    foreach ($escuelaLicenciaturas as $licenciatura) {
        $pdf->AddPage();

        $nombreLicenciatura = $licenciatura->licenciatura->licenciatura
            ?? 'Sin nombre';

        $nombreLicenciatura = $escapar($nombreLicenciatura);

        $totalHombres = 0;
        $totalMujeres = 0;
        $totalDocentes = 0;
        $curpAnterior = '';

        // Información general de la licenciatura.
        $html = '
        <h3 style="text-align:center;">
            Sistema de Información Básica de la Educación Normal
        </h3>

        <h3 style="text-align:center;">
            Listado General de Docentes de la Licenciatura en Educación
            ' . $nombreLicenciatura . '
        </h3>

        <table cellpadding="2" width="100%">
            <tr>
                <td><b>Fecha:</b> ' . date('d/m/Y') . '</td>
                <td><b>Hora:</b> ' . date('H:i') . '</td>
            </tr>
            <tr>
                <td colspan="2"><b>Estado:</b> ' . $entidad . '</td>
            </tr>
            <tr>
                <td colspan="2"><b>Clave del Centro de Trabajo:</b> '
                    . $claveEscuela . '</td>
            </tr>
            <tr>
                <td colspan="2"><b>Nombre de la Escuela:</b> '
                    . $nombreEscuela . '</td>
            </tr>
        </table>
        <br>';

        // Avisos de firmas.
        if (!empty($firmasData['mensaje_firmas'])) {
            $html .= '
            <p style="text-align:center;color:red;">
                <b>' . $escapar($firmasData['mensaje_firmas']) . '</b>
            </p>';
        }

        if (!empty($firmasData['mensaje_firmas2'])) {
            $html .= '
            <p style="text-align:center;color:red;">
                <b>' . $escapar($firmasData['mensaje_firmas2']) . '</b>
            </p>';
        }

        // Imprimir la información general antes de la tabla.
        $pdf->writeHTML(
            $html,
            true,
            false,
            true,
            false,
            ''
        );


// Crear la tabla inicial con su encabezado.
$tablaHtml = '
<table border="1" cellpadding="2" cellspacing="0" width="100%">
    <tr nobr="true" style="font-weight:bold;text-align:center;">
        <td width="5%" align="center">No.</td>
        <td width="10%" align="center">ID DGESPE</td>
        <td width="24%" align="center">CURP</td>
        <td width="40%" align="center">NOMBRE</td>
        <td width="13%" align="center">CURRICULAR</td>
        <td width="8%" align="center">SEXO</td>
    </tr>';

// Procesar docentes.
foreach ($licenciatura->docentes as $docente) {
    $curpActual = (string) ($docente->curp ?? '');

    if ($curpActual === $curpAnterior) {
        continue;
    }

    $curpAnterior = $curpActual;

    $genero = strtolower((string) ($docente->genero ?? ''));

    if ($genero === 'h') {
        $totalHombres++;
    } else {
        $totalMujeres++;
    }

    $totalDocentes++;

    $nombreCompleto = trim(
        ($docente->apellido_paterno ?? '') . ' ' .
        ($docente->apellido_materno ?? '') . ' ' .
        ($docente->nombre ?? '')
    );

    // Calcular altura aproximada de la fila.
    $altoFila = max(
        $pdf->getStringHeight(9.5, (string) $totalDocentes),
        $pdf->getStringHeight(19, (string) ($docente->docente_id ?? '')),
        $pdf->getStringHeight(45.6, (string) ($docente->curp ?? '')),
        $pdf->getStringHeight(76, $nombreCompleto),
        $pdf->getStringHeight(24.7, (string) ($docente->curricular ?? '')),
        $pdf->getStringHeight(15.2, (string) ($docente->genero ?? ''))
    ) + 2;

    // Si la fila no cabe, cerrar la tabla de esta página.
    $limiteInferior = $pdf->getPageHeight() - 15;

    if (($pdf->GetY() + $altoFila) > $limiteInferior) {
        $tablaHtml .= '</table>';

        $pdf->writeHTML(
            $tablaHtml,
            true,
            false,
            true,
            false,
            ''
        );

        // Nueva página y nueva tabla con encabezado.
        $pdf->AddPage();

        $tablaHtml = '
        <table border="1" cellpadding="2" cellspacing="0" width="100%">
            <tr nobr="true" style="font-weight:bold;text-align:center;">
                <td width="5%" align="center">No.</td>
                <td width="10%" align="center">ID DGESPE</td>
                <td width="24%" align="center">CURP</td>
                <td width="40%" align="center">NOMBRE</td>
                <td width="13%" align="center">CURRICULAR</td>
                <td width="8%" align="center">SEXO</td>
            </tr>';
    }

    // Agregar la fila a la tabla actual.
    $tablaHtml .= '
        <tr nobr="true">
            <td width="5%" align="center">'
                . $totalDocentes . '</td>
            <td width="10%" align="center">'
                . $escapar($docente->docente_id ?? '') . '</td>
            <td width="24%" align="center">'
                . $escapar($docente->curp ?? '') . '</td>
            <td width="40%">'
                . $escapar($nombreCompleto) . '</td>
            <td width="13%" align="center">'
                . $escapar($docente->curricular ?? '') . '</td>
            <td width="8%" align="center">'
                . $escapar($docente->genero ?? '') . '</td>
        </tr>';
}

// Cerrar e imprimir la última tabla.
$tablaHtml .= '</table>';

$pdf->writeHTML(
    $tablaHtml,
    true,
    false,
    true,
    false,
    ''
);


        // Tabla de totales de la licenciatura.
        $html = '
        <br>
        <table border="1" cellpadding="4" cellspacing="0" width="100%">
            <tr>
                <td colspan="6" align="center">
                    <b>Licenciatura en Educación '
                        . $nombreLicenciatura . '</b>
                </td>
            </tr>
            <tr>
                <td width="16%"><b>Hombres</b></td>
                <td width="16%" align="center">' . $totalHombres . '</td>
                <td width="16%"><b>Mujeres</b></td>
                <td width="16%" align="center">' . $totalMujeres . '</td>
                <td width="20%"><b>Total de Docentes:</b></td>
                <td width="16%" align="center">' . $totalDocentes . '</td>
            </tr>
        </table>';

        // Aviso de captura abierta.
        if ($capturaAbierta) {
            $html .= '
            <br>
            <p style="text-align:center;color:red;">
                <b>Este informe no será admitido hasta que finalice la captura</b>
            </p>';
        }

        // Firmas.
        $html .= '
        <br>
        <table cellpadding="3" cellspacing="0" width="100%">
            <tr>
                <td><b>CAPTURÓ:</b> '
                    . $escapar($encargados['capturista'] ?? '') . '</td>
            </tr>
            <tr>
                <td><b>SUPERVISÓ:</b> '
                    . $escapar($encargados['supervisor'] ?? '') . '</td>
            </tr>
            <tr>
                <td><b>ENLACE DE LA AUTORIDAD EDUCATIVA ESTATAL:</b> '
                    . $escapar($encargados['enlace'] ?? '') . '</td>
            </tr>
        </table>';

        // Oficialización.
        if ($oficializar) {
            $fechaOficializacion = $oficializar_fecha
                ? date('d/m/Y', strtotime($oficializar_fecha))
                : '';

            $html .= '
            <br>
            <p style="text-align:center;">
                Este informe fue oficializado por el supervisor de la escuela
                el día: ' . $escapar($fechaOficializacion) . '
            </p>';
        }

        // Imprimir totales, avisos y firmas.
        $pdf->writeHTML(
            $html,
            true,
            false,
            true,
            false,
            ''
        );
    }

    $nombreArchivo = 'Listado_docentes_' .
        preg_replace('/[^A-Za-z0-9_-]/', '_', $escuela->clave_escuela) .
        '.pdf';

    return response($pdf->Output($nombreArchivo, 'S'), 200, [
        'Content-Type' => 'application/pdf',
        'Content-Disposition' => 'inline; filename="' . $nombreArchivo . '"',
    ]);
}



    /**
     * listadoPersonal
     */
    
public function listadoPersonal()
{
    $ctx = $this->contexto();
    $this->validarAccesoInformeEscuela($ctx);

    $id_escuela = $ctx['id_escuela'] ?? null;
    $modulo = $ctx['modulo'] ?? null;

    $escuela = Escuela::with('entidad')
        ->where('id', $id_escuela)
        ->select(
            'id',
            'escuela_key',
            'escuela',
            'clave_escuela',
            'id_entidad'
        )
        ->firstOrFail();

    $status = EscuelaStatus::where('id_escuela', $id_escuela)
        ->where('modulo', $modulo)
        ->first();

    $captura = $status->captura ?? null;
    $oficializar = $status->oficializar ?? null;
    $oficializar_fecha = $status->oficializar_fecha ?? null;

    $id_renapo = $escuela->entidad->id_renapo ?? '';

    $encargados = $this->obtenerEncargados(
        $id_escuela,
        $modulo,
        $id_renapo
    );

    // Obtener personal activo y su función.
    $personal = Personal::with('funcion')
        ->where('id_escuela', $id_escuela)
        ->whereIn('id_funcion', range(1, 10))
        ->where('status', 'a')
        ->orderBy('id_funcion')
        ->orderBy('apellido_paterno')
        ->orderBy('apellido_materno')
        ->orderBy('nombre')
        ->get();

    // Totales generales.
    $totalPersonal = $personal->count();

    $totalHombres = $personal
        ->filter(fn ($persona) =>
            strtoupper(trim((string) $persona->genero)) === 'H'
        )
        ->count();

    $totalMujeres = $personal
        ->filter(fn ($persona) =>
            strtoupper(trim((string) $persona->genero)) === 'M'
        )
        ->count();

    $totalSinGenero = $totalPersonal - $totalHombres - $totalMujeres;

    // Configuración del PDF.
    $pdf = new \TCPDF('L', 'mm', 'A4', true, 'UTF-8', false);

    $pdf->SetCreator('SIBEN');
    $pdf->SetAuthor('SIBEN');
    $pdf->SetTitle('Listado de Personal');
    $pdf->SetSubject('Listado General de Personal');

    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(true);

    $pdf->SetMargins(10, 10, 10);
    $pdf->SetFooterMargin(8);
    $pdf->SetAutoPageBreak(true, 15);
    $pdf->SetFont('helvetica', '', 8);
    $pdf->setCellHeightRatio(1.15);

    $escapar = function ($valor) {
        return htmlspecialchars(
            (string) ($valor ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    };

    $nombreEscuela = $escapar($escuela->escuela);
    $claveEscuela = $escapar($escuela->clave_escuela);
    $entidad = $escapar($escuela->entidad->entidad ?? '');

    $capturaAbierta = !empty($captura);

    // Encabezado institucional.
    $pdf->AddPage();

    $html = '
    <h3 style="text-align:center;">
        Sistema de Información Básica de la Educación Normal
    </h3>

    <h3 style="text-align:center;">
        Listado General de Personal
    </h3>

    <table cellpadding="2" width="100%">
        <tr>
            <td><b>Fecha:</b> ' . date('d/m/Y') . '</td>
            <td><b>Hora:</b> ' . date('H:i') . '</td>
        </tr>
        <tr>
            <td colspan="2">
                <b>Estado:</b> ' . $entidad . '
            </td>
        </tr>
        <tr>
            <td colspan="2">
                <b>Clave del Centro de Trabajo:</b> '
                . $claveEscuela . '
            </td>
        </tr>
        <tr>
            <td colspan="2">
                <b>Nombre de la Escuela:</b> '
                . $nombreEscuela . '
            </td>
        </tr>
    </table>
    <br>';

    $pdf->writeHTML(
        $html,
        true,
        false,
        true,
        false,
        ''
    );

    // Anchos de las ocho columnas.
    $anchos = [
        6,
        8,
        17,
        14,
        14,
        18,
        16,
        7,
    ];

   
    // Encabezado de la tabla.
    // Se reutiliza al iniciar cada página.
    $encabezadoTabla = '
    <table border="1" cellpadding="2" cellspacing="0" width="100%">
        <tr nobr="true" style="font-weight:bold;text-align:center;">
            <td width="6%" align="center">No.</td>
            <td width="8%" align="center">ID</td>
            <td width="17%" align="center">CURP</td>
            <td width="14%" align="center">APELLIDO PATERNO</td>
            <td width="14%" align="center">APELLIDO MATERNO</td>
            <td width="18%" align="center">NOMBRE</td>
            <td width="16%" align="center">FUNCIÓN</td>
            <td width="7%" align="center">SEXO</td>
        </tr>';

    $limiteInferior = $pdf->getPageHeight() - 15;

    // Acumular varias filas dentro de una misma tabla.
    $tablaActual = $encabezadoTabla;
    $filasEnTabla = 0;

    foreach ($personal as $indice => $persona) {

        $id = (string) ($persona->id ?? '');
        $curp = (string) ($persona->curp ?? '');

        $apellidoPaterno = (string) ($persona->apellido_paterno ?? '');
        $apellidoMaterno = (string) ($persona->apellido_materno ?? '');
        $nombre = (string) ($persona->nombre ?? '');

        $nombreFuncion = (string) (
            $persona->funcion->funcion ?? 'Sin función'
        );

        $genero = strtoupper(trim((string) ($persona->genero ?? '')));

        // Calcular altura aproximada de la fila.
        $altoFila = max(
            $pdf->getStringHeight(22.16, $id),
            $pdf->getStringHeight(47.09, $curp),
            $pdf->getStringHeight(38.78, $apellidoPaterno),
            $pdf->getStringHeight(38.78, $apellidoMaterno),
            $pdf->getStringHeight(49.86, $nombre),
            $pdf->getStringHeight(44.32, $nombreFuncion),
            $pdf->getStringHeight(19.39, $genero)
        ) + 3;

        // Si no cabe la siguiente fila, imprimir la tabla acumulada.
        if (
            $filasEnTabla > 0 &&
            ($pdf->GetY() + $altoFila) > $limiteInferior
        ) {
            $pdf->writeHTML(
                $tablaActual . '</table>',
                true,
                false,
                true,
                false,
                ''
            );

            // Comenzar una nueva página con el mismo encabezado.
            $pdf->AddPage();

            $tablaActual = $encabezadoTabla;
            $filasEnTabla = 0;
        }

        // Agregar el registro como una fila de la misma tabla.
        $tablaActual .= '
            <tr nobr="true">
                <td width="6%" align="center">'
                    . ($indice + 1) . '</td>

                <td width="8%" align="center">'
                    . $escapar($id) . '</td>

                <td width="17%" align="center">'
                    . $escapar($curp) . '</td>

                <td width="14%">'
                    . $escapar($apellidoPaterno) . '</td>

                <td width="14%">'
                    . $escapar($apellidoMaterno) . '</td>

                <td width="18%">'
                    . $escapar($nombre) . '</td>

                <td width="16%">'
                    . $escapar($nombreFuncion) . '</td>

                <td width="7%" align="center">'
                    . $escapar($genero) . '</td>
            </tr>';

        $filasEnTabla++;
    }

    // Imprimir la última tabla acumulada.
    if ($filasEnTabla > 0) {
        $pdf->writeHTML(
            $tablaActual . '</table>',
            true,
            false,
            true,
            false,
            ''
        );
    }


    // Asegurar espacio para los totales y firmas.
    if (($pdf->GetY() + 65) > $limiteInferior) {
        $pdf->AddPage();
    }

    // Totales generales.
    $html = '
    <br>
    <table border="1" cellpadding="4"
        cellspacing="0" width="100%">
        <tr>
            <td colspan="6" align="center">
                <b>Resumen General de Personal</b>
            </td>
        </tr>
        <tr>
            <td width="16%"><b>Hombres</b></td>
            <td width="16%" align="center">'
                . $totalHombres . '</td>

            <td width="16%"><b>Mujeres</b></td>
            <td width="16%" align="center">'
                . $totalMujeres . '</td>

            <td width="20%"><b>Total de Personal</b></td>
            <td width="16%" align="center">'
                . $totalPersonal . '</td>
        </tr>
    </table>';

    if ($totalSinGenero > 0) {
        $html .= '
        <p>
            <b>Registros con género no identificado:</b> '
            . $totalSinGenero . '
        </p>';
    }

    // Aviso de captura abierta.
    if ($capturaAbierta) {
        $html .= '
        <br>
        <p style="text-align:center;color:red;">
            <b>Este informe no será admitido hasta que finalice la captura</b>
        </p>';
    }

    // Responsables.
    $html .= '
    <br>
    <table cellpadding="3" cellspacing="0" width="100%">
        <tr>
            <td><b>CAPTURÓ:</b> '
                . $escapar($encargados['capturista'] ?? '') . '</td>
        </tr>
        <tr>
            <td><b>SUPERVISÓ:</b> '
                . $escapar($encargados['supervisor'] ?? '') . '</td>
        </tr>
        <tr>
            <td><b>ENLACE DE LA AUTORIDAD EDUCATIVA ESTATAL:</b> '
                . $escapar($encargados['enlace'] ?? '') . '</td>
        </tr>
    </table>';

    // Oficialización.
    if ($oficializar) {

        $fechaOficializacion = $oficializar_fecha
            ? date('d/m/Y', strtotime($oficializar_fecha))
            : '';

        $html .= '
        <br>
        <p style="text-align:center;">
            Este informe fue oficializado por el supervisor de la escuela
            el día: ' . $escapar($fechaOficializacion) . '
        </p>';
    }

    $pdf->writeHTML(
        $html,
        true,
        false,
        true,
        false,
        ''
    );

    // Nombre y respuesta del PDF.
    $nombreArchivo = 'Listado_personal_' .
        preg_replace(
            '/[^A-Za-z0-9_-]/',
            '_',
            $escuela->clave_escuela
        ) . '.pdf';

    return response($pdf->Output($nombreArchivo, 'S'), 200, [
        'Content-Type' => 'application/pdf',
        'Content-Disposition' => 'inline; filename="' . $nombreArchivo . '"',
    ]);
}


    /**
     * listadoBecas
     */
    public function listadoBecas(mixed $id_escuela = null)
    {
        $ctx = $this->contexto();

        if (!$id_escuela) {
            $id_escuela = $ctx['id_escuela'] ?? null;
        }

        $modulo = $ctx['modulo'] ?? null;

        $escuela = Escuela::with('entidad')
            ->where('id', $id_escuela)
            ->select('id', 'escuela_key', 'escuela', 'clave_escuela', 'id_entidad')
            ->first();

        $status = EscuelaStatus::where('id_escuela', $id_escuela)
            ->where('modulo', $modulo)
            ->first();

        $captura = $status->captura ?? null;
        $escuela_key = $escuela->escuela_key ?? '';
        $id_renapo = $escuela->entidad->id_renapo ?? '';

        $title = 'Listado Becas, ' . $escuela_key;
        $encargados = $this->obtenerEncargados($id_escuela, $modulo, $id_renapo);

        $becas = ListaBeca::where('id_escuela', $id_escuela)
            ->where('semestre', '7')
            ->where('captura', $captura)
            ->orderBy('id_licenciatura')
            ->orderBy('apellido_paterno')
            ->orderBy('apellido_materno')
            ->orderBy('nombre')
            ->get();

        $licenciaturas = Licenciatura::pluck('licenciatura', 'id')->toArray();
        $especialidades = Especialidad::pluck('especialidad', 'id')->toArray();
        $situaciones = ['n' => 'AB', 'r' => 'AR'];
        $entidades = Entidad::pluck('id_renapo', 'id')->toArray();

        $municipios = Municipio::where('id_entidad', $escuela->id_entidad ?? 0)
            ->pluck('municipio', 'id')
            ->toArray();

        $escuelas_licenciaturas = EscuelaLicenciatura::where('id_escuela', $id_escuela)
            ->groupBy('id_licenciatura', 'id_especialidad')
            ->pluck('clave', 'id_licenciatura')
            ->toArray();

        $ancho = '1280';
        $tipo_beca = 'ÚNICA';
        $monto_mensual = '700';
        $factor_periodo = '3.5';

        return view('informes.listado_becas2', compact(
            'title',
            'licenciaturas',
            'especialidades',
            'situaciones',
            'entidades',
            'municipios',
            'encargados',
            'escuela',
            'ancho',
            'becas',
            'captura',
            'escuelas_licenciaturas',
            'tipo_beca',
            'monto_mensual',
            'factor_periodo'
        ));
    }

    /**
     * estadisticaAlumnos
     */
    public function estadisticaAlumnos()
    {
        $ctx = $this->contexto();

        $nivel = (int) ($ctx['nivel'] ?? 0);
        $idEscuela = $ctx['id_escuela'] ?? null;
        $idEntidad = $ctx['id_entidad'] ?? null;
        $modulo = $ctx['modulo'] ?? null;

        if (!$idEscuela) {
            abort(403, 'No hay una escuela seleccionada para generar el reporte.');
        }

        if (!in_array($nivel, [1, 2, 3, 4, 6], true)) {
            abort(403, 'No tienes permiso para consultar estas estadísticas.');
        }

        $escuela = Escuela::with('entidad')
            ->select('id', 'escuela_key', 'escuela', 'clave_escuela', 'id_entidad')
            ->findOrFail($idEscuela);

        if (
            in_array($nivel, [2, 6], true) &&
            (string) $escuela->id_entidad !== (string) $idEntidad
        ) {
            abort(403, 'La escuela no pertenece a tu entidad.');
        }

        $status = EscuelaStatus::where('id_escuela', $idEscuela)
            ->where('modulo', $modulo)
            ->first();

        $captura = $this->captura_actual;
        $firmasData = $this->obtenerStatusFirmas($idEscuela, $captura);
        $capturaAbierta = $status->captura ?? null;
        $oficializar = $status->oficializar ?? null;
        $oficializar_fecha = $status->oficializar_fecha ?? null;

        $semestres = ['2', '4', '6', '8', '10', '12'];

        $totales = [
            'hombres' => 0,
            'mujeres' => 0,
            'general' => 0,
        ];

        foreach ($semestres as $semestre) {
            $totales[$semestre] = 0;
        }

        $ofertas = EscuelaLicenciatura::with([
            'licenciatura',
            'especialidad'
        ])
            ->where('id_escuela', $idEscuela)
            ->select(
                'id_escuela',
                'id_licenciatura',
                'id_especialidad',
                'modalidad'
            )
            ->distinct()
            ->get();

        $cuentaEspecial = Historia::where('id_escuela', $idEscuela)
            ->where('id_licenciatura', 7)
            ->where('id_especialidad', 0)
            ->where('status', 'i')
            ->where('captura', $captura)
            ->count();

        if ($cuentaEspecial > 0) {
            $ofertas->push((object) [
                'id_escuela' => $idEscuela,
                'id_licenciatura' => 7,
                'id_especialidad' => 0,
                'modalidad' => 'e',
                'licenciatura' => (object) [
                    'licenciatura' => 'Especial',
                ],
                'especialidad' => (object) [
                    'especialidad' => '',
                ],
            ]);
        }

        $modalidades = [
            'e' => 'Escolarizada',
            'm' => 'Mixta',
        ];

        $filas = [];

        foreach ($ofertas as $oferta) {
            $queryBase = Historia::where('id_escuela', $idEscuela)
                ->where('status', 'i')
                ->where('id_licenciatura', $oferta->id_licenciatura)
                ->where('id_especialidad', $oferta->id_especialidad)
                ->where('modalidad', $oferta->modalidad)
                ->where('captura', $captura);

            $hombres = (clone $queryBase)
                ->where('genero', 'h')
                ->count();

            $mujeres = (clone $queryBase)
                ->where('genero', 'm')
                ->count();

            $cuentas = [
                'hombres' => $hombres,
                'mujeres' => $mujeres,
                'general' => $hombres + $mujeres,
            ];

            foreach ($semestres as $semestre) {
                $cantidad = (clone $queryBase)
                    ->where('semestre', $semestre)
                    ->count();

                $cuentas[$semestre] = $cantidad;
                $totales[$semestre] += $cantidad;
            }

            $totales['hombres'] += $hombres;
            $totales['mujeres'] += $mujeres;
            $totales['general'] += $cuentas['general'];

            if ($cuentas['general'] === 0) {
                continue;
            }

            $filas[] = [
                'licenciatura' => $oferta->licenciatura->licenciatura
                    ?? ($oferta->id_licenciatura == 7 ? 'Especial' : 'Sin nombre'),

                'especialidad' => $oferta->especialidad->especialidad ?? '',

                'modalidad' => $modalidades[$oferta->modalidad] ?? $oferta->modalidad,

                'cuentas' => $cuentas,
            ];
        }

        $idRenapo = $escuela->entidad->id_renapo ?? '';

        $encargadosOriginales = $this->obtenerEncargados(
            $idEscuela,
            $modulo,
            $idRenapo
        );

        $encargados = [
            'capturista' => '',
            'supervisor' => '',
            'enlace' => '',
        ];

        if (is_array($encargadosOriginales)) {
            $encargados['capturista'] =
                $encargadosOriginales['capturista']
                ?? $encargadosOriginales[4]
                ?? '';

            $encargados['supervisor'] =
                $encargadosOriginales['supervisor']
                ?? $encargadosOriginales[3]
                ?? '';

            $encargados['enlace'] =
                $encargadosOriginales['enlace']
                ?? $encargadosOriginales[2]
                ?? '';
        }

        $pdf = new \TCPDF('L', 'mm', 'A4', true, 'UTF-8', false);

        $pdf->SetCreator('SIBEN');
        $pdf->SetAuthor('SIBEN');
        $pdf->SetTitle('Listado Acumulado Estadístico de Alumnos');
        $pdf->SetSubject('Estadística de alumnos');

        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(true);

        $pdf->SetMargins(10, 10, 10);
        $pdf->SetFooterMargin(8);
        $pdf->SetAutoPageBreak(true, 15);
        $pdf->SetFont('helvetica', '', 8);

        $pdf->AddPage();

        $escapar = function ($valor) {
            return htmlspecialchars(
                (string) $valor,
                ENT_QUOTES,
                'UTF-8'
            );
        };

        $nombreEscuela = $escapar($escuela->escuela);
        $claveEscuela = $escapar($escuela->clave_escuela);
        $entidad = $escapar($escuela->entidad->entidad ?? '');

        $html = '
        <h2 style="text-align:center;">
            Secretaría de Educación Pública
        </h2>

        <h3 style="text-align:center;">
            Subsecretaría de Educación Superior<br>
            Dirección General de Educación Superior para el Magisterio
        </h3>

        <h3 style="text-align:center;">
            Sistema de Información Básica de la Educación Normal
        </h3>

        <h3 style="text-align:center;">
            Listado Acumulado Estadístico de Alumnos
        </h3>

        <br>

        <table cellpadding="4">
            <tr>
                <td><b>Fecha:</b> ' . date('d/m/Y') . '</td>
                <td><b>Hora:</b> ' . date('H:i') . '</td>
            </tr>
            <tr>
                <td colspan="2"><b>Estado:</b> ' . $entidad . '</td>
            </tr>
            <tr>
                <td colspan="2"><b>Clave del Centro de Trabajo:</b> ' . $claveEscuela . '</td>
            </tr>
            <tr>
                <td colspan="2"><b>Nombre de la Escuela:</b> ' . $nombreEscuela . '</td>
            </tr>
        </table>

        <br>

        <table border="1" cellpadding="3" cellspacing="0" width="100%">
            <thead>
                <tr style="background-color:#e9ecef;">
                    <th rowspan="2" width="19%"><b>LICENCIATURA</b></th>
                    <th rowspan="2" width="15%"><b>ESPECIALIDAD O ÁREA</b></th>
                    <th rowspan="2" width="11%"><b>MODALIDAD</b></th>
                    <th colspan="2" width="10%"><b>SEXO</b></th>
                    <th colspan="6" width="36%"><b>TOTAL DE INSCRITOS POR SEMESTRE</b></th>
                    <th rowspan="2" width="9%"><b>TOTAL</b></th>
                </tr>
                <tr style="background-color:#e9ecef;">
                    <th width="5%">H</th>
                    <th width="5%">M</th>';

        foreach ($semestres as $semestre) {
            $html .= '<th width="6%">' . $semestre . 'o</th>';
        }

        $html .= '
                </tr>
            </thead>
            <tbody>';

        foreach ($filas as $fila) {
            $html .= '
                <tr>
                    <td width="19%">EDUCACIÓN ' . $escapar(mb_strtoupper($fila['licenciatura'])) . '</td>
                    <td width="15%">' . $escapar(mb_strtoupper($fila['especialidad'])) . '</td>
                    <td width="11%">' . $escapar($fila['modalidad']) . '</td>
                    <td width="5%" align="center">' . $fila['cuentas']['hombres'] . '</td>
                    <td width="5%" align="center">' . $fila['cuentas']['mujeres'] . '</td>';

            foreach ($semestres as $semestre) {
                $html .= '
                    <td width="6%" align="center">' . $fila['cuentas'][$semestre] . '</td>';
            }

            $html .= '
                    <td width="9%" align="center"><b>' . $fila['cuentas']['general'] . '</b></td>
                </tr>';
        }

        if (empty($filas)) {
            $html .= '
                <tr>
                    <td colspan="12" align="center">
                        No se encontraron alumnos inscritos para la captura actual.
                    </td>
                </tr>';
        }

        $html .= '
                <tr style="background-color:#e9ecef;">
                    <td colspan="3" width="45%"><b>TOTALES</b></td>
                    <td width="5%" align="center"><b>' . $totales['hombres'] . '</b></td>
                    <td width="5%" align="center"><b>' . $totales['mujeres'] . '</b></td>';

        foreach ($semestres as $semestre) {
            $html .= '
                    <td width="6%" align="center"><b>' . $totales[$semestre] . '</b></td>';
        }

        $html .= '
                    <td width="9%" align="center"><b>' . $totales['general'] . '</b></td>
                </tr>
            </tbody>
        </table>

        <br>';

        $html .= '
        <br>
        <table cellpadding="5">
            <tr>
                <td><b>CAPTURÓ:</b> ' . $escapar($encargados['capturista']) . '</td>
            </tr>
            <tr>
                <td><b>SUPERVISÓ:</b> ' . $escapar($encargados['supervisor']) . '</td>
            </tr>
            <tr>
                <td><b>ENLACE DE LA AUTORIDAD EDUCATIVA ESTATAL:</b> '
                    . $escapar($encargados['enlace']) . '</td>
            </tr>
        </table>';

        if ($oficializar) {
            $fechaOficializacion = $oficializar_fecha
                ? date('d/m/Y', strtotime($oficializar_fecha))
                : '';

            $html .= '
            <br>
            <p style="text-align:center;">
                Este informe fue oficializado por el supervisor de la escuela
                el día: ' . $escapar($fechaOficializacion) . '
            </p>';
        }

        $pdf->writeHTML($html, true, false, true, false, '');

        $nombreArchivo = 'Estadistica_alumnos_' .
            preg_replace('/[^A-Za-z0-9_-]/', '_', $escuela->clave_escuela) .
            '.pdf';

        return response($pdf->Output($nombreArchivo, 'S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $nombreArchivo . '"',
        ]);
    }

    /**
     * estadisticaDocentes
     */
    
public function estadisticaDocentes()
{
    $ctx = $this->contexto();

    $this->validarAccesoInformeEscuela($ctx);

    $id_escuela = $ctx['id_escuela'] ?? null;
    $modulo = $ctx['modulo'] ?? null;

    $escuela = Escuela::with('entidad')
        ->where('id', $id_escuela)
        ->select('id', 'escuela_key', 'escuela', 'clave_escuela', 'id_entidad')
        ->firstOrFail();

    $status = EscuelaStatus::where('id_escuela', $id_escuela)
        ->where('modulo', $modulo)
        ->first();

    // Condiciones originales de captura y oficialización.
    $captura = $this->captura_actual;
    $capturaAbierta = $status->captura ?? null;
    $oficializar = $status->oficializar ?? null;
    $oficializar_fecha = $status->oficializar_fecha ?? null;

    $id_renapo = $escuela->entidad->id_renapo ?? '';

    $encargados = $this->obtenerEncargados(
        $id_escuela,
        $modulo,
        $id_renapo
    );

    // Pendientes: misma lógica del beforeFilter original.
    $firmasData = $this->obtenerStatusFirmas($id_escuela, $captura);

    // Licenciaturas y especialidades ofrecidas por la escuela.
    $escuelaLicenciaturas = EscuelaLicenciatura::with([
        'licenciatura',
        'especialidad'
    ])
        ->where('id_escuela', $id_escuela)
        ->get();

    $licenciaturas = $escuelaLicenciaturas
        ->pluck('licenciatura.licenciatura', 'id_licenciatura')
        ->toArray();

    $especialidades = ['0' => 'n/a'] + $escuelaLicenciaturas
        ->pluck('especialidad.especialidad', 'id_especialidad')
        ->toArray();

    /*
     * CONSULTA ORIGINAL DE HOMBRES.
     * No se agrega id_funcion = 5.
     */
    $cuenta_hombres = DB::select("
        SELECT
            COUNT(DISTINCT AsignaturaDocente.id_docente) AS cuenta,
            AsignaturaDocente.id_licenciatura,
            AsignaturaDocente.id_especialidad,
            AsignaturaDocente.modalidad
        FROM asignaturas_docentes AS AsignaturaDocente
        JOIN cat_asignaturas AS Asignatura
            ON AsignaturaDocente.id_asignatura = Asignatura.id
        WHERE AsignaturaDocente.id_docente IN (
            SELECT docentes.id_personal
            FROM docentes
            JOIN personal2
                ON docentes.id_personal = personal2.id
            WHERE personal2.id_escuela = ?
                AND personal2.status = 'a'
                AND personal2.genero = 'h'
        )
        GROUP BY
            AsignaturaDocente.id_licenciatura,
            AsignaturaDocente.id_especialidad,
            AsignaturaDocente.modalidad
        ORDER BY
            AsignaturaDocente.id_licenciatura,
            AsignaturaDocente.id_especialidad,
            AsignaturaDocente.modalidad
    ", [$id_escuela]);

    /*
     * CONSULTA ORIGINAL DE MUJERES.
     */
    $cuenta_mujeres = DB::select("
        SELECT
            COUNT(DISTINCT AsignaturaDocente.id_docente) AS cuenta,
            AsignaturaDocente.id_licenciatura,
            AsignaturaDocente.id_especialidad,
            AsignaturaDocente.modalidad
        FROM asignaturas_docentes AS AsignaturaDocente
        JOIN cat_asignaturas AS Asignatura
            ON AsignaturaDocente.id_asignatura = Asignatura.id
        WHERE AsignaturaDocente.id_docente IN (
            SELECT docentes.id_personal
            FROM docentes
            JOIN personal2
                ON docentes.id_personal = personal2.id
            WHERE personal2.id_escuela = ?
                AND personal2.status = 'a'
                AND personal2.genero = 'm'
        )
        GROUP BY
            AsignaturaDocente.id_licenciatura,
            AsignaturaDocente.id_especialidad,
            AsignaturaDocente.modalidad
        ORDER BY
            AsignaturaDocente.id_licenciatura,
            AsignaturaDocente.id_especialidad,
            AsignaturaDocente.modalidad
    ", [$id_escuela]);

    /*
     * Construcción de cuentas.
     */
    $cuentas = [];

    foreach ($cuenta_hombres as $h) {
        $idLic = $h->id_licenciatura;
        $idEsp = $h->id_especialidad;
        $modalidad = $h->modalidad;

        $cuentas[$idLic][$idEsp][$modalidad]['h'] =
            (int) $h->cuenta;
    }

    foreach ($cuenta_mujeres as $m) {
        $idLic = $m->id_licenciatura;
        $idEsp = $m->id_especialidad;
        $modalidad = $m->modalidad;

        $cuentas[$idLic][$idEsp][$modalidad]['m'] =
            (int) $m->cuenta;
    }

    /*
     * TOTAL ORIGINAL DE DOCENTES FRENTE A GRUPO.
     *
     * Se agrupa por CURP, como en CakePHP.
     * Se selecciona CURP para cumplir ONLY_FULL_GROUP_BY.
     */
    $consultaDocentes = DB::selectOne("
        SELECT COUNT(*) AS cuenta
        FROM (
            SELECT Personal.curp
            FROM personal2 AS Personal
            JOIN docentes AS Docente
                ON Docente.id_personal = Personal.id
            JOIN asignaturas_docentes AS AsignaturaDocente
                ON AsignaturaDocente.id_docente = Docente.id_personal
            JOIN cat_asignaturas AS Asignatura
                ON AsignaturaDocente.id_asignatura = Asignatura.id
            WHERE Personal.id_escuela = ?
                AND Personal.status = 'a'
            GROUP BY Personal.curp
        ) AS tabla
    ", [$id_escuela]);

    $total = (int) ($consultaDocentes->cuenta ?? 0);

    $modalidades = [
        'e' => 'Escolarizada',
        'm' => 'Mixta',
    ];

    $escapar = function ($valor) {
        return htmlspecialchars(
            (string) ($valor ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    };

    // Configuración del PDF.
    $pdf = new \TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);

    $pdf->SetCreator('SIBEN');
    $pdf->SetAuthor('SIBEN');
    $pdf->SetTitle('Listado Acumulado Estadístico de Docentes');
    $pdf->SetSubject('Listado Acumulado Estadístico de Docentes');

    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(true);
    $pdf->SetMargins(12, 10, 12);
    $pdf->SetFooterMargin(8);
    $pdf->SetAutoPageBreak(true, 15);
    $pdf->SetFont('helvetica', '', 8);
    $pdf->AddPage();

    $nombreEscuela = $escapar($escuela->escuela);
    $claveEscuela = $escapar($escuela->clave_escuela);
    $entidad = $escapar($escuela->entidad->entidad ?? '');

    // Encabezado institucional.
    $html = '
    <h2 style="text-align:center;">
        Secretaría de Educación Pública
    </h2>

    <h3 style="text-align:center;">
        Subsecretaría de Educación Superior<br>
        Dirección General de Educación Superior para el Magisterio
    </h3>

    <h3 style="text-align:center;">
        Sistema de Información Básica de la Educación Normal
    </h3>

    <h3 style="text-align:center;">
        Listado Acumulado Estadístico de Docentes
    </h3>

    <br>

    <table cellpadding="3" width="100%">
        <tr>
            <td width="50%">
                <b>Fecha:</b> ' . date('d/m/Y') . '
            </td>
            <td width="50%">
                <b>Hora:</b> ' . date('H:i') . '
            </td>
        </tr>
        <tr>
            <td colspan="2">
                <b>Estado:</b> ' . $entidad . '
            </td>
        </tr>
        <tr>
            <td colspan="2">
                <b>Clave del Centro de Trabajo:</b> ' . $claveEscuela . '
            </td>
        </tr>
        <tr>
            <td colspan="2">
                <b>Nombre de la Escuela:</b> ' . $nombreEscuela . '
            </td>
        </tr>
    </table>

    <br>';

    // Mensajes de pendientes.
    if (!empty($firmasData['mensaje_firmas'])) {
        $html .= '
        <p style="text-align:center;color:red;">
            <b>' . $escapar($firmasData['mensaje_firmas']) . '</b>
        </p>';
    }

    if (!empty($firmasData['mensaje_firmas2'])) {
        $html .= '
        <p style="text-align:center;color:red;">
            <b>' . $escapar($firmasData['mensaje_firmas2']) . '</b>
        </p>';
    }

    // Aviso cuando la captura está abierta.
    if ($capturaAbierta) {
        $html .= '
        <p style="text-align:center;color:red;">
            <b>
                Este informe no será admitido hasta que finalice la captura.
            </b>
        </p>';
    }

    $html .= '
    <br>

    <table border="1" cellpadding="4" cellspacing="0" width="100%">
        <thead>
            <tr style="background-color:#e9ecef;">
                <th rowspan="2" width="29%" align="center">
                    <b>LICENCIATURA</b>
                </th>
                <th rowspan="2" width="19%" align="center">
                    <b>ESPECIALIDAD O ÁREA</b>
                </th>
                <th rowspan="2" width="17%" align="center">
                    <b>MODALIDAD</b>
                </th>
                <th colspan="2" width="20%" align="center">
                    <b>SEXO</b>
                </th>
                <th rowspan="2" width="15%" align="center">
                    <b>TOTAL</b>
                </th>
            </tr>
            <tr style="background-color:#e9ecef;">
                <th width="10%" align="center">H</th>
                <th width="10%" align="center">M</th>
            </tr>
        </thead>
        <tbody>';

    // Filas de licenciatura, especialidad y modalidad.
    foreach ($cuentas as $idLic => $especialidadesCuenta) {
        foreach ($especialidadesCuenta as $idEsp => $modalidadesCuenta) {
            foreach ($modalidadesCuenta as $modalidad => $generos) {
                $hombres = (int) ($generos['h'] ?? 0);
                $mujeres = (int) ($generos['m'] ?? 0);
                $totalFila = $hombres + $mujeres;

                $nombreLicenciatura = $licenciaturas[$idLic] ?? 'Sin nombre';
                $nombreEspecialidad = $especialidades[$idEsp] ?? 'n/a';
                $nombreModalidad = $modalidades[$modalidad] ?? $modalidad;

                $html .= '
                <tr>
                    <td width="29%">
                        ' . $escapar($nombreLicenciatura) . '
                    </td>
                    <td width="19%">
                        ' . $escapar(mb_strtoupper($nombreEspecialidad)) . '
                    </td>
                    <td width="17%">
                        ' . $escapar(mb_strtoupper($nombreModalidad)) . '
                    </td>
                    <td width="10%" align="center">
                        ' . $hombres . '
                    </td>
                    <td width="10%" align="center">
                        ' . $mujeres . '
                    </td>
                    <td width="15%" align="center">
                        ' . $totalFila . '
                    </td>
                </tr>';
            }
        }
    }

    // Mensaje cuando no existen docentes registrados.
    if (empty($cuentas)) {
        $html .= '
        <tr>
            <td colspan="6" align="center">
                No se encontraron docentes registrados para esta escuela.
            </td>
        </tr>';
    }

    // Nota y total general del informe original.
    $html .= '
        <tr>
            <td colspan="6" align="center">
                <b>
                    Nota: el total de docentes frente a grupo no es la suma por licenciatura
                </b>
            </td>
        </tr>
        <tr>
            <td colspan="5" align="right">
                <b>
                    TOTAL DE DOCENTES FRENTE A GRUPO DE LA ESCUELA
                </b>
            </td>
            <td align="center">
                <b>' . $total . '</b>
            </td>
        </tr>
        </tbody>
    </table>

    <br>';

        // Firmas.
    $html .= '
    <table cellpadding="4" cellspacing="0" width="100%">
        <tr>
            <td width="100%">
                <b>CAPTURÓ:</b>
                ' . $escapar($encargados['capturista'] ?? '') . '
            </td>
        </tr>
        <tr>
            <td width="100%">
                <b>SUPERVISÓ:</b>
                ' . $escapar($encargados['supervisor'] ?? '') . '
            </td>
        </tr>
        <tr>
            <td width="100%">
                <b>ENLACE DE LA AUTORIDAD EDUCATIVA ESTATAL:</b>
                <br>
                ' . $escapar($encargados['enlace'] ?? '') . '
            </td>
        </tr>
    </table>';

    // Oficialización.
    if ($oficializar) {
        $fechaOficializacion = $oficializar_fecha
            ? date('d/m/Y', strtotime($oficializar_fecha))
            : '';

        $html .= '
        <br>
        <p style="text-align:center;">
            Este informe fue oficializado por el supervisor de la escuela
            el día: ' . $escapar($fechaOficializacion) . '
        </p>';
    }

    $pdf->writeHTML($html, true, false, true, false, '');

    $nombreArchivo = 'Estadistica_docentes_' .
        preg_replace('/[^A-Za-z0-9_-]/', '_', $escuela->clave_escuela) .
        '.pdf';

    return response($pdf->Output($nombreArchivo, 'S'), 200, [
        'Content-Type' => 'application/pdf',
        'Content-Disposition' => 'inline; filename="' . $nombreArchivo . '"',
    ]);
}

    /**
     * estadisticaPersonal
     */
    
    public function estadisticaPersonal()
    {
        $ctx = $this->contexto();
        $this->validarAccesoInformeEscuela($ctx);

        $id_escuela = $ctx['id_escuela'] ?? null;
        $modulo = $ctx['modulo'] ?? null;

        // Datos de la escuela.
        $escuela = Escuela::with('entidad')
            ->where('id', $id_escuela)
            ->select(
                'id',
                'escuela_key',
                'escuela',
                'clave_escuela',
                'id_entidad'
            )
            ->firstOrFail();

        // Estado de captura y oficialización.
        $status = EscuelaStatus::where('id_escuela', $id_escuela)
            ->where('modulo', $modulo)
            ->first();

        $captura = $status->captura ?? null;
        $oficializar = $status->oficializar ?? null;
        $oficializar_fecha = $status->oficializar_fecha ?? null;

        $capturaAbierta = !empty($captura);

        // Responsables de la escuela.
        $id_renapo = $escuela->entidad->id_renapo ?? '';

        $encargados = $this->obtenerEncargados(
            $id_escuela,
            $modulo,
            $id_renapo
        );

        // Catálogo de funciones.
        $funciones = Funcion::whereIn('id', range(1, 10))
            ->orderBy('id')
            ->pluck('funcion', 'id')
            ->toArray();

        // Inicializar las cuentas de las diez funciones.
        $cuentas = [];

        foreach (range(1, 10) as $idFuncion) {
            $cuentas[$idFuncion] = [
                'funcion' => $funciones[$idFuncion] ?? 'Sin función',
                'hombres' => 0,
                'mujeres' => 0,
                'total' => 0,
            ];
        }

        // Obtener todo el personal activo de la escuela.
        // La función 5 se incluye aquí, no se cuenta por separado.
        $personal = Personal::where('id_escuela', $id_escuela)
            ->whereIn('id_funcion', range(1, 10))
            ->where('status', 'a')
            ->get([
                'id_funcion',
                'genero',
            ]);

        // Contabilizar hombres y mujeres por función.
        foreach ($personal as $persona) {

            $idFuncion = (int) $persona->id_funcion;

            if (!isset($cuentas[$idFuncion])) {
                continue;
            }

            $genero = strtoupper(trim((string) $persona->genero));

            if ($genero === 'H') {
                $cuentas[$idFuncion]['hombres']++;
            } elseif ($genero === 'M') {
                $cuentas[$idFuncion]['mujeres']++;
            }
        }

        // Calcular totales por función y totales generales.
        $totalPersonal = 0;
        $totalHombres = 0;
        $totalMujeres = 0;

        foreach ($cuentas as $idFuncion => $cuenta) {

            $hombres = $cuenta['hombres'];
            $mujeres = $cuenta['mujeres'];

            $cuentas[$idFuncion]['total'] = $hombres + $mujeres;

            $totalHombres += $hombres;
            $totalMujeres += $mujeres;
            $totalPersonal += $cuentas[$idFuncion]['total'];
        }

        // Configuración del PDF.
        $pdf = new \TCPDF(
            'P',
            'mm',
            'A4',
            true,
            'UTF-8',
            false
        );

        $pdf->SetCreator('SIBEN');
        $pdf->SetAuthor('Dirección General de Educación Superior para el Magisterio');
        $pdf->SetTitle('Estadística de Personal');

        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(true);

        $pdf->SetMargins(10, 10, 10);
        $pdf->SetHeaderMargin(0);
        $pdf->SetFooterMargin(8);
        $pdf->SetAutoPageBreak(true, 15);
        $pdf->SetFont('helvetica', '', 8);

        $pdf->AddPage();

        // Escapar datos para el contenido HTML.
        $escapar = function ($valor) {
            return htmlspecialchars(
                (string) ($valor ?? ''),
                ENT_QUOTES,
                'UTF-8'
            );
        };

        $nombreEscuela = $escapar($escuela->escuela);
        $claveEscuela = $escapar($escuela->clave_escuela);
        $entidad = $escapar($escuela->entidad->entidad ?? '');

        // Encabezado institucional.
        $html = '
        <h2 style="text-align:center;">
            Secretaría de Educación Pública
        </h2>

        <h3 style="text-align:center;">
            Subsecretaría de Educación Superior<br>
            Dirección General de Educación Superior para el Magisterio
        </h3>

        <h3 style="text-align:center;">
            Sistema de Información Básica de la Educación Normal
        </h3>

        <h3 style="text-align:center;">
            Listado Acumulado Estadístico de Personal
        </h3>

        <br>

        <table cellpadding="3" width="100%">
            <tr>
                <td width="50%">
                    <b>Fecha:</b> ' . date('d/m/Y') . '
                </td>
                <td width="50%">
                    <b>Hora:</b> ' . date('H:i') . '
                </td>
            </tr>
            <tr>
                <td colspan="2">
                    <b>Estado:</b> ' . $entidad . '
                </td>
            </tr>
            <tr>
                <td colspan="2">
                    <b>Clave del Centro de Trabajo:</b> ' . $claveEscuela . '
                </td>
            </tr>
            <tr>
                <td colspan="2">
                    <b>Nombre de la Escuela:</b> ' . $nombreEscuela . '
                </td>
            </tr>
        </table>

        <br>';

        // Aviso cuando la captura está abierta.
        if ($capturaAbierta) {
            $html .= '
            <p style="text-align:center;color:red;">
                <b>
                    Este informe no será admitido hasta que finalice la captura.
                </b>
            </p>';
        }

        // Tabla estadística.
        $html .= '
        <table border="1" cellpadding="4" cellspacing="0" width="100%">

            <thead>
                <tr style="background-color:#e9ecef;">
                    <th width="46%" align="center">
                        <b>FUNCIÓN</b>
                    </th>
                    <th width="18%" align="center">
                        <b>HOMBRES</b>
                    </th>
                    <th width="18%" align="center">
                        <b>MUJERES</b>
                    </th>
                    <th width="18%" align="center">
                        <b>TOTAL</b>
                    </th>
                </tr>
            </thead>

            <tbody>';

        foreach ($cuentas as $cuenta) {

            $html .= '
                <tr nobr="true">
                    <td width="46%">
                        ' . $escapar($cuenta['funcion']) . '
                    </td>

                    <td width="18%" align="center">
                        ' . $cuenta['hombres'] . '
                    </td>

                    <td width="18%" align="center">
                        ' . $cuenta['mujeres'] . '
                    </td>

                    <td width="18%" align="center">
                        <b>' . $cuenta['total'] . '</b>
                    </td>
                </tr>';
        }

        // Total general.
        $html .= '
                <tr nobr="true" style="background-color:#e9ecef;">
                    <td width="46%" align="right">
                        <b>TOTAL GENERAL</b>
                    </td>

                    <td width="18%" align="center">
                        <b>' . $totalHombres . '</b>
                    </td>

                    <td width="18%" align="center">
                        <b>' . $totalMujeres . '</b>
                    </td>

                    <td width="18%" align="center">
                        <b>' . $totalPersonal . '</b>
                    </td>
                </tr>

            </tbody>
        </table>

        <br>';

        // Mensaje cuando no hay personal activo.
        if ($totalPersonal === 0) {
            $html .= '
            <p style="text-align:center;">
                No se encontró personal activo registrado para esta escuela.
            </p>';
        }

        // Firmas y responsables.
        $html .= '
        <table cellpadding="4" cellspacing="0" width="100%">
            <tr>
                <td width="100%">
                    <b>CAPTURÓ:</b>
                    ' . $escapar($encargados['capturista'] ?? '') . '
                </td>
            </tr>

            <tr>
                <td width="100%">
                    <b>SUPERVISÓ:</b>
                    ' . $escapar($encargados['supervisor'] ?? '') . '
                </td>
            </tr>

            <tr>
                <td width="100%">
                    <b>ENLACE DE LA AUTORIDAD EDUCATIVA ESTATAL:</b>
                    <br>
                    ' . $escapar($encargados['enlace'] ?? '') . '
                </td>
            </tr>
        </table>';

        // Información de oficialización.
        if ($oficializar) {

            $fechaOficializacion = $oficializar_fecha
                ? date('d/m/Y', strtotime($oficializar_fecha))
                : '';

            $html .= '
            <br>
            <p style="text-align:center;">
                Este informe fue oficializado por el supervisor de la escuela
                el día: ' . $escapar($fechaOficializacion) . '
            </p>';
        }

        // Generar contenido PDF.
        $pdf->writeHTML(
            $html,
            true,
            false,
            true,
            false,
            ''
        );

        // Nombre del archivo.
        $nombreArchivo = 'Estadistica_personal_' .
            preg_replace(
                '/[^A-Za-z0-9_-]/',
                '_',
                $escuela->clave_escuela
            ) .
            '.pdf';

        // Abrir PDF directamente en el navegador.
        return response(
            $pdf->Output($nombreArchivo, 'S'),
            200,
            [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . $nombreArchivo . '"',
            ]
        );
    }

    /**
     * datosEscuela
     * Genera el informe de datos generales de la escuela en PDF.
     */

public function datosEscuela()
{
    $ctx = $this->contexto();
    $this->validarAccesoInformeEscuela($ctx);

    $id_escuela = $ctx['id_escuela'] ?? null;
    $modulo = $ctx['modulo'] ?? null;

    // 1. Datos de la escuela
    $escuela = Escuela::with([
        'entidad',
        'caracteristicaEscuela.propiedad',
        'caracteristicaEscuela.estructura',
    ])->find($id_escuela);

    abort_unless($escuela, 404, 'No se encontró la escuela.');

    // 2. Domicilio
    $domicilioEscuela = DomicilioEscuela::where(
        'id_escuela',
        $id_escuela
    )->first();

    $seguridad_social = null;

    if ($domicilioEscuela && $domicilioEscuela->id_seguridad_social) {
        $seguridad_social = SeguridadSocial::find(
            $domicilioEscuela->id_seguridad_social
        );
    }

    // 3. Responsables
    $status = EscuelaStatus::where('id_escuela', $id_escuela)
        ->where('modulo', $modulo)
        ->first();

    $captura = $status->captura ?? '';
    $id_renapo = $escuela->entidad->id_renapo ?? '';

    $encargados = $this->obtenerEncargados(
        $id_escuela,
        $modulo,
        $id_renapo
    );

    // 4. Características
    $caracteristicas = $escuela->caracteristicaEscuela;

    // 5. Director
    $directivos = Personal::where('id_escuela', (string) $id_escuela)
        ->where('id_funcion', 1)
        ->where('status', 'a')
        ->orderBy('apellido_paterno')
        ->orderBy('nombre')
        ->get();

    // 6. Licenciaturas y coordinadores
    $programas = \App\Models\EscuelaLicenciatura::with([
        'licenciatura',
        'especialidad',
        'personal',
    ])
        ->where('id_escuela', $id_escuela)
        ->orderBy('id_licenciatura')
        ->orderBy('turno')
        ->get();

    $coordinadores = $programas
        ->unique('id_licenciatura')
        ->values();

    // 7. Catálogos
    $sostenimientos = [
        'p' => 'Público',
        'q' => 'Particular',
    ];

    $turnosEscuela = [
        'm' => 'Matutino',
        'v' => 'Vespertino',
        'n' => 'Nocturno',
        'd' => 'Discontinuo',
    ];

    $turnosLicenciatura = [
        'm' => 'Matutino',
        'v' => 'Vespertino',
        'n' => 'Nocturno',
    ];

    $modalidades = [
        'm' => 'Mixta',
        'e' => 'Escolarizada',
        'i' => 'Intensiva',
    ];

    $sino = [
        's' => 'Sí',
        'n' => 'No',
    ];

    // 8. Presentación
    $escapar = function ($valor) {
        return htmlspecialchars(
            (string) ($valor ?? ''),
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
    };

    $mostrar = function ($valor) use ($escapar) {
        $valor = trim((string) ($valor ?? ''));

        return $valor !== '' ? $escapar($valor) : 'No registrado';
    };

    // Tabla de cuatro columnas:
    // concepto | valor | concepto | valor
    $tablaPares = function (array $filas) use ($mostrar) {
        $html = '
        <table border="1" cellpadding="6" cellspacing="0" width="100%">
            <tbody>';

        foreach ($filas as $fila) {
            $html .= '<tr>';

            for ($i = 0; $i < 4; $i++) {
                $valor = $fila[$i] ?? '';

                if ($i === 0 || $i === 2) {
                    $html .= '
                    <td width="22%" bgcolor="#E9EDF2">
                        <b>' . $mostrar($valor) . '</b>
                    </td>';
                } else {
                    $html .= '
                    <td width="28%">
                        ' . $mostrar($valor) . '
                    </td>';
                }
            }

            $html .= '</tr>';
        }

        $html .= '</tbody></table>';

        return $html;
    };

    // Título de cada apartado
    $seccion = function ($titulo) use ($escapar) {
        return '
        <table cellpadding="6" cellspacing="0" width="100%">
            <tr>
                <td bgcolor="#D9E2F3">
                    <b>' . $escapar($titulo) . '</b>
                </td>
            </tr>
        </table>
        <br>';
    };

    $fecha = now()->format('d/m/Y');
    $hora = now()->format('H:i');

    // 9. Logo institucional
    $logoSEP = base_path('resources/images/sep.jpg');

$pdf = new class('P', 'mm', 'A4', true, 'UTF-8', false)
    extends \TCPDF {

    public $logoSEP;

    public function Header()
    {
        if (
            $this->getPage() === 1 &&
            $this->logoSEP &&
            file_exists($this->logoSEP)
        ) {
            $this->Image(
                $this->logoSEP,
                13,
                20,
                50,
                0,
                'JPG'
            );
        }
    }

    public function Footer()
    {
        $this->SetY(-13);
        $this->SetFont('helvetica', '', 7);
        $this->SetTextColor(100, 100, 100);

        $this->Cell(
            0,
            5,
            'Sistema de Información Básica de la Educación Normal'
            . '                                      Página '
            . $this->getAliasNumPage()
            . ' de '
            . $this->getAliasNbPages(),
            0,
            0,
            'C'
        );
    }
};

    $pdf->logoSEP = $logoSEP;

    $pdf->SetCreator('SIBEN');
    $pdf->SetAuthor(
        'Dirección General de Educación Superior para el Magisterio'
    );
    $pdf->SetTitle('Datos Generales de la Escuela');

    $pdf->setPrintHeader(true);
    $pdf->setPrintFooter(true);

    $pdf->SetMargins(12, 30, 12);
    $pdf->SetHeaderMargin(5);
    $pdf->SetFooterMargin(12);
    $pdf->SetAutoPageBreak(true, 18);

    $pdf->SetFont('helvetica', '', 8);
    $pdf->AddPage();

    // ---------------------------------------------------------
    // 10. ENCABEZADO DEL DOCUMENTO
    // ---------------------------------------------------------

    $html = '
    <table cellpadding="2" cellspacing="0" width="100%">
        <tr>
            <td align="center">
                <font size="11">
                    <b>SECRETARÍA DE EDUCACIÓN PÚBLICA</b>
                </font>
            </td>
        </tr>
        <tr>
            <td align="center">
                <b>Subsecretaría de Educación Superior</b>
            </td>
        </tr>
        <tr>
            <td align="center">
                Dirección General de Educación Superior para el Magisterio
            </td>
        </tr>
        <tr>
            <td align="center">
                Sistema de Información Básica de la Educación Normal
            </td>
        </tr>
        <tr>
            <td align="center">
                <font size="10">
                    <b>DATOS GENERALES DE LA ESCUELA</b>
                </font>
            </td>
        </tr>
    </table>
    <br>';

    // ---------------------------------------------------------
    // 11. IDENTIFICACIÓN DE LA ESCUELA
    // ---------------------------------------------------------

    $html .= '
    <table cellpadding="3" cellspacing="0" width="100%">
        <tr>
            <td width="65%">
                <b>Nombre de la escuela:</b>
                ' . $mostrar($escuela->escuela) . '
            </td>
            <td width="35%" align="right">
                <b>Fecha:</b> ' . $fecha . '
            </td>
        </tr>
        <tr>
            <td>
                <b>Clave SIBEN:</b>
                ' . $mostrar($escuela->escuela_key) . '
            </td>
            <td align="right">
                <b>Hora:</b> ' . $hora . '
            </td>
        </tr>
        <tr>
            <td>
                <b>Clave del Centro de Trabajo:</b>
                ' . $mostrar($escuela->clave_escuela) . '
            </td>
            <td>
                <b>Clave institucional:</b>
                ' . $mostrar($escuela->clave_institucion) . '
            </td>
        </tr>
    </table>';

    // Sostenimiento y turno en una misma línea.
    $html .= '
    <table border="1" cellpadding="6" cellspacing="0" width="100%">
        <tr>
            <td width="50%" bgcolor="#E9EDF2">
                <b>Sostenimiento:</b>
                ' . $mostrar(
                    $sostenimientos[$escuela->sostenimiento]
                    ?? $escuela->sostenimiento
                ) . '
            </td>
            <td width="50%" bgcolor="#E9EDF2">
                <b>Turno:</b>
                ' . $mostrar(
                    $turnosEscuela[$escuela->turno]
                    ?? $escuela->turno
                ) . '
            </td>
        </tr>
    </table>
    <br>';

    // ---------------------------------------------------------
    // 12. DOMICILIO
    // ---------------------------------------------------------

    $html .= $seccion('DOMICILIO');

    if ($domicilioEscuela) {
        $numeroExterior = trim(
            ($domicilioEscuela->numextnum1 ?? '') . ' ' .
            ($domicilioEscuela->numextnum2 ?? '') . ' ' .
            ($domicilioEscuela->numextalf1 ?? '')
        );

        $numeroInterior = trim(
            ($domicilioEscuela->numintnum ?? '') . ' ' .
            ($domicilioEscuela->numintalf ?? '')
        );

        $html .= $tablaPares([
            [
                'Tipo de vialidad',
                $domicilioEscuela->tipovial,
                'Nombre de vialidad',
                $domicilioEscuela->nomvial,
            ],
            [
                'Número exterior',
                $numeroExterior,
                'Número interior',
                $numeroInterior,
            ],
            [
                'Tipo de asentamiento',
                $domicilioEscuela->tipoasen,
                'Asentamiento',
                $domicilioEscuela->nomasen,
            ],
            [
                'Localidad',
                $domicilioEscuela->nom_loc,
                'Municipio',
                $domicilioEscuela->nom_mun,
            ],
            [
                'Entidad federativa',
                $domicilioEscuela->nom_ent,
                'Código postal',
                $domicilioEscuela->cp,
            ],
            [
                'Seguridad social',
                $seguridad_social->regimen ?? '',
                'Latitud',
                $domicilioEscuela->latitud,
            ],
            [
                'Longitud',
                $domicilioEscuela->longitud,
                '',
                '',
            ],
        ]);
    } else {
        $html .= '<p>No existe información de domicilio registrada.</p>';
    }

    // ---------------------------------------------------------
    // 13. DATOS DE CONTACTO
    // ---------------------------------------------------------

    $html .= '<br>' . $seccion('DATOS DE CONTACTO');

    $html .= $tablaPares([
        [
            'Teléfono 1',
            $escuela->telefono1,
            'Teléfono 2',
            $escuela->telefono2,
        ],
        [
            'Teléfono 3',
            $escuela->telefono3,
            'Fax',
            $escuela->fax,
        ],
        [
            'Lada',
            $escuela->lada,
            'Correo electrónico',
            $escuela->correo_electronico,
        ],
        [
            'Página web',
            $escuela->pagina_web,
            'Entidad',
            $escuela->entidad->entidad ?? '',
        ],
    ]);

    // ---------------------------------------------------------
    // 14. DATOS GENERALES COMPLEMENTARIOS
    // ---------------------------------------------------------

    $html .= '<br>' . $seccion('INFORMACIÓN GENERAL');

    $html .= $tablaPares([
        [
            'Escuela única',
            $sino[$escuela->unica] ?? $escuela->unica,
            'Investigación',
            $sino[$escuela->investigacion] ?? $escuela->investigacion,
        ],
        [
            'Origen',
            $escuela->origen,
            'Fecha de autorización',
            $escuela->fecha_autorizacion,
        ],
        [
            'Fecha de inicio',
            $escuela->fecha_inicio,
            'Captura registrada',
            $captura,
        ],
    ]);

    // ---------------------------------------------------------
    // 15. DIRECTOR
    // ---------------------------------------------------------

    $html .= '<br>' . $seccion('DIRECTOR DE LA ESCUELA');

    if ($directivos->isNotEmpty()) {
        $html .= '
        <table border="1" cellpadding="6" cellspacing="0" width="100%">
            <tr bgcolor="#E9EDF2">
                <th width="55%"><b>Nombre</b></th>
                <th width="45%"><b>Correo electrónico</b></th>
            </tr>';

        foreach ($directivos as $directivo) {
            $nombre = trim(
                ($directivo->nombre ?? '') . ' ' .
                ($directivo->apellido_paterno ?? '') . ' ' .
                ($directivo->apellido_materno ?? '')
            );

            $html .= '
            <tr>
                <td>' . $mostrar($nombre) . '</td>
                <td>' . $mostrar($directivo->correo_electronico) . '</td>
            </tr>';
        }

        $html .= '</table>';
    } else {
        $html .= '<p>No existe un director activo registrado.</p>';
    }

    // ---------------------------------------------------------
    // 16. OFERTA EDUCATIVA
    // ---------------------------------------------------------

    $html .= '<br>' . $seccion('LICENCIATURAS Y COORDINADORES');

    if ($programas->isNotEmpty()) {
        $html .= '
        <table border="1" cellpadding="6" cellspacing="0" width="100%">
            <tr bgcolor="#E9EDF2">
                <th width="30%"><b>Licenciatura</b></th>
                <th width="20%"><b>Especialidad</b></th>
                <th width="18%"><b>Modalidad</b></th>
                <th width="12%"><b>Turno</b></th>
                <th width="20%"><b>Coordinador</b></th>
            </tr>';

        foreach ($programas as $programa) {
            $nombrePersonal = '';

            if ($programa->personal) {
                $nombrePersonal = trim(
                    ($programa->personal->nombre ?? '') . ' ' .
                    ($programa->personal->apellido_paterno ?? '') . ' ' .
                    ($programa->personal->apellido_materno ?? '')
                );
            }

            $html .= '
            <tr>
                <td>' . $mostrar(
                    $programa->licenciatura->licenciatura ?? ''
                ) . '</td>
                <td>' . $mostrar(
                    $programa->especialidad->especialidad ?? ''
                ) . '</td>
                <td>' . $mostrar(
                    $modalidades[$programa->modalidad]
                    ?? $programa->modalidad
                ) . '</td>
                <td>' . $mostrar(
                    $turnosLicenciatura[$programa->turno]
                    ?? $programa->turno
                ) . '</td>
                <td>' . $mostrar($nombrePersonal) . '</td>
            </tr>';
        }

        $html .= '</table>';
    } else {
        $html .= '<p>No existen licenciaturas registradas.</p>';
    }

    // ---------------------------------------------------------
    // 17. INFRAESTRUCTURA Y EQUIPAMIENTO
    // ---------------------------------------------------------

    $html .= '<br>' . $seccion('INFRAESTRUCTURA Y EQUIPAMIENTO');

    if ($caracteristicas) {
        $html .= $tablaPares([
            [
                'Tipo de propiedad',
                $caracteristicas->propiedad->construccion ?? '',
                'Tipo de estructura',
                $caracteristicas->estructura->construccion ?? '',
            ],
            [
                'Aulas',
                $caracteristicas->aulas,
                'Bibliotecas',
                $caracteristicas->bibliotecas,
            ],
            [
                'Aulas de cómputo',
                $caracteristicas->aulas_computo,
                'Auditorios',
                $caracteristicas->auditorios,
            ],
            [
                'Aulas de idiomas',
                $caracteristicas->idiomas,
                'Albercas',
                $caracteristicas->albercas,
            ],
            [
                'Gimnasios',
                $caracteristicas->gimnasios,
                'Canchas',
                $caracteristicas->canchas,
            ],
            [
                'Pistas',
                $caracteristicas->pistas,
                'Salas de maestros',
                $caracteristicas->salas_maestros,
            ],
            [
                'Cubículos de maestros',
                $caracteristicas->cubiculos_maestros,
                'Salas múltiples',
                $caracteristicas->salas_multiples,
            ],
            [
                'Laboratorios',
                $caracteristicas->laboratorios,
                'Talleres',
                $caracteristicas->talleres,
            ],
            [
                'Cómputo para alumnos',
                $caracteristicas->computo_alumnos,
                'Cómputo para docentes',
                $caracteristicas->computo_docentes,
            ],
            [
                'Cómputo administrativo',
                $caracteristicas->computo_administrativo,
                'Internet para alumnos',
                $caracteristicas->internet_alumnos,
            ],
            [
                'Internet para docentes',
                $caracteristicas->internet_docentes,
                'Internet administrativo',
                $caracteristicas->internet_administrativo,
            ],
            [
                'Cuenta con internet',
                $sino[$caracteristicas->internet]
                    ?? $caracteristicas->internet,
                'Internet de banda ancha',
                $sino[$caracteristicas->internet_banda_ancha]
                    ?? $caracteristicas->internet_banda_ancha,
            ],
            [
                'Restricción de internet',
                $sino[$caracteristicas->restriccion_internet]
                    ?? $caracteristicas->restriccion_internet,
                'SIDEN',
                $sino[$caracteristicas->siden]
                    ?? $caracteristicas->siden,
            ],
            [
                'EDUSAT',
                $sino[$caracteristicas->edusat]
                    ?? $caracteristicas->edusat,
                'Rampas',
                $caracteristicas->d_rampas,
            ],
            [
                'Elevadores',
                $caracteristicas->d_elevadores,
                'Computadoras adaptadas',
                $caracteristicas->d_computadoras,
            ],
            [
                'Software adaptado',
                $sino[$caracteristicas->d_software]
                    ?? $caracteristicas->d_software,
                'Baños adaptados',
                $caracteristicas->d_banios,
            ],
            [
                'Libros adaptados',
                $caracteristicas->d_libros,
                'Guías adaptadas',
                $sino[$caracteristicas->d_guias]
                    ?? $caracteristicas->d_guias,
            ],
        ]);
    } else {
        $html .= '<p>No existen características registradas.</p>';
    }

    // ---------------------------------------------------------
    // 18. FIRMAS Y RESPONSABLES
    // ---------------------------------------------------------

    $html .= '<br><br>' . $seccion('RESPONSABLES');

    $html .= '
    <table cellpadding="5" cellspacing="0" width="100%">
        <tr>
            <td width="33.33%" align="center">
                <b>CAPTURÓ</b>
            </td>
            <td width="33.33%" align="center">
                <b>SUPERVISÓ</b>
            </td>
            <td width="33.33%" align="center">
                <b>ENLACE ESTATAL</b>
            </td>
        </tr>
        <tr>
            <td height="35" align="center" valign="bottom">
                __________________________
            </td>
            <td align="center" valign="bottom">
                __________________________
            </td>
            <td align="center" valign="bottom">
                __________________________
            </td>
        </tr>
        <tr>
            <td align="center">
                <b>' . $mostrar($encargados['capturista'] ?? '') . '</b>
            </td>
            <td align="center">
                <b>' . $mostrar($encargados['supervisor'] ?? '') . '</b>
            </td>
            <td align="center">
                <b>' . $mostrar($encargados['enlace'] ?? '') . '</b>
            </td>
        </tr>
    </table>';

    // ---------------------------------------------------------
    // 19. GENERAR PDF
    // ---------------------------------------------------------

    $pdf->writeHTML(
        $html,
        true,
        false,
        true,
        false,
        ''
    );

    $nombreArchivo = 'datos_escuela_' .
        preg_replace(
            '/[^A-Za-z0-9_-]/',
            '_',
            (string) $escuela->clave_escuela
        ) .
        '.pdf';

    return response($pdf->Output($nombreArchivo, 'S'), 200, [
        'Content-Type' => 'application/pdf',
        'Content-Disposition' => 'inline; filename="' . $nombreArchivo . '"',
    ]);
}




    /**
     * avanceNacional
     */
    public function avanceNacional()
    {
        $ctx = $this->contexto();
        $nivel = $ctx['nivel'] ?? null;

        if ($nivel != 1) {
            return redirect()->route('siben.index');
        }

        $entidades = Entidad::where('id', '<>', '0')
            ->pluck('entidad', 'id_renapo')
            ->toArray();

        $cuentas = [];

        foreach ($entidades as $id_renapo => $entidadNombre) {
            $cuentaAlumnosEstado = 0;
            $cuentaPersonalEstado = 0;
            $cantidadAlumnosEstado = 0;
            $cantidadPersonalEstado = 0;

            $entidadObj = Entidad::where('id_renapo', $id_renapo)->first();

            if ($entidadObj) {
                $escuelas = Escuela::where('id_entidad', $entidadObj->id)
                    ->where('status', 'a')
                    ->get();

                foreach ($escuelas as $escuela) {
                    $cuentaPersonal = Personal::where('id_escuela', $escuela->id)
                        ->where('status', 'a')
                        ->distinct('curp')
                        ->count('curp');

                    $cuentaAlumnos = Historia::where('id_escuela', $escuela->id)
                        ->where('status', 'i')
                        ->count();

                    $cuentaAlumnosEstado += $cuentaAlumnos;
                    $cuentaPersonalEstado += $cuentaPersonal;
                    $cantidadAlumnosEstado += $escuela->cantidad_alumnos;
                    $cantidadPersonalEstado += $escuela->cantidad_personal;
                }
            }

            $cuentas[$id_renapo] = [
                'cuentaAlumnosEstado' => $cuentaAlumnosEstado,
                'cantidadAlumnosEstado' => $cantidadAlumnosEstado,
                'cuentaPersonalEstado' => $cuentaPersonalEstado,
                'cantidadPersonalEstado' => $cantidadPersonalEstado
            ];
        }

        return view('informes.avance_nacional', compact('entidades', 'cuentas'));
    }

    /**
     * informeNacional
     */
    public function informeNacional(mixed $id_renapo = 'DF')
    {
        $ctx = $this->contexto();
        $nivel = $ctx['nivel'] ?? null;
        $modulo = $ctx['modulo'] ?? null;

        if ($nivel != 1) {
            return redirect()->route('siben.index');
        }

        $entidades = Entidad::where('id', '<>', '0')
            ->pluck('entidad', 'id_renapo')
            ->toArray();

        $queryEntidades = Entidad::where('id', '<>', '0');

        if ($id_renapo) {
            $queryEntidades->where('id_renapo', $id_renapo);
        }

        $entidades_escuelas = $queryEntidades
            ->pluck('entidad', 'id_renapo')
            ->toArray();

        $cuentas = [];
        $escuelas = [];

        foreach ($entidades_escuelas as $renapoKey => $entidadNombre) {
            $cuentaAlumnosEstado = 0;
            $cuentaPersonalEstado = 0;
            $cantidadAlumnosEstado = 0;
            $cantidadPersonalEstado = 0;

            $entidadObj = Entidad::where('id_renapo', $renapoKey)->first();

            if ($entidadObj) {
                $escuelasEntidad = Escuela2::where('id_entidad', $entidadObj->id)
                    ->where('status', 'a')
                    ->whereIn('unica', ['0', '1'])
                    ->where('modulo', $modulo)
                    ->get();

                foreach ($escuelasEntidad as $escuela) {
                    $cuentaPersonal = Personal::where('id_escuela', $escuela->id)
                        ->where('status', 'a')
                        ->distinct('curp')
                        ->count('curp');

                    $cuentaAlumnos = Historia::where('id_escuela', $escuela->id)
                        ->where('status', 'i')
                        ->where('captura', $this->captura_actual ?? null)
                        ->count();

                    $escuela->cuenta_alumnos = $cuentaAlumnos;
                    $escuela->cuenta_personal = $cuentaPersonal;

                    $cuentaAlumnosEstado += $cuentaAlumnos;
                    $cuentaPersonalEstado += $cuentaPersonal;
                    $cantidadAlumnosEstado += $escuela->cantidad_alumnos;
                    $cantidadPersonalEstado += $escuela->cantidad_personal;
                }

                $escuelas[$renapoKey] = $escuelasEntidad;
            }

            $cuentas[$renapoKey] = [
                'cuentaAlumnosEstado' => $cuentaAlumnosEstado,
                'cantidadAlumnosEstado' => $cantidadAlumnosEstado,
                'cuentaPersonalEstado' => $cuentaPersonalEstado,
                'cantidadPersonalEstado' => $cantidadPersonalEstado
            ];
        }

        return view('informes.informe_nacional', compact(
            'entidades_escuelas',
            'entidades',
            'escuelas',
            'cuentas'
        ));
    }

    /**
     * csvAlumnos
     */
    public function csvAlumnos()
    {
        $ctx = $this->contexto();

        if (($ctx['nivel'] ?? null) != 1) {
            return redirect()->route('siben.index');
        }

        $csv = (new Alumno())->csv(1);

        return response($csv)
            ->header('Content-Type', 'text/csv')
            ->header('Content-Disposition', 'attachment; filename="alumnos.csv"');
    }

    /**
     * csvPersonal
     */
    public function csvPersonal()
    {
        $ctx = $this->contexto();

        if (($ctx['nivel'] ?? null) != 1) {
            return redirect()->route('siben.index');
        }

        $csv = (new Personal())->csv(1);

        return response($csv)
            ->header('Content-Type', 'text/csv')
            ->header('Content-Disposition', 'attachment; filename="personal.csv"');
    }

    /**
     * csvDocentes
     */
    public function csvDocentes()
    {
        $ctx = $this->contexto();

        if (($ctx['nivel'] ?? null) != 1) {
            return redirect()->route('siben.index');
        }

        return view('informes.csv_docentes');
    }

    /**
     * estadisticas
     */
    public function estadisticas()
    {
        $ctx = $this->contexto();
        $nivel = (int) ($ctx['nivel'] ?? 0);

        return view('informes.estadisticas', compact('nivel'));
    }

    /**
     * directorio
     */
    public function directorio(Request $request, mixed $id_entidad = null)
    {
        $ctx = $this->contexto();
        $nivel = $ctx['nivel'] ?? null;

        if ($nivel == 2 || $nivel == 6) {
            $id_entidad = $ctx['id_entidad'] ?? null;

            $cabeceras = [
                'Función',
                'Cargo',
                'Título',
                'Nombre',
                'Primer Ap.',
                'Segundo Ap.',
                'Correo Electrónico',
                '',
                ''
            ];
        } else {
            return redirect()->route('siben.index');
        }

        $inputDirectorio = $request->input('Directorio');

        if ($request->isMethod('post') && !empty($inputDirectorio)) {
            Directorio::create($inputDirectorio);

            return redirect()->route('informes.directorio', [
                'id_entidad' => $id_entidad
            ]);
        }

        $entidad = Entidad::find($id_entidad);
        $funciones = Disfuncion::pluck('funcion', 'id')->toArray();

        $directorio = Directorio::where('id_entidad', $id_entidad)
            ->orderBy('id_funcion')
            ->orderBy('apellido_paterno')
            ->orderBy('apellido_materno')
            ->orderBy('nombre')
            ->get();

        return view('informes.directorio', compact(
            'nivel',
            'entidad',
            'funciones',
            'directorio',
            'cabeceras'
        ));
    }

    /**
     * editaDirectivo
     */
    public function editaDirectivo(Request $request, mixed $id_directivo = null)
    {
        if (!$id_directivo) {
            return redirect()->back();
        }

        $ctx = $this->contexto();
        $inputDirectorio = $request->input('Directorio');

        if ($request->isMethod('post') && !empty($inputDirectorio)) {
            $directivoObj = Directorio::find($id_directivo);

            if ($directivoObj) {
                $directivoObj->update($inputDirectorio);
            }

            $id_entidad = $ctx['id_entidad'] ?? null;

            return redirect()->route('informes.directorio', [
                'id_entidad' => $id_entidad
            ]);
        }

        $funciones = Disfuncion::pluck('funcion', 'id')->toArray();
        $data = Directorio::find($id_directivo);

        return view('informes.edita_directivo', compact(
            'id_directivo',
            'funciones',
            'data'
        ));
    }

    /**
     * eliminaDirectivo
     */
    public function eliminaDirectivo(mixed $id_directivo = null)
    {
        if ($id_directivo) {
            Directorio::where('id', $id_directivo)->delete();
        }

        return redirect()->back();
    }

    /**
     * listadoBecasEntidad
     */
    public function listadoBecasEntidad(mixed $id_entidad = null)
    {
        $ctx = $this->contexto();

        if (!$id_entidad) {
            $id_entidad = $ctx['id_entidad'] ?? null;
        }

        $entidad = Entidad::find($id_entidad);
        $modulo = $ctx['modulo'] ?? null;

        $escuelas = Escuela2::where('id_entidad', $id_entidad)
            ->where('modulo', $modulo)
            ->where('status', 'a')
            ->where('unica', '<', 2)
            ->where('sostenimiento', 'p')
            ->orderBy('escuela')
            ->pluck('escuela', 'id')
            ->toArray();

        $becas = ListaBeca::where('id_entidad', $id_entidad)
            ->where('semestre', '7')
            ->orderBy('escuela')
            ->orderBy('id_licenciatura')
            ->orderBy('apellido_paterno')
            ->orderBy('apellido_materno')
            ->orderBy('nombre')
            ->get();

        $title = 'Listado Becas Entidad';
        $licenciaturas = Licenciatura::pluck('licenciatura', 'id')->toArray();
        $especialidades = ['0' => ''] + Especialidad::pluck('especialidad', 'id')->toArray();
        $situaciones = ['n' => 'AB', 'r' => 'AR'];

        $municipios = Municipio::where('id_entidad', $id_entidad)
            ->pluck('municipio', 'id')
            ->toArray();

        $escuelas_licenciaturas = [];

        foreach ($escuelas as $id_esc => $escNombre) {
            $escuelas_licenciaturas[$id_esc] = EscuelaLicenciatura::where('id_escuela', $id_esc)
                ->groupBy('id_licenciatura', 'id_especialidad')
                ->pluck('clave', 'id_licenciatura')
                ->toArray();
        }

        $ancho = '1280';
        $tipo_beca = 'ÚNICA';
        $monto_mensual = '700';
        $factor_periodo = '3.5';
        $captura = 0;

        return view('informes.listado_becas_entidad', compact(
            'title',
            'licenciaturas',
            'especialidades',
            'situaciones',
            'municipios',
            'escuelas',
            'ancho',
            'becas',
            'captura',
            'escuelas_licenciaturas',
            'tipo_beca',
            'monto_mensual',
            'factor_periodo',
            'entidad'
        ));
    }

    /**
     * listaBecariosEntidad
     */
    public function listaBecariosEntidad(mixed $semestre = 7)
    {
        $ctx = $this->contexto();
        $modulo = $ctx['modulo'] ?? null;

        $entidades = Entidad::where('id', '<', 33)->get();
        $archivos = [];

        return view('informes.lista_becarios', compact('archivos'));
    }

    /**
     * listaBecariosEscuela
     */
    public function listaBecariosEscuela(mixed $id_escuela = null, mixed $semestre = 7)
    {
        if (!$id_escuela) {
            return [];
        }

        return ListaBeca::where('id_escuela', $id_escuela)
            ->where('semestre', $semestre)
            ->where('captura', $this->captura_actual ?? null)
            ->orderBy('id_licenciatura')
            ->orderBy('apellido_paterno')
            ->orderBy('apellido_materno')
            ->orderBy('nombre')
            ->get()
            ->toArray();
    }

    /**
     * informeBecariosFuturos
     */
    public function informeBecariosFuturos(
        Request $request,
        mixed $informe = null,
        mixed $id_escuela = null
    ) {
        $ctx = $this->contexto();
        $nivel = $ctx['nivel'] ?? null;
        $id_entidad = $ctx['id_entidad'] ?? null;

        $licenciaturas = [2, 4, 6, 8, 13];
        $semestres = [4, 6, 8];

        $condiciones_alumnos = [];

        switch ($informe) {
            case 2:
                $licenciaturas = [2, 4, 6, 7, 8, 13];
                $semestres = [8];
                break;

            case 3:
                $licenciaturas = [2, 4, 6, 7, 8, 13];
                $semestres = [6];
                break;

            case 4:
                $licenciaturas = [2, 4, 6, 7, 8, 13];
                $semestres = [4];
                break;

            case 1:
            default:
                $licenciaturas = [2, 4, 6, 8, 13];
                $semestres = [4, 6, 8];
                $condiciones_alumnos[] = ['id_especialidad', 'NOT IN', [41, 42]];
                break;
        }

        $cabeceras = [''];
        $escuela = [];

        switch ($nivel) {
            case 2:
                $cabeceras[] = 'Escuela';

                if ($id_escuela) {
                    $escuelaObj = Escuela2::find($id_escuela);

                    if ($escuelaObj) {
                        $escuela[$escuelaObj->id] = $escuelaObj->escuela;
                    }
                } else {
                    $escuela = Escuela2::where('id_entidad', $id_entidad)
                        ->where('status', 'a')
                        ->where('unica', '<', 2)
                        ->pluck('escuela', 'id')
                        ->toArray();

                    $id_escuela = array_keys($escuela);
                }
                break;

            case 3:
            case 4:
                $escuela[] = $ctx['escuela'] ?? '';
                $id_escuela = $ctx['id_escuela'] ?? null;
                break;
        }

        $cabeceras[] = 'Alumno';
        $cabeceras[] = 'CURP';
        $cabeceras[] = 'Licenciatura';
        $cabeceras[] = 'Especialidad';
        $cabeceras[] = 'Semestre';

        $queryAlumnos = Historia::query();

        if (is_array($id_escuela)) {
            $queryAlumnos->whereIn('id_escuela', $id_escuela);
        } elseif ($id_escuela) {
            $queryAlumnos->where('id_escuela', $id_escuela);
        }

        $alumnos = $queryAlumnos->whereIn('semestre', $semestres)
            ->whereIn('id_licenciatura', $licenciaturas)
            ->where('status', 'i')
            ->where('captura', $this->captura_actual ?? null)
            ->orderBy('id_escuela')
            ->orderBy('semestre')
            ->orderBy('id_licenciatura')
            ->orderBy('id_especialidad')
            ->orderBy('apellido_paterno')
            ->orderBy('apellido_materno')
            ->orderBy('nombre')
            ->select(
                'id_escuela',
                'nombre',
                'apellido_paterno',
                'apellido_materno',
                'curp',
                'id_licenciatura',
                'id_especialidad',
                'semestre'
            )
            ->get();

        $licenciaturasMap = Licenciatura::pluck('licenciatura', 'id')->toArray();
        $especialidadesMap = ['0' => 'n/a'] + Especialidad::pluck('especialidad', 'id')->toArray();
        $anterior = true;

        return view('informes.informe_becarios_futuros', compact(
            'cabeceras',
            'alumnos',
            'escuela',
            'licenciaturasMap',
            'especialidadesMap',
            'anterior'
        ));
    }

    /**
     * informesBecarios
     */
    public function informesBecarios(mixed $id_escuela = null)
    {
        $ctx = $this->contexto();
        $anterior = false;

        if (!$id_escuela) {
            $id_escuela = $ctx['id_escuela'] ?? null;
        } else {
            $anterior = true;
        }

        $escuela = Escuela::where('id', $id_escuela)->first();
        $sostenimiento = $escuela->sostenimiento ?? '';
        $nivel = $ctx['nivel'] ?? null;

        $opcionesMenu = [
            [
                'informes',
                'Examen Junio 2010',
                route('informes.informeBecariosFuturos', [
                    'informe' => 1,
                    'id_escuela' => $id_escuela
                ]),
                0
            ]
        ];

        if ($sostenimiento == 'p' || $nivel == 2) {
            $opcionesMenu[] = [
                'informes',
                'Becados Ene-Jun 2010',
                route('informes.informeBecariosFuturos', [
                    'informe' => 2,
                    'id_escuela' => $id_escuela
                ]),
                0
            ];

            $opcionesMenu[] = [
                'informes',
                'Becados Sep-Dic 2010',
                route('informes.informeBecariosFuturos', [
                    'informe' => 3,
                    'id_escuela' => $id_escuela
                ]),
                0
            ];

            $opcionesMenu[] = [
                'informes',
                'Becados Sep-Dic 2011',
                route('informes.informeBecariosFuturos', [
                    'informe' => 4,
                    'id_escuela' => $id_escuela
                ]),
                0
            ];
        }

        return view('informes.informes_becarios', compact(
            'opcionesMenu',
            'anterior'
        ));
    }

    /**
     * listaCurp
     */
    public function listaCurp()
    {
        $ctx = $this->contexto();
        $this->validarAccesoInformeEscuela($ctx);
        $id_escuela = $ctx['id_escuela'] ?? null;

        $escuela = Escuela::with('entidad')->find($id_escuela);
        $escuela_key = $escuela->escuela_key ?? '';
        $title = 'Listado Alumnos, ' . $escuela_key;

        $alumnos = AlumnoC::where('id_escuela', $id_escuela)
            ->whereIn('status_curp', ['x'])
            ->whereIn('status_comparacion', [6, 7])
            ->orderBy('primer_apellido')
            ->orderBy('segundo_apellido')
            ->orderBy('nombre_c')
            ->orderBy('genero_c')
            ->orderBy('fecha_nacimiento_c')
            ->orderBy('entidad_nacimiento_c')
            ->get();

        $ancho = '720';

        return view('informes.lista_curp', compact(
            'alumnos',
            'title',
            'escuela',
            'ancho'
        ));
    }

    /**
     * listaCurpPer
     */
    public function listaCurpPer()
    {
        $ctx = $this->contexto();
        $this->validarAccesoInformeEscuela($ctx);
        $id_escuela = $ctx['id_escuela'] ?? null;

        $escuela = Escuela::with('entidad')->find($id_escuela);
        $escuela_key = $escuela->escuela_key ?? '';
        $title = 'Listado Personal, ' . $escuela_key;

        $personas = PersonalC::where('id_escuela', $id_escuela)
            ->whereIn('status_curp', ['x'])
            ->whereIn('status_comparacion', [6, 7])
            ->orderBy('primer_apellido')
            ->orderBy('segundo_apellido')
            ->orderBy('nombre_c')
            ->orderBy('genero_c')
            ->get();

        $ancho = '720';

        return view('informes.lista_curp_per', compact(
            'personas',
            'title',
            'escuela',
            'ancho'
        ));
    }

    /**
     * listadoAsignatura
     */
    public function listadoAsignatura()
    {
        $ctx = $this->contexto();
        $this->validarAccesoInformeEscuela($ctx);
        $id_escuela = $ctx['id_escuela'] ?? null;
        $modulo = $ctx['modulo'] ?? null;

        $escuela = Escuela::with('entidad')->find($id_escuela);

        $status = EscuelaStatus::where('id_escuela', $id_escuela)
            ->where('modulo', $modulo)
            ->first();

        $captura = $status->captura ?? null;

        $escuela_key = $escuela->escuela_key ?? '';
        $id_renapo = $escuela->entidad->id_renapo ?? '';

        $title = 'Asignaturas Doc., ' . $escuela_key;
        $encargados = $this->obtenerEncargados($id_escuela, $modulo, $id_renapo);

        $docentes = DB::select("
            SELECT
                Personal.id,
                Personal.nombre,
                Personal.apellido_paterno,
                Personal.apellido_materno,
                Personal.curp,
                Personal.genero,
                Personal.id_escuela,
                Personal.id_funcion,
                Personal.status,
                Docente.id AS docente_id,
                AsignaturaDocente.id AS asignatura_docente_id,
                AsignaturaDocente.id_docente,
                AsignaturaDocente.id_asignatura,
                Asignatura.curricular,
                Asignatura.asignatura,
                AsignaturaDocente.semestre,
                AsignaturaDocente.grupo,
                AsignaturaDocente.horas,
                cl.licenciatura
            FROM personal2 AS Personal
            JOIN docentes AS Docente
                ON Docente.id_personal = Personal.id
            JOIN asignaturas_docentes AS AsignaturaDocente
                ON AsignaturaDocente.id_docente = Docente.id_personal
            JOIN cat_asignaturas AS Asignatura
                ON AsignaturaDocente.id_asignatura = Asignatura.id
            JOIN cat_licenciaturas AS cl
                ON AsignaturaDocente.id_licenciatura = cl.id
            WHERE Personal.id_escuela = ?
                AND Personal.status = 'a'
            ORDER BY
                Personal.apellido_paterno,
                Personal.apellido_materno,
                Personal.curp DESC
        ", [$id_escuela]);

        $ancho = '720';

        return view('informes.listado_asignatura', compact(
            'title',
            'encargados',
            'escuela',
            'docentes',
            'ancho',
            'captura'
        ));
    }

    /**
     * listadoContra
     */
    public function listadoContra()
    {
        $ctx = $this->contexto();
        $this->validarAccesoInformeEscuela($ctx);
        $id_escuela = $ctx['id_escuela'] ?? null;
        $modulo = $ctx['modulo'] ?? null;

        $escuela = Escuela::with('entidad')->find($id_escuela);

        $status = EscuelaStatus::where('id_escuela', $id_escuela)
            ->where('modulo', $modulo)
            ->first();

        $captura = $status->captura ?? null;

        $escuela_key = $escuela->escuela_key ?? '';
        $id_renapo = $escuela->entidad->id_renapo ?? '';

        $title = 'Contrataciones Doc., ' . $escuela_key;
        $encargados = $this->obtenerEncargados($id_escuela, $modulo, $id_renapo);

        $docentes = DB::select("
            SELECT
                Personal.id,
                Personal.nombre,
                Personal.apellido_paterno,
                Personal.apellido_materno,
                cc.contratacion AS forma_contratacion,
                cc2.contratacion AS tiempo_contratacion,
                Personal.curp,
                Personal.genero,
                cn.nivel_estudio,
                cat.nombre AS categoria_nombre,
                Docente.titulo,
                cd.horas_grupo,
                cd.clave_contratacion
            FROM personal2 AS Personal
            JOIN docentes AS Docente
                ON Docente.id_personal = Personal.id
            JOIN contrataciones_docentes AS cd
                ON cd.id_personal = Personal.id
            JOIN cat_contrataciones AS cc
                ON cc.id = cd.forma_contratacion
            JOIN cat_contrataciones AS cc2
                ON cc2.id = cd.tiempo_contratacion
            JOIN cat_nivel_estudios AS cn
                ON cn.id = Docente.id_nivel_estudio
            LEFT JOIN cat_categorias AS cat
                ON cat.id = cd.categoria
            WHERE Personal.id_escuela = ?
                AND Personal.status = 'a'
                AND Personal.id_funcion IN ('1','2','3','4','5','6')
            ORDER BY
                Personal.apellido_paterno,
                Personal.apellido_materno,
                Personal.curp,
                cn.nivel_estudio DESC
        ", [$id_escuela]);

        $ancho = '720';

        return view('informes.listado_contra', compact(
            'title',
            'encargados',
            'escuela',
            'docentes',
            'ancho',
            'captura'
        ));
    }

    /**
     * listadoEgresados
     */
    public function listadoEgresados()
    {
        $ctx = $this->contexto();
        $this->validarAccesoInformeEscuela($ctx);
        $id_escuela = $ctx['id_escuela'] ?? null;
        $modulo = $ctx['modulo'] ?? null;

        $escuela = Escuela::with('entidad')->find($id_escuela);

        $status = EscuelaStatus::where('id_escuela', $id_escuela)
            ->where('modulo', $modulo)
            ->first();

        $captura = $status->captura ?? null;

        $escuela_key = $escuela->escuela_key ?? '';
        $id_renapo = $escuela->entidad->id_renapo ?? '';

        $title = 'Listado Egresados, ' . $escuela_key;
        $encargados = $this->obtenerEncargados($id_escuela, $modulo, $id_renapo);

        $docentes = DB::select("
            SELECT
                alumnos.numero_identificador,
                alumnos.nombre,
                alumnos.apellido_paterno,
                alumnos.apellido_materno,
                alumnos.curp,
                alumnos.genero,
                alumnos.edad,
                registro_egresados.nid,
                registro_egresados.id_escuela,
                registro_egresados.id_licenciatura,
                registro_egresados.status,
                registro_egresados.captura
            FROM alumnos
            JOIN registro_egresados
                ON alumnos.numero_identificador = registro_egresados.nid
            WHERE registro_egresados.status = 'x'
                AND registro_egresados.id_escuela = ?
            ORDER BY
                alumnos.apellido_paterno,
                alumnos.apellido_materno DESC
        ", [$id_escuela]);

        $ancho = '720';

        return view('informes.listado_egresados', compact(
            'title',
            'encargados',
            'escuela',
            'docentes',
            'ancho',
            'captura'
        ));
    }

    /**
     * Devuelve los encargados de una escuela:
     * enlace estatal, supervisor y capturista.
     */

    /**
     * Valida el acceso a los informes de una escuela.
     */
    protected function validarAccesoInformeEscuela(array $ctx): void
    {
        $nivel = (int) ($ctx['nivel'] ?? 0);
        $idEscuela = $ctx['id_escuela'] ?? null;
        $modulo = $ctx['modulo'] ?? null;

        if (!in_array($nivel, [1, 2, 3, 4, 6], true)) {
            abort(403, 'No tienes permiso para consultar este informe.');
        }

        if (!$idEscuela || !is_numeric($idEscuela)) {
            abort(403, 'No hay una escuela seleccionada para generar el informe.');
        }

        if ($nivel === 1) {
            $seleccionada = Escuela2::query()
                ->where('id', (int) $idEscuela)
                ->where('modulo', $modulo)
                ->where('status', 'a')
                ->where('unica', '<', 2)
                ->exists();

            if (!$seleccionada) {
                abort(403, 'La escuela seleccionada no está disponible para tu módulo.');
            }
        }

        $existe = Escuela::where('id', (int) $idEscuela)->exists();

        if (!$existe) {
            abort(403, 'La escuela seleccionada no existe en el catálogo de escuelas.');
        }
    }
    protected function obtenerEncargados(
        mixed $id_escuela,
        mixed $modulo,
        mixed $id_renapo
    ): array {
        $mapa = [];

        $filas = Usuario::where('id_escuela', $id_escuela)
            ->where('modulo', $modulo)
            ->orderBy('status', 'asc')
            ->orderBy('nombre', 'asc')
            ->select('nivel', 'nombre', 'status')
            ->get();

        $filasEnlace = Usuario::where('id_renapo', $id_renapo)
            ->where('modulo', $modulo)
            ->where('nivel', '2')
            ->orderBy('status', 'asc')
            ->orderBy('nombre', 'asc')
            ->select('nivel', 'nombre', 'status')
            ->get();

        foreach ($filas->concat($filasEnlace) as $fila) {
            $nivel = $fila->nivel;
            $nombre = trim((string) $fila->nombre);

            if (!isset($mapa[$nivel]) || $mapa[$nivel] === '') {
                $mapa[$nivel] = $nombre;
            }
        }

        $variables = [];

        if (!empty($mapa[2])) {
            $variables['enlace'] = $mapa[2];
        }

        if (!empty($mapa[3])) {
            $variables['supervisor'] = $mapa[3];
        }

        if (!empty($mapa[4])) {
            $variables['capturista'] = $mapa[4];
        }

        return $variables;
    }
}
