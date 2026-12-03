<?php

use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\DirectorioController;
use App\Http\Controllers\Admin\UsuarioController;
use App\Http\Controllers\AlumnosController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\BusquedaEscuelasController;
use App\Http\Controllers\ConsultaPersonalController;
use App\Http\Controllers\ConsultasController;
use App\Http\Controllers\ConsultasHistoricoController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InformesController;
use App\Http\Controllers\PersonalController;
use App\Http\Controllers\sibenController;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Route;

// ─── Rutas públicas ──────────────────────────────────────────────────────────

// Página principal pública (no requiere login)
Route::get('/', fn () => view('layouts.home'))->name('home');

// Login
Route::get('/login', [LoginController::class, 'showForm'])->name('login');
Route::post('/login', [LoginController::class, 'login']);

// ─── 2FA (público con guardia interna) ───────────────────────────────────────
// El usuario aún NO está autenticado cuando llega aquí
Route::get('/2fa/verificar', [TwoFactorController::class, 'showVerifyForm'])->name('2fa.verificar');
Route::post('/2fa/verificar', [TwoFactorController::class, 'verify'])->name('2fa.verificar.post');

// Configuración 2FA: accesible con sesión pendiente o sesión autenticada
// La guardia fina está en TwoFactorController@showSetup y @enable
Route::get('/2fa/configurar', [TwoFactorController::class, 'showSetup'])->name('2fa.configurar');
Route::post('/2fa/configurar', [TwoFactorController::class, 'enable'])->name('2fa.configurar.post');

// ─── Rutas Públicas (Sin inicio de sesión) ───────────────────────────────────
Route::prefix('siben/busqueda-escuelas')->group(function () {
    Route::get('/', [BusquedaEscuelasController::class, 'index'])->name('siben.busqueda_escuelas.index');
    Route::get('/busqueda', [BusquedaEscuelasController::class, 'busqueda'])->name('siben.busqueda_escuelas.busqueda');
    Route::match(['get', 'post'], '/resultado', [BusquedaEscuelasController::class, 'resultadoBusqueda'])->name('siben.busqueda_escuelas.resultado');
    Route::match(['get', 'post'], '/detalles/{id_escuela?}', [BusquedaEscuelasController::class, 'detallesEscuela'])->name('siben.busqueda_escuelas.detalles');
});

// Imágenes en resources/images/ (fuera de public/) — asset() no las alcanza
Route::get('/images/{filename}', function (string $filename) {
    $path = resource_path('images/'.$filename);
    if (! file_exists($path)) {
        abort(404);
    }

    return Response::file($path);
})->where('filename', '[a-zA-Z0-9._\-]+')->name('imagen');

Route::get('/busquedaEscuelas/busqueda', [BusquedaEscuelasController::class, 'busqueda'])
    ->name('escuelas.busqueda');

Route::get('/busquedaEscuelas/resultado', [BusquedaEscuelasController::class, 'resultado'])
    ->name('escuelas.resultado');

Route::view('/pages/masinformacion', 'layouts.pages.masinformacion')
    ->name('pages.masinformacion');

Route::view('/pages/estadisticasrecientes', 'layouts.pages.estadisticasrecientes')
    ->name('pages.estadisticasrecientes');

// ─── Rutas protegidas (requieren sesión activa) ───────────────────────────────

