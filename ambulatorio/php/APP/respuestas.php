<?php
/**
 * Centraliza:
 *   - Las respuestas JSON (éxito y error con la MISMA estructura).
 *   - La recepción de datos enviados por el cliente.
 *   - Las validaciones comunes (textos, enteros, fechas de cita).
 *
 * Este fichero NO recibe peticiones HTTP: se incluye con require_once.
 */

//zona horaria del servidor: así "hoy" siempre es el día de España
date_default_timezone_set('Europe/Madrid');

/**
 * Envía una respuesta JSON y termina la ejecución del script.
 *
 * @param int $codigoHttp Código HTTP (200, 400, 401, 403, 404, 422...)
 * @param bool $ok         true si la operación ha ido bien
 * @param string $mensaje    Mensaje legible para el cliente
 * @param mixed $datos      Datos devueltos (array, valor o null)
 * @param array $errores    Lista de errores (validaciones)
 */
function responder_json(int $codigoHttp, bool $ok, string $mensaje, $datos = null, array $errores = []): void
{
    http_response_code($codigoHttp);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok'      => $ok,
        'mensaje' => $mensaje,
        'datos'   => $datos,
        'errores' => $errores,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

/**respuesta de éxito (por defecto HTTP 200). */
function responder_exito($datos = null, string $mensaje = 'OK', int $codigoHttp = 200): void
{
    responder_json($codigoHttp, true, $mensaje, $datos, []);
}

/**respuesta de error (por defecto HTTP 400). */
function responder_error(string $mensaje, int $codigoHttp = 400, array $errores = []): void
{
    responder_json($codigoHttp, false, $mensaje, null, $errores);
}

/**
 * Manejador global de excepciones: si algo falla (por ejemplo la base de
 * datos), el cliente recibe un JSON homogéneo y NO el error de PHP.
 * El detalle técnico se guarda en el log del servidor, no se muestra.
 */
set_exception_handler(function ($excepcion) {
    error_log('[ambulatorio] ' . $excepcion->getMessage());
    responder_error('Error interno del servidor', 500);
});

/**
 * comprueba que la petición usa el método HTTP esperado (GET o POST).
 * si no, responde 405 y termina.
 */
function exigir_metodo(string $metodo): void
{
    if ($_SERVER['REQUEST_METHOD'] !== $metodo) {
        header('Allow: ' . $metodo);
        responder_error('Método no permitido. Use ' . $metodo, 405);
    }
}

/**
 * devuelve los datos recibidos por POST.
 * acepta formulario normal (application/x-www-form-urlencoded) y
 * también un cuerpo JSON (Content-Type: application/json).
 */
function obtener_datos_post(): array
{
    $tipo = $_SERVER['CONTENT_TYPE'] ?? '';

    if (stripos($tipo, 'application/json') !== false) {
        $json = json_decode(file_get_contents('php://input'), true);
        if (!is_array($json)) {
            responder_error('El cuerpo de la petición no es un JSON válido', 400);
        }
        return $json;
    }

    return $_POST;
}

/**
 * obtiene un campo de texto de un array de datos, sin espacios
 * sobrantes. Si no existe o no es texto/número devuelve ''.
 */
function obtener_texto(array $datos, string $campo): string
{
    if (!isset($datos[$campo]) || !is_scalar($datos[$campo])) {
        return '';
    }
    return trim((string) $datos[$campo]);
}

/**
 * comprueba que un valor es un entero positivo (1, 2, 3...).
 * acepta enteros y cadenas de dígitos ("5"). Rechaza "3.5", "abc", 0, -1.
 *
 * @return int|null El entero, o null si no es válido
 */
function entero_positivo($valor): ?int
{
    if (is_int($valor)) {
        return $valor > 0 ? $valor : null;
    }
    if (is_string($valor) && ctype_digit($valor) && (int) $valor > 0) {
        return (int) $valor;
    }
    return null;
}

/**
 * valida un texto.
 *
 * @return string|null Mensaje de error, o null si es correcto
 */
function validar_texto(string $valor, string $nombreCampo, bool $obligatorio, int $maximo): ?string
{
    if ($valor === '') {
        return $obligatorio ? "El campo $nombreCampo es obligatorio" : null;
    }
    if (mb_strlen($valor) > $maximo) {
        return "El campo $nombreCampo no puede superar $maximo caracteres";
    }
    return null;
}

/**
 * valida la fecha de una cita:
 *   - Formato AAAA-MM-DD y fecha real (no vale 2026-02-31).
 *   - No anterior a hoy.
 *   - No cae en fin de semana.
 *   - No supera la antelación máxima.
 *
 * @param string $fecha         Fecha recibida
 * @param string $antelacion    Modificador de DateTime ("+30 days", "+3 months")
 * @param string $textoLimite   Texto para el mensaje ("30 días", "3 meses")
 * @return string|null Mensaje de error, o null si la fecha es válida
 */
function validar_fecha_cita(string $fecha, string $antelacion, string $textoLimite): ?string
{
    $f = DateTime::createFromFormat('Y-m-d', $fecha);

    // createFromFormat "corrige" fechas imposibles; comparamos para detectarlo
    if (!$f || $f->format('Y-m-d') !== $fecha) {
        return 'La fecha no es válida (formato AAAA-MM-DD)';
    }
    $f->setTime(0, 0);

    $hoy = new DateTime('today');
    if ($f < $hoy) {
        return 'La fecha no puede ser anterior a hoy';
    }
    if ((int) $f->format('N') >= 6) { // 6 = sábado, 7 = domingo
        return 'No se pueden dar citas en fin de semana';
    }
    $limite = (new DateTime('today'))->modify($antelacion);
    if ($f > $limite) {
        return "La fecha no puede superar los $textoLimite de antelación";
    }
    return null;
}
