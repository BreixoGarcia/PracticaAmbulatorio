<?php
/**
 * Solo para usuarios con rol "paciente". Siempre trabaja con el
 * paciente de la sesión (nunca se recibe su id por la petición).
 *
 * GET  ?accion=resumen (por defecto) perfil + citas + consultas + medicación + médicos
 * GET  ?accion=perfil  datos personales
 * GET  ?accion=citas   próximas citas
 * GET  ?accion=consultas  consultas pasadas (id y fecha)
 * GET  ?accion=consulta&id=N  detalle de una consulta propia + recetas
 * GET  ?accion=medicacion medicación actual
 * GET  ?accion=medicos  médicos que le tratan
 * POST (accion=pedir_cita) Campos: id_medico, fecha, sintomatologia (opcional)
 */

require_once __DIR__ . '/../../APP/respuestas.php';
require_once __DIR__ . '/../../APP/conexion.php';
require_once __DIR__ . '/../../APP/sesiones.php';
require_once __DIR__ . '/../../APP/pacientes.php';
require_once __DIR__ . '/../../APP/medicamentos.php';

//sesión y rol obligatorios
$usuario    = exigir_sesion('paciente');
$idPaciente = $usuario['id'];
$hoy        = date('Y-m-d');

$metodo = $_SERVER['REQUEST_METHOD'];

/* GET: consultas */
if ($metodo === 'GET') {
    $accion = $_GET['accion'] ?? 'resumen';

    switch ($accion) {
        case 'resumen':
            responder_exito([
                'paciente'   => obtener_paciente($pdo, $idPaciente),
                'citas'      => obtener_proximas_citas($pdo, $idPaciente, $hoy),
                'consultas'  => obtener_consultas_pasadas($pdo, $idPaciente),
                'medicacion' => obtener_medicacion_activa($pdo, $idPaciente, $hoy),
                'medicos'    => obtener_medicos_del_paciente($pdo, $idPaciente),
            ]);
            break;

        case 'perfil':
            responder_exito(obtener_paciente($pdo, $idPaciente));
            break;

        case 'citas':
            responder_exito(obtener_proximas_citas($pdo, $idPaciente, $hoy));
            break;

        case 'consultas':
            responder_exito(obtener_consultas_pasadas($pdo, $idPaciente));
            break;

        case 'consulta':
            $idConsulta = entero_positivo($_GET['id'] ?? null);
            if ($idConsulta === null) {
                responder_error('Falta el parámetro id o no es válido', 400);
            }
            // Solo se devuelve si la consulta es del paciente de la sesión
            $consulta = obtener_consulta_de_paciente($pdo, $idConsulta, $idPaciente);
            if ($consulta === null) {
                responder_error('Consulta no encontrada', 404);
            }
            $consulta['recetas'] = obtener_recetas_consulta($pdo, $idConsulta);
            responder_exito($consulta);
            break;

        case 'medicacion':
            responder_exito(obtener_medicacion_activa($pdo, $idPaciente, $hoy));
            break;

        case 'medicos':
            responder_exito(obtener_medicos_del_paciente($pdo, $idPaciente));
            break;

        default:
            responder_error('Acción no reconocida', 400);
    }
}

/* POST: pedir cita */
exigir_metodo('POST');

$datos = obtener_datos_post();
$accion = $datos['accion'] ?? ($_GET['accion'] ?? 'pedir_cita');
if ($accion !== 'pedir_cita') {
    responder_error('Acción no reconocida', 400);
}

// 1) Recibir los datos
$idMedico = entero_positivo($datos['id_medico'] ?? null);
$fecha    = obtener_texto($datos, 'fecha');
$sintomas = obtener_texto($datos, 'sintomatologia'); // opcional

// 2) Validar el formato de los datos
$errores = [];
if ($idMedico === null) {
    $errores[] = 'Debes indicar un médico válido';
}
if ($error = validar_fecha_cita($fecha, '+30 days', '30 días')) {
    $errores[] = $error;
}
if ($error = validar_texto($sintomas, 'sintomatologia', false, 2000)) {
    $errores[] = $error;
}
if ($errores) {
    responder_error('Los datos de la cita no son válidos', 422, $errores);
}

// 3) El médico debe tratar a este paciente
if (!medico_trata_paciente($pdo, $idMedico, $idPaciente)) {
    responder_error('Ese médico no trata a este paciente', 403, ['El médico seleccionado no te trata']);
}

// 4) Todo correcto: registramos la cita como pendiente
$idCita = registrar_cita($pdo, $idPaciente, $idMedico, $fecha, $sintomas);
responder_exito(['id_cita' => $idCita], 'Cita registrada como pendiente', 201);
