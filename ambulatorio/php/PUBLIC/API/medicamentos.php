<?php
/**
 * Requiere sesión (médico o paciente).
 *
 * GET  ?accion=catalogo                       listado de medicamentos disponibles
 * GET  ?accion=consulta&id_consulta=N         recetas de una consulta
 *                                             (médico dueño o paciente de la consulta)
 * GET  ?accion=activa[&id_paciente=N]         medicación activa. El paciente ve la
 *                                             suya; el médico, la de un paciente que trate
 * POST accion=validar (solo médico) comprueba una lista de medicamentos sin guardarla.
 *      Campo: medicamentos = lista de { medicamento, cantidad, frecuencia, dias, cronica }
 */

require_once __DIR__ . '/../../APP/respuestas.php';
require_once __DIR__ . '/../../APP/conexion.php';
require_once __DIR__ . '/../../APP/sesiones.php';
require_once __DIR__ . '/../../APP/pacientes.php';
require_once __DIR__ . '/../../APP/consultas.php';
require_once __DIR__ . '/../../APP/medicamentos.php';

// Cualquier usuario identificado (se comprueba el rol en cada acción)
$usuario = exigir_sesion();
$hoy     = date('Y-m-d');

$metodo = $_SERVER['REQUEST_METHOD'];

/* GET */
if ($metodo === 'GET') {
    $accion = $_GET['accion'] ?? 'catalogo';

    switch ($accion) {
        case 'catalogo':
            responder_exito(obtener_catalogo($pdo));
            break;

        case 'consulta':
            $idConsulta = entero_positivo($_GET['id_consulta'] ?? null);
            if ($idConsulta === null) {
                responder_error('Falta id_consulta o no es válido', 400);
            }
            // Permisos: la consulta debe ser del médico o del paciente identificado
            if ($usuario['rol'] === 'medico') {
                $permitido = consulta_pertenece_a_medico($pdo, $idConsulta, $usuario['id']);
            } else {
                $permitido = consulta_pertenece_a_paciente($pdo, $idConsulta, $usuario['id']);
            }
            if (!$permitido) {
                responder_error('No tienes acceso a las recetas de esta consulta', 403);
            }
            responder_exito(obtener_recetas_consulta($pdo, $idConsulta));
            break;

        case 'activa':
            if ($usuario['rol'] === 'paciente') {
                // El paciente solo puede ver SU medicación
                $idPaciente = $usuario['id'];
            } else {
                // El médico debe indicar un paciente al que trate
                $idPaciente = entero_positivo($_GET['id_paciente'] ?? null);
                if ($idPaciente === null) {
                    responder_error('Falta id_paciente o no es válido', 400);
                }
                if (!medico_trata_paciente($pdo, $usuario['id'], $idPaciente)) {
                    responder_error('No tratas a este paciente', 403);
                }
            }
            responder_exito(obtener_medicacion_activa($pdo, $idPaciente, $hoy));
            break;

        default:
            responder_error('Acción no reconocida', 400);
    }
}

/* POST: validar */
exigir_metodo('POST');

if ($usuario['rol'] !== 'medico') {
    responder_error('Solo los médicos pueden validar recetas', 403);
}

$datos  = obtener_datos_post();
$accion = $datos['accion'] ?? ($_GET['accion'] ?? 'validar');
if ($accion !== 'validar') {
    responder_error('Acción no reconocida', 400);
}

$lista = $datos['medicamentos'] ?? [];
if (is_string($lista)) {
    $lista = $lista === '' ? [] : json_decode($lista, true);
}
if (!is_array($lista)) {
    responder_error('El campo medicamentos debe ser una lista', 422, ['medicamentos no válido']);
}

$resultado = validar_recetas($pdo, $lista);
if ($resultado['errores']) {
    responder_error('Hay medicamentos no válidos', 422, $resultado['errores']);
}
responder_exito($resultado['recetas'], 'Medicamentos válidos');