Route::middleware(['auth', 'no.cache'])->group(function () {

    // Logout protegido por sesión + CSRF
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

    // Dashboard principal
    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->middleware('siben.restricciones')->name('dashboard');

    // Cambiar captura (solo nivel 1)
    Route::prefix('siben')->name('siben.')->middleware('nivel:1')->group(function () {
        Route::get('/captura/{id_entidad?}/{modulo?}', [DashboardController::class, 'captura'])
            ->name('captura');
        Route::post('/captura/cambiar', [DashboardController::class, 'cambiaCaptura'])
            ->name('cambia_captura');
    });

    // ── Núcleo SIBEN y módulos migrados ─────────────────────────────────────
    // El middleware reproduce las restricciones heredadas para Licenciaturas
    // niveles 3/4. Se limita a estas rutas; no afecta administración ni 2FA.
    Route::middleware('siben.restricciones')->group(function () {
        Route::prefix('siben')->name('siben.')->group(function () {
            Route::get('/', [DashboardController::class, 'index'])->name('index');
            Route::get('/archivos', [DashboardController::class, 'archivos'])->name('archivos');
            Route::get('/datos-generales', [DashboardController::class, 'menuDatos'])->name('menu_datos');

            // Datos generales de la escuela
            Route::get('/datos-escuela', [DashboardController::class, 'datosEscuela'])->name('datosEscuela');
            Route::get('/edita-adicionales', [DashboardController::class, 'editaAdicionales'])->name('editaAdicionales');
            Route::post('/guarda-escuela', [DashboardController::class, 'guardaEscuela'])->name('guardaEscuela');

            // Domicilio
            Route::get('/domicilio-escuela', [DashboardController::class, 'domicilioEscuela'])->name('domicilioEscuela');
            Route::get('/edita-escuela', [DashboardController::class, 'editaEscuela'])->name('editaEscuela');
            Route::get('/edita-domicilio', [DashboardController::class, 'editaDomicilio'])->name('editaDomicilio');
            Route::post('/guarda-domicilio', [DashboardController::class, 'guardaDomicilio'])->name('guardaDomicilio');
            Route::post('/localidades', [DashboardController::class, 'loc'])->name('loc');

            // Infraestructura
            Route::get('/estructura-escuela/{opc?}', [DashboardController::class, 'estructuraEscuela'])->name('estructuraEscuela');
            Route::get('/edita-estructura', [DashboardController::class, 'editaEstructura'])->name('editaEstructura');
            Route::post('/guarda-estructura', [DashboardController::class, 'guardaEstructura'])->name('guardaEstructura');

            // Fotografías
            Route::get('/imagenes-escuela', [DashboardController::class, 'imagenEscuela'])->name('imagenEscuela');
            Route::post('/sube-imagen/{id}', [DashboardController::class, 'subeImagen'])->whereNumber('id')->name('subeImagen');
            Route::post('/borra-imagen/{id}', [DashboardController::class, 'borraImagen'])->whereNumber('id')->name('borraImagen');

            // Directivos
            Route::get('/directores-escuela/{opc?}', [DashboardController::class, 'directoresEscuela'])->name('directoresEscuela');
            Route::get('/edita-coordinadores', [DashboardController::class, 'editaCoordinadores'])->name('editaCoordinadores');
            Route::post('/guarda-coordinadores', [DashboardController::class, 'guardaCoordinadores'])->name('guardaCoordinadores');
            Route::get('/busqueda-director', [DashboardController::class, 'busquedaDirector'])->name('busquedaDirector');
            Route::post('/guarda-director/{id}', [DashboardController::class, 'guardaDirector'])->whereNumber('id')->name('guardaDirector');
            Route::post('/desactiva-director/{id}', [DashboardController::class, 'desactivaDirector'])
                ->whereNumber('id')
                ->name('desactivaDirector');

            Route::get('/listados', [DashboardController::class, 'listados'])
                ->middleware('nivel:2,3,4,6')
                ->name('listados');

            Route::get('/parametros', [DashboardController::class, 'parametros'])->name('parametros');
            Route::get('/usuarios', [DashboardController::class, 'listaUsuarios'])->name('lista_usuarios');
            Route::get('/prueba-verhoeff', [DashboardController::class, 'pruebaVerhoeff'])->name('prueba_verhoeff');
            Route::get('/avance-alumnos', [DashboardController::class, 'avanceAlumnos'])->name('avance_alumnos');
            Route::get('/avance-personal', [DashboardController::class, 'avancePersonal'])->name('avance_personal');
            Route::get('/supervisores', [DashboardController::class, 'supervisores'])->name('supervisores');
            Route::get('/directores', [DashboardController::class, 'directores'])->name('directores');
            Route::get('/editar-usuario', [DashboardController::class, 'editaUsuario'])->name('edita_usuario');
        });
    });

    // ── Módulo de Alumnos ────────────────────────────────────────────────────

    Route::get('/admin/alumnos', [AlumnosController::class, 'index'])
        ->name('alumnos.index');

    Route::get('/alumnos/escuelas', [AlumnosController::class, 'listaEscuelas'])
        ->name('alumnos.listaEscuelas');

    Route::post('/alumnos/escuela/seleccionar', [AlumnosController::class, 'setIdEscuela'])
        ->name('alumnos.setIdEscuela');

    Route::get('/alumnos/busqueda/{opc}/{id_escuela?}', [AlumnosController::class, 'busquedaAlumnos'])
        ->name('alumnos.busquedaAlumnos');

    Route::post('/alumnos/listas/{opc}/{id_escuela?}', [AlumnosController::class, 'listasAlumnos'])
        ->name('alumnos.listasAlumnos');

    Route::match(['get', 'post'], '/alumnos/reinscribir', [AlumnosController::class, 'reinscribirAlumnos'])
        ->name('alumnos.reinscribirAlumnos');

    Route::match(['get', 'post'], '/alumnos/editar', [AlumnosController::class, 'actualizarAlumno'])
        ->name('alumnos.actualizarAlumno');

    Route::get('/alumnos/altas/opciones', [AlumnosController::class, 'opcionesAltaAlumno'])
        ->name('alumnos.opcionesAltaAlumno');

    Route::match(['get', 'post'], '/alumnos/altas', [AlumnosController::class, 'altaAlumno'])
        ->name('alumnos.altaAlumno');

    // ── RUTAS AJAX PARA FORMULARIOS Y CASCADAS DE ALUMNOS ────────────────────
    Route::post('/alumnos/especialidadOpciones', [AlumnosController::class, 'especialidadOpciones'])
        ->name('alumnos.especialidadOpciones');
    Route::post('/alumnos/modalidadOpciones', [AlumnosController::class, 'modalidadOpciones'])
        ->name('alumnos.modalidadOpciones');
    Route::post('/alumnos/turnoOpciones', [AlumnosController::class, 'turnoOpciones'])
        ->name('alumnos.turnoOpciones');

    Route::post('/alumnos/municipiosBachilleratos', [AlumnosController::class, 'municipiosBachilleratos'])
        ->name('alumnos.municipiosBachilleratos');
    Route::post('/alumnos/bachilleratoOpciones', [AlumnosController::class, 'bachilleratoOpciones'])
        ->name('alumnos.bachilleratoOpciones');
    Route::post('/alumnos/municipiosNacimiento', [AlumnosController::class, 'municipiosNacimiento'])
        ->name('alumnos.municipiosNacimiento');
    Route::post('/alumnos/municipiosNacimiento3', [AlumnosController::class, 'municipiosNacimiento3'])
        ->name('alumnos.municipiosNacimiento3');
    Route::post('/alumnos/municipiosNacimiento5', [AlumnosController::class, 'municipiosNacimiento5'])
        ->name('alumnos.municipiosNacimiento5');
    Route::post('/alumnos/municipiosNacimiento6', [AlumnosController::class, 'municipiosNacimiento6'])
        ->name('alumnos.municipiosNacimiento6');
    Route::post('/alumnos/renglonesAlta', [AlumnosController::class, 'renglonesAlta'])
        ->name('alumnos.renglonesAlta');
    Route::post('/alumnos/actualizaRenglon', [AlumnosController::class, 'actualizaRenglon'])
        ->name('alumnos.actualizaRenglon');

    Route::get('/alumnos/cambio-escuela', [AlumnosController::class, 'opcionCambioEscuela'])
        ->name('alumnos.opcionCambioEscuela');

    Route::match(['get', 'post'], '/alumnos/cambio-escuela/alumnos', [AlumnosController::class, 'alumnoCambioEscuela'])
        ->name('alumnos.alumnoCambioEscuela');

    Route::post('/alumnos/cambio-escuela/guardar', [AlumnosController::class, 'cambioEscuela'])
        ->name('alumnos.cambioEscuela');

    Route::get('/alumnos/bajas/definitiva', [AlumnosController::class, 'bajasDefinitiva'])
        ->name('alumnos.bajasDefinitiva');

    // ── Consultas Histórico ──────────────────────────────────────────────────
    Route::prefix('consultas-historico')->name('consultas_historico.')->group(function () {
        Route::middleware('nivel:1')->group(function () {
            Route::match(['get', 'post'], '/admin', [ConsultasHistoricoController::class, 'adminFormulario'])
                ->name('admin.form');
            Route::match(['get', 'post'], '/admin/buscar', [ConsultasHistoricoController::class, 'adminBuscar'])
                ->name('admin.buscar');
            Route::get('/admin/escuelas/{id_entidad}', [ConsultasHistoricoController::class, 'adminEscuelasPorEntidad'])
                ->whereNumber('id_entidad')
                ->name('admin.escuelas');
        });

        Route::middleware('nivel:2,3,4')->group(function () {
            Route::match(['get', 'post'], '/individual', [ConsultasHistoricoController::class, 'usuarioIndividualFormulario'])
                ->name('usuario.individual.form');
            Route::match(['get', 'post'], '/individual/buscar', [ConsultasHistoricoController::class, 'usuarioIndividualBuscar'])
                ->name('usuario.individual.buscar');

            Route::match(['get', 'post'], '/global', [ConsultasHistoricoController::class, 'usuarioGlobalFormulario'])
                ->name('usuario.global.form');
            Route::match(['get', 'post'], '/global/buscar', [ConsultasHistoricoController::class, 'usuarioGlobalBuscar'])
                ->name('usuario.global.buscar');
        });

        Route::middleware('nivel:1,2,3,4')->get('/detalle/{nid}', [ConsultasHistoricoController::class, 'detalle'])
            ->name('detalle');
    });

    // ── Consulta Personal ────────────────────────────────────────────────────
    Route::prefix('consultas-personal')->name('consultas_personal.')->middleware('nivel:1,2,3,4')->group(function () {
        Route::match(['get', 'post'], '/', [ConsultaPersonalController::class, 'formulario'])
            ->name('formulario');
        Route::match(['get', 'post'], '/buscar', [ConsultaPersonalController::class, 'buscar'])
            ->name('buscar');
        Route::get('/escuelas/{id_entidad}', [ConsultaPersonalController::class, 'escuelasPorEntidad'])
            ->whereNumber('id_entidad')
            ->name('escuelas');
        Route::get('/detalle/{id}', [ConsultaPersonalController::class, 'detalle'])
            ->whereNumber('id')
            ->name('detalle');
    });

    // Alias heredado con la misma URL del sistema viejo: /consultasHistorico/detalleAlumno/{nid}
    // Lo usa sibenController::consultaAlumnos() para el botón "Detalle".
    Route::middleware('nivel:1,2,3,4')->match(['get', 'post'], '/consultasHistorico/detalleAlumno/{nid?}', [ConsultasHistoricoController::class, 'detalle'])
        ->name('consultasHistoricos.detalleAlumno');

    Route::get('/personal', [PersonalController::class, 'menu'])->name('personal.menu');

    // Panel Personal (niveles 3 y 4)
    Route::prefix('personal')->name('personal.panel.')->middleware('nivel:3,4')->group(function () {
        Route::match(['get', 'post'], '/index', [PersonalController::class, 'panelIndex'])->name('index');
        Route::get('/jubilados', [PersonalController::class, 'panelJubilados'])->name('jubilados');
        Route::post('/jubilados/reactivar', [PersonalController::class, 'panelReactivar'])->name('reactivar');

        Route::middleware('nivel:4')->group(function () {
            Route::get('/agrega', [PersonalController::class, 'panelAgrega'])->name('agrega');
            Route::post('/agrega/formulario', [PersonalController::class, 'panelAgrega2'])->name('agrega2');
            Route::post('/agrega/guardar', [PersonalController::class, 'panelGuardar'])->name('guardar');

            Route::match(['get', 'post'], '/jubilacion', [PersonalController::class, 'panelJubilacion'])->name('jubilacion');
            Route::get('/jubilacion/{id}/tipo', [PersonalController::class, 'panelJubilar'])->whereNumber('id')->name('jubilar');
            Route::post('/jubilacion/guardar', [PersonalController::class, 'panelGuardarBaja'])->name('guardarBaja');

            Route::post('/status', [PersonalController::class, 'panelCambiarStatus'])->name('status');
        });

        Route::middleware('nivel:3')->group(function () {
            Route::get('/editar/{id}', [PersonalController::class, 'panelEdita'])->whereNumber('id')->name('edita');
            Route::post('/editar/actualizar', [PersonalController::class, 'panelActualizar'])->name('actualizar');
        });
    });

    // ── Informes existentes ──────────────────────────────────────────────────
    Route::get('/informes/estadisticas', [InformesController::class, 'estadisticas'])
        ->name('informes.estadisticas');

    Route::get('/informes/informe-nacional', [InformesController::class, 'informeNacional'])
        ->name('informes.informe_nacional');

    Route::get('/informes/directorio', [InformesController::class, 'directorio'])
        ->name('informes.directorio');

    Route::get('/informes/estadistica-alumnos', [InformesController::class, 'estadisticaAlumnos'])
        ->name('informes.estadistica_alumnos');

    Route::get('/informes/estadistica-docentes', [InformesController::class, 'estadisticaDocentes'])
        ->name('informes.estadistica_docentes');

    Route::get('/informes/estadistica-personal', [InformesController::class, 'estadisticaPersonal'])
        ->name('informes.estadistica_personal');

    // ── Informes de escuelas (solo administrador, nivel 1) ──────────────
    Route::middleware('nivel:1')->prefix('consultas')->name('consultas.')->group(function () {

        Route::get('/escuelas', [ConsultasController::class, 'listaEscuelas'])
            ->name('escuelas');

        Route::get('/listados', [ConsultasController::class, 'listados'])
            ->name('listados');
    });

    // ── Listados oficiales e informativos (niveles 2, 3, 4 y 6) ──────────────
    Route::middleware('nivel:1,2,3,4,6')->group(function () {

        Route::get('/informes/listado-alumnos', [InformesController::class, 'listadoAlumnos'])
            ->name('informes.listado_alumnos');

        Route::get('/informes/listado-docentes', [InformesController::class, 'listadoDocentes'])
            ->name('informes.listado_docentes');

        Route::get('/informes/listado-personal', [InformesController::class, 'listadoPersonal'])
            ->name('informes.listado_personal');

        Route::get('/informes/datos-escuela', [InformesController::class, 'datosEscuela'])
            ->name('informes.datos_escuela');

        Route::get('/informes/listado-asignatura', [InformesController::class, 'listadoAsignatura'])
            ->name('informes.listado_asignatura');

        Route::get('/informes/listado-contra', [InformesController::class, 'listadoContra'])
            ->name('informes.listado_contra');

        Route::get('/informes/listado-egresados', [InformesController::class, 'listadoEgresados'])
            ->name('informes.listado_egresados');
        Route::get('/informes/lista-curp', [InformesController::class, 'listaCurp'])
            ->name('informes.lista_curp');

        Route::get('/informes/lista-curp-personal', [InformesController::class, 'listaCurpPer'])
            ->name('informes.lista_curp_personal');
    });

    // Desactivar 2FA (bloqueado por política, requiere sesión para mostrar mensaje en flujo normal)
    Route::post('/2fa/desactivar', [TwoFactorController::class, 'disable'])->name('2fa.desactivar');

    // ── Stop impersonating ────────────────────────────────────────────────────
    // FUERA del grupo nivel:1 porque la ejecuta el usuario suplantado (nivel 2, 3, 4...)
    // Solo requiere tener sesión activa. El controlador verifica internamente
    // que haya una suplantación activa antes de hacer cualquier cosa.
    Route::post('/admin/stop-impersonating', [TwoFactorController::class, 'stopImpersonating'])
        ->name('admin.stop.impersonating');

    // ── Admin (solo nivel 1) ──────────────────────────────────────────────────
    // Directorio (línea de mando): nivel 1 todas las entidades; nivel 2 solo la suya.
    Route::prefix('directorio-gestion')->name('directorio.gestion.')->middleware('nivel:1,2')->group(function () {
        Route::get('/', [DirectorioController::class, 'index'])->name('index');
        Route::get('/exportar-excel', [DirectorioController::class, 'exportarExcel'])->name('exportar');
        Route::patch('/{directorio}/jerarquia', [DirectorioController::class, 'moverJerarquia'])->name('jerarquia');
        Route::delete('/{directorio}', [DirectorioController::class, 'eliminar'])->middleware('nivel:1')->name('eliminar');
    });

    Route::prefix('admin')->name('admin.')->middleware('nivel:1')->group(function () {

        Route::get('/alumnos/curp', [AdminController::class, 'consultaCurpAlumno'])
            ->name('alumnos.curp');

        // Panel de administración (nivel 1)
        Route::get('/', [AdminController::class, 'index'])
            ->name('index');

        Route::get('/alumnos/alta', [AdminController::class, 'agregaAlumno'])
            ->name('alumnos.alta');

        Route::get('/alumnos/escuelas', [AdminController::class, 'listaEscuelasAlumno'])
            ->name('alumnos.escuelas');

        Route::get('/alumnos/oferta', [AdminController::class, 'listaOfertaAlumno'])
            ->name('alumnos.oferta');

        Route::post('/alumnos/guardar', [AdminController::class, 'guardarAlumno'])
            ->name('alumnos.guardar');

        // Edición de alumnos
        Route::get('/alumnos/busqueda', [AdminController::class, 'busquedaAlumno'])
            ->name('alumnos.busqueda');

        Route::get('/alumnos/lista', [AdminController::class, 'listaAlumnosEdicion'])
            ->name('alumnos.lista');

        Route::get('/alumnos/editar/{nid}', [AdminController::class, 'editaAlumnoEdicion'])
            ->name('alumnos.editar');

        Route::post('/alumnos/actualizar', [AdminController::class, 'actualizaAlumno'])
            ->name('alumnos.actualizar');

        Route::get('/personal/alta', [AdminController::class, 'agregaPersonal'])
            ->name('personal.alta');

        Route::get('/personal/escuelas', [AdminController::class, 'listaEscuelas'])
            ->name('personal.escuelas');

        Route::post('/personal/guardar', [AdminController::class, 'guardaAgregacion'])
            ->name('personal.guardar');

        Route::get('/usuarios', [UsuarioController::class, 'lista'])
            ->name('usuarios.index');

        Route::get('/usuarios/crear', [UsuarioController::class, 'create'])
            ->name('usuarios.create');

        Route::post('/usuarios', [UsuarioController::class, 'store'])
            ->name('usuarios.store');

        Route::get('/usuarios/{usuario}/editar', [UsuarioController::class, 'edit'])
            ->name('usuarios.edit');

        Route::put('/usuarios/{usuario}', [UsuarioController::class, 'update'])
            ->name('usuarios.update');

        Route::patch('/usuarios/{usuario}/status', [UsuarioController::class, 'toggleStatus'])
            ->name('usuarios.toggle');

        Route::patch('/usuarios/status-masivo', [UsuarioController::class, 'toggleStatusMasivo'])
            ->name('usuarios.toggle.masivo');

        Route::patch('/usuarios/{usuario}/nombre', [UsuarioController::class, 'cambiarNombre'])
            ->name('usuarios.nombre');

        Route::patch('/usuarios/{usuario}/2fa', [UsuarioController::class, 'reset2fa'])
            ->name('usuarios.reset2fa');

        Route::get('/personal/busqueda', [AdminController::class, 'busquedaPersonal'])
            ->name('personal.busqueda');

        Route::get('/personal/lista', [AdminController::class, 'listaPersonal'])
            ->name('personal.lista');

        Route::get('/personal/jubilacion', [AdminController::class, 'jubilacion'])
            ->name('personal.jubilacion');

        Route::get('/personal/jubilacion/lista', [AdminController::class, 'listaPersonalJubilacion'])
            ->name('personal.jubilacion.lista');

        Route::post('/personal/status', [AdminController::class, 'cambiaStatus'])
            ->name('personal.status');

        Route::get('/personal/editar/{id}', [AdminController::class, 'editaPersonal'])
            ->name('personal.editar');

        Route::post('/personal/actualizar', [AdminController::class, 'guardaEdicion'])
            ->name('personal.actualizar');

        Route::post('/personal/jubilacion/guardar', [AdminController::class, 'guardarJubilacion'])
            ->name('personal.jubilacion.guardar');

        Route::get('/personal/jubilados', [AdminController::class, 'jubilados'])
            ->name('personal.jubilados');

        Route::get('/personal/jubilados/lista', [AdminController::class, 'listaPersonalJubilado'])
            ->name('personal.jubilados.lista');

        Route::post('/personal/jubilados/activar', [AdminController::class, 'activarJubilado'])
            ->name('personal.jubilados.activar');

        // Solo el admin puede INICIAR una suplantación
        Route::post('/impersonate/{usuarioId}', [TwoFactorController::class, 'impersonate'])
            ->name('impersonate');

    });

});
