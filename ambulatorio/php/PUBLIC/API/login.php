<?php
/**
 * POST -> inicia sesión.
 *         Campos: identificador, contrasena, rol ("medico" | "paciente")
 *         (paciente: identificador = DNI; médico: identificador = su ID)
 * GET  -> comprueba si hay una sesión activa.
 */

require_once __DIR__ . '/../../APP/respuestas.php';
require_once __DIR__ . '/../../APP/conexion.php';
require_once __DIR__ . '/../../APP/sesiones.php';

$metodo = $_SERVER['REQUEST_METHOD'];

if ($metodo === 'GET') {
    //comprobar la sesión activa
    $usuario = obtener_usuario_sesion();
    if ($usuario === null) {
        responder_exito(['autenticado' => false], 'No hay sesión activa');
    }
    responder_exito([
        'autenticado' => true,
        'id'          => $usuario['id'],
        'rol'         => $usuario['rol'],
    ], 'Sesión activa');
}

exigir_metodo('POST'); // cualquier otro método -> 405

// 1) Recibir y validar los datos
$datos         = obtener_datos_post();
$identificador = obtener_texto($datos, 'identificador');
$contrasena    = obtener_texto($datos, 'contrasena');
$rol           = obtener_texto($datos, 'rol');

$errores = [];
if ($error = validar_texto($identificador, 'identificador', true, 50)) { $errores[] = $error; }
if ($error = validar_texto($contrasena, 'contrasena', true, 100))      { $errores[] = $error; }
if (!in_array($rol, ROLES_VALIDOS, true)) {
    $errores[] = 'El rol debe ser "medico" o "paciente"';
}
if ($errores) {
    responder_error('Datos de acceso no válidos', 422, $errores);
}

// 2) Comprobar credenciales en la base de datos
$usuario = autenticar_usuario($pdo, $identificador, $contrasena, $rol);
if ($usuario === null) {
    responder_error('Credenciales incorrectas', 401);
}

// 3) Iniciar sesión (se guardan id y rol) y responder
abrir_sesion($usuario['id'], $rol);
responder_exito([
    'id'     => $usuario['id'],
    'nombre' => $usuario['nombre'],
    'rol'    => $rol,
], 'Sesión iniciada correctamente');
