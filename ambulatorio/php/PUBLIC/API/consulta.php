<?php
/**
 * Solo para usuarios con rol "medico". Cada médico solo accede a
 * sus propias consultas.
 *
 * GET  ?accion=detalle&id=N (por defecto) médico, paciente, fecha, síntomas,
 *                              diagnóstico, estado y recetas de la consulta
 * GET  ?accion=especialistas  listado del resto de médicos (para derivar)
 *
 * POST registrar el resultado de una consulta pendiente de hoy.
 *   Acepta formulario o JSON. Campos:
 *     id_consulta (obligatorio)
 *     diagnostico (obligatorio)
 *     sintomatologia (opcional; si no se envía se mantiene la actual)
 *     medicamentos (opcional) lista de
 *                     { medicamento, cantidad, frecuencia, dias, cronica }
 *     derivacion (opcional) { id_medico, fecha, motivo }
 *   Si se usa formulario, medicamentos y derivacion se envían como texto JSON.
 */

require_once __DIR__ . '/../../APP/respuestas.php';
require_once __DIR__ . '/../../APP/conexion.php';
require_once __DIR__ . '/../../APP/sesiones.php';
require_once __DIR__ . '/../../APP/consultas.php';
require_once __DIR__ . '/../../APP/medicos.php';
require_once __DIR__ . '/../../APP/medicamentos.php';

//sesión y rol obligatorios
$usuario  = exigir_sesion('medico');
$idMedico = $usuario['id'];
$hoy      = date('Y-m-d');

$metodo = $_SERVER['REQUEST_METHOD'];

/* GET */
if ($metodo === 'GET') {
    $accion = $_GET['accion'] ?? 'detalle';

    if ($accion === 'especialistas') {
        responder_exito(obtener_otros_medicos($pdo, $idMedico));
    }

    if ($accion !== 'detalle') {
        responder_error('Acción no reconocida', 400);
    }

    $idConsulta = entero_positivo($_GET['id'] ?? null);
    if ($idConsulta === null) {
        responder_error('Falta el parámetro id o no es válido', 400);
    }

    $consulta = obtener_consulta($pdo, $idConsulta);
    if ($consulta === null) {
        responder_error('Consulta no encontrada', 404);
    }
    // La consulta debe pertenecer al médico autenticado
    if ((int) $consulta['id_medico'] !== $idMedico) {
        responder_error('Esta consulta no te pertenece', 403);
    }

    $consulta['recetas'] = obtener_recetas_consulta($pdo, $idConsulta);
    // El cliente puede usar este indicador para habilitar o no el formulario
    $consulta['puede_registrarse'] = ($consulta['estado'] === 'pendiente' && $consulta['fecha'] === $hoy);
    responder_exito($consulta);
}

/* POST: registrar */
exigir_metodo('POST');

$datos = obtener_datos_post();

// 1) Identificar la consulta y comprobar que es de este médico
$idConsulta = entero_positivo($datos['id_consulta'] ?? null);
if ($idConsulta === null) {
    responder_error('Falta id_consulta o no es válido', 422, ['id_consulta no válido']);
}
$consulta = obtener_consulta($pdo, $idConsulta);
if ($consulta === null) {
    responder_error('Consulta no encontrada', 404);
}
if ((int) $consulta['id_medico'] !== $idMedico) {
    responder_error('Esta consulta no te pertenece', 403);
}

$errores = [];

// 2) Diagnóstico (obligatorio) y sintomatología (opcional)
$diagnostico = obtener_texto($datos, 'diagnostico');
if ($error = validar_texto($diagnostico, 'diagnostico', true, 5000)) {
    $errores[] = $error;
}

$sintomas = null; // null = no modificar los síntomas guardados
if (array_key_exists('sintomatologia', $datos)) {
    $sintomas = obtener_texto($datos, 'sintomatologia');
    if ($error = validar_texto($sintomas, 'sintomatologia', false, 5000)) {
        $errores[] = $error;
    }
}

// 3) Medicamentos recetados (pueden llegar como array o como texto JSON)
$listaMedicamentos = $datos['medicamentos'] ?? [];
if (is_string($listaMedicamentos)) {
    $listaMedicamentos = $listaMedicamentos === '' ? [] : json_decode($listaMedicamentos, true);
}
if (!is_array($listaMedicamentos)) {
    $errores[] = 'El campo medicamentos debe ser una lista';
    $listaMedicamentos = [];
}
$resultadoRecetas = validar_recetas($pdo, $listaMedicamentos);
$errores = array_merge($errores, $resultadoRecetas['errores']);

// 4) Derivación a especialista (opcional)
$derivacion = null;
$datosDerivacion = $datos['derivacion'] ?? null;
if (is_string($datosDerivacion)) {
    $datosDerivacion = $datosDerivacion === '' ? null : json_decode($datosDerivacion, true);
}
// Se considera que hay derivación si se ha indicado el médico de destino
if (is_array($datosDerivacion) && obtener_texto($datosDerivacion, 'id_medico') !== '') {
    $idDestino = entero_positivo($datosDerivacion['id_medico']);
    $fechaDer  = obtener_texto($datosDerivacion, 'fecha');
    $motivo    = obtener_texto($datosDerivacion, 'motivo');

    if ($idDestino === null || !medico_existe($pdo, $idDestino)) {
        $errores[] = 'El médico de destino de la derivación no existe';
    } elseif ($idDestino === $idMedico) {
        $errores[] = 'No puedes derivar al paciente a ti mismo';
    }
    // Mismas validaciones de fecha que el paciente pero con 3 meses de antelación
    if ($error = validar_fecha_cita($fechaDer, '+3 months', '3 meses')) {
        $errores[] = 'Derivación: ' . $error;
    }
    if ($error = validar_texto($motivo, 'motivo de la derivación', false, 2000)) {
        $errores[] = $error;
    }

    $derivacion = ['id_medico' => (int) $idDestino, 'fecha' => $fechaDer, 'motivo' => $motivo];
} elseif ($datosDerivacion !== null && !is_array($datosDerivacion)) {
    $errores[] = 'El campo derivacion no tiene un formato válido';
}

// 5) Si algo no es válido, no se guarda nada
if ($errores) {
    responder_error('Los datos de la consulta no son válidos', 422, $errores);
}

// 6) Guardar todo en una transacción (consulta + recetas + derivación)
$resultado = registrar_resultado_consulta(
    $pdo,
    $idConsulta,
    $idMedico,
    $sintomas,
    $diagnostico,
    $resultadoRecetas['recetas'],
    $derivacion,
    $hoy
);

if (!$resultado['ok']) {
    responder_error($resultado['mensaje'], $resultado['codigo']);
}

responder_exito([
    'id_consulta'      => $idConsulta,
    'id_cita_derivada' => $resultado['id_cita_derivada'],
], $resultado['mensaje']);
