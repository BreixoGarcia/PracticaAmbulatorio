<?php
/**
 * Solo para usuarios con rol "medico" (peticiones GET).
 * Siempre trabaja con el médico de la sesión, así que solo puede
 * ver sus propias consultas.
 *
 * GET ?accion=resumen (por defecto) datos + consultas de la semana + consultas de hoy
 * GET ?accion=perfil  nombre y especialidad
 * GET ?accion=semana  número de consultas de los próximos 7 días (hoy incluido)
 * GET ?accion=hoy  consultas de hoy
 */

require_once __DIR__ . '/../../APP/respuestas.php';
require_once __DIR__ . '/../../APP/conexion.php';
require_once __DIR__ . '/../../APP/sesiones.php';
require_once __DIR__ . '/../../APP/medicos.php';

exigir_metodo('GET');

//sesión y rol obligatorios
$usuario  = exigir_sesion('medico');
$idMedico = $usuario['id'];

$hoy         = date('Y-m-d');
$dentroDeSeis = date('Y-m-d', strtotime('+6 days')); // hoy + 6 = 7 días en total

$accion = $_GET['accion'] ?? 'resumen';

switch ($accion) {
    case 'resumen':
        responder_exito([
            'medico'           => obtener_medico($pdo, $idMedico),
            'consultas_semana' => contar_consultas_rango($pdo, $idMedico, $hoy, $dentroDeSeis),
            'consultas_hoy'    => obtener_consultas_hoy($pdo, $idMedico, $hoy),
        ]);
        break;

    case 'perfil':
        responder_exito(obtener_medico($pdo, $idMedico));
        break;

    case 'semana':
        responder_exito(['consultas_semana' => contar_consultas_rango($pdo, $idMedico, $hoy, $dentroDeSeis)]);
        break;

    case 'hoy':
        responder_exito(obtener_consultas_hoy($pdo, $idMedico, $hoy));
        break;

    default:
        responder_error('Acción no reconocida', 400);
}
