<?php
/**
 * POST -> cierra la sesión actual y comunica el resultado.
 */

require_once __DIR__ . '/../../APP/respuestas.php';
require_once __DIR__ . '/../../APP/sesiones.php';

exigir_metodo('POST');

if (obtener_usuario_sesion() === null) {
    responder_exito(null, 'No había ninguna sesión activa');
}

cerrar_sesion();
responder_exito(null, 'Sesión cerrada correctamente');
