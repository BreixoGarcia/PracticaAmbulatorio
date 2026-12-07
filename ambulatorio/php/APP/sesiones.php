<?php
/**
 * Autentica a los usuarios, gestiona la sesión y comprueba permisos.
 * En $_SESSION se guardan SOLO dos datos: 'id' y 'rol'.
 *
 * Roles válidos: 'medico' y 'paciente'.
 * Este fichero se incluye con require_once; no recibe peticiones.
 */

require_once __DIR__ . '/respuestas.php';

/**roles permitidos en la aplicación */
const ROLES_VALIDOS = ['medico', 'paciente'];

/**
 * Inicia (o reanuda) la sesión de PHP con una cookie algo más segura.
 */
function iniciar_sesion_php(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'lifetime' => 0,        // se borra al cerrar el navegador
            'path'     => '/',
            'httponly' => true,     // JavaScript no puede leer la cookie
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

/**
 * Comprueba las credenciales en la base de datos.
 *   - Paciente: el identificador es su DNI.
 *   - Médico:   el identificador es su ID numérico.
 * La contraseña se comprueba con password_verify contra el hash guardado.
 *
 * @return array|null ['id' => int, 'nombre' => string] o null si falla
 */
function autenticar_usuario(PDO $pdo, string $identificador, string $contrasena, string $rol): ?array
{
    if ($rol === 'paciente') {
        $sql = 'SELECT id, nombre_apellido AS nombre, contrasena
                FROM paciente WHERE dni = :ident';
        $valor = $identificador;
    } else {
        // Un médico se identifica con su id: debe ser numérico
        $idMedico = entero_positivo($identificador);
        if ($idMedico === null) {
            return null;
        }
        $sql = 'SELECT id, nombre_apellido AS nombre, contrasena
                FROM medico WHERE id = :ident';
        $valor = $idMedico;
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':ident' => $valor]);
    $usuario = $stmt->fetch();

    // Usuario inexistente o contraseña incorrecta: mismo resultado (null)
    if (!$usuario || !password_verify($contrasena, $usuario['contrasena'])) {
        return null;
    }

    return ['id' => (int) $usuario['id'], 'nombre' => $usuario['nombre']];
}

/**
 * abre la sesión del usuario autenticado guardando id y rol.
 */
function abrir_sesion(int $id, string $rol): void
{
    iniciar_sesion_php();
    session_regenerate_id(true); // evita la fijación de sesión
    $_SESSION['id']  = $id;
    $_SESSION['rol'] = $rol;
}

/**
 * cierra la sesión: vacía los datos, borra la cookie y destruye la sesión.
 */
function cerrar_sesion(): void
{
    iniciar_sesion_php();
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $c = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $c['path'], $c['domain'], $c['secure'], $c['httponly']);
    }
    session_destroy();
}

/**
 * devuelve el usuario de la sesión actual o null si no hay sesión.
 *
 * @return array|null ['id' => int, 'rol' => string]
 */
function obtener_usuario_sesion(): ?array
{
    iniciar_sesion_php();

    if (isset($_SESSION['id'], $_SESSION['rol']) && in_array($_SESSION['rol'], ROLES_VALIDOS, true)) {
        return ['id' => (int) $_SESSION['id'], 'rol' => $_SESSION['rol']];
    }
    return null;
}

/**
 * Exige sesión activa (y opcionalmente un rol concreto) antes de
 * realizar operaciones protegidas.
 *   - Sin sesión       -> 401 No autenticado
 *   - Rol incorrecto   -> 403 Sin permisos
 *
 * @param string|null $rolRequerido 'medico', 'paciente' o null (cualquiera)
 * @return array ['id' => int, 'rol' => string] del usuario identificado
 */
function exigir_sesion(?string $rolRequerido = null): array
{
    $usuario = obtener_usuario_sesion();

    if ($usuario === null) {
        responder_error('No has iniciado sesión', 401);
    }
    if ($rolRequerido !== null && $usuario['rol'] !== $rolRequerido) {
        responder_error('No tienes permisos para esta operación', 403);
    }
    return $usuario;
}
