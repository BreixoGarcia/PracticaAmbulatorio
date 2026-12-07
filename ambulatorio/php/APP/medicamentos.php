<?php
/**

 * Catálogo de medicamentos, validación y registro de recetas, y
 * consulta de la medicación activa del paciente.
 * Este fichero no recibe peticiones HTTP.

 */

require_once __DIR__ . '/respuestas.php';

/**días de tratamiento que se asignan a la medicación crónica*/
const DIAS_CRONICA = 365;

/**listado de medicamentos disponibles */
function obtener_catalogo(PDO $pdo): array
{
    $stmt = $pdo->query('SELECT nombre FROM medicamento ORDER BY nombre');
    return $stmt->fetchAll();
}

/**comprueba que un medicamento existe en el catálogo */
function medicamento_existe(PDO $pdo, string $nombre): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM medicamento WHERE nombre = :nombre');
    $stmt->execute([':nombre' => $nombre]);
    return (int) $stmt->fetchColumn() > 0;
}

/**medicamentos recetados en una consulta, con sus fechas*/
function obtener_recetas_consulta(PDO $pdo, int $idConsulta): array
{
    $stmt = $pdo->prepare(
        'SELECT nombre_medicamento AS medicamento, cantidad, frecuencia,
                dias, cronica, fecha_inicio, fecha_fin
         FROM receta
         WHERE id_consulta = :consulta
         ORDER BY nombre_medicamento'
    );
    $stmt->execute([':consulta' => $idConsulta]);
    $recetas = $stmt->fetchAll();

    foreach ($recetas as &$r) {          // cronica llega como 0/1: lo pasamos a booleano
        $r['cronica'] = (bool) $r['cronica'];
    }
    unset($r);
    return $recetas;
}

/**
 * medicación ACTIVA del paciente: recetas cuya fecha de fin es hoy o
 * posterior (los tratamientos finalizados no se devuelven).
 * la posología es "cantidad, frecuencia".
 */
function obtener_medicacion_activa(PDO $pdo, int $idPaciente, string $hoy): array
{
    $stmt = $pdo->prepare(
        'SELECT r.nombre_medicamento AS medicamento,
                r.cantidad, r.frecuencia,
                r.cronica, r.fecha_inicio, r.fecha_fin
         FROM receta r
         JOIN consulta c ON c.id = r.id_consulta
         WHERE c.id_paciente = :paciente
           AND r.fecha_inicio <= :hoy1
           AND r.fecha_fin   >= :hoy2
         ORDER BY r.fecha_fin ASC, r.nombre_medicamento'
    );
    $stmt->execute([':paciente' => $idPaciente, ':hoy1' => $hoy, ':hoy2' => $hoy]);
    $medicacion = $stmt->fetchAll();

    foreach ($medicacion as &$m) {
        $m['posologia'] = $m['cantidad'] . ', ' . $m['frecuencia'];
        $m['cronica']   = (bool) $m['cronica'];
    }
    unset($m);
    return $medicacion;
}

/**
 * valida UNA receta. Devuelve los errores encontrados (vacío si todo
 * está bien) y la receta ya normalizada lista para guardar.
 *
 * Reglas:
 *  - El medicamento debe existir en el catálogo.
 *  - Cantidad y frecuencia: con contenido y menos de 100 caracteres.
 *  - Días: entero positivo si NO es crónica. Si es crónica -> 365.
 *
 * @param int $posicion Posición en la lista (solo para los mensajes)
 * @return array ['errores' => string[], 'receta' => array]
 */
function validar_receta(PDO $pdo, $datos, int $posicion): array
{
    $errores = [];
    $etiqueta = 'Medicamento ' . $posicion;

    if (!is_array($datos)) {
        return ['errores' => ["$etiqueta: formato no válido"], 'receta' => []];
    }

    $nombre     = obtener_texto($datos, 'medicamento');
    $cantidad   = obtener_texto($datos, 'cantidad');
    $frecuencia = obtener_texto($datos, 'frecuencia');

    // 1) Medicamento existente
    if ($nombre === '') {
        $errores[] = "$etiqueta: falta el medicamento";
    } elseif (!medicamento_existe($pdo, $nombre)) {
        $errores[] = "$etiqueta: el medicamento '$nombre' no existe";
    }

    // 2) Cantidad y frecuencia: contenido y menos de 100 caracteres
    foreach (['cantidad' => $cantidad, 'frecuencia' => $frecuencia] as $campo => $valor) {
        if ($valor === '') {
            $errores[] = "$etiqueta: la $campo no puede estar vacía";
        } elseif (mb_strlen($valor) >= 100) {
            $errores[] = "$etiqueta: la $campo debe tener menos de 100 caracteres";
        }
    }

    // 3) Crónica (true/false/1/0/"on"...) y días de tratamiento
    $cronica = false;
    if (isset($datos['cronica'])) {
        $cronica = filter_var($datos['cronica'], FILTER_VALIDATE_BOOLEAN);
    }

    if ($cronica) {
        $dias = DIAS_CRONICA;
    } else {
        $dias = entero_positivo($datos['dias'] ?? null);
        if ($dias === null) {
            $errores[] = "$etiqueta: los días deben ser un número entero positivo";
        }
    }

    return [
        'errores' => $errores,
        'receta'  => [
            'medicamento' => $nombre,
            'cantidad'    => $cantidad,
            'frecuencia'  => $frecuencia,
            'dias'        => $dias,
            'cronica'     => $cronica,
        ],
    ];
}

/**
 * Valida la lista completa de medicamentos recetados.
 * Una lista vacía es válida (se permiten consultas sin medicación).
 * No se permite el mismo medicamento dos veces en la misma consulta
 * (la clave primaria de receta es consulta + medicamento).
 *
 * @return array ['errores' => string[], 'recetas' => array[]]
 */
function validar_recetas(PDO $pdo, array $lista): array
{
    $errores = [];
    $recetas = [];
    $vistos  = [];

    $posicion = 0;
    foreach ($lista as $item) {
        $posicion++;
        $resultado = validar_receta($pdo, $item, $posicion);
        $errores = array_merge($errores, $resultado['errores']);

        if (!empty($resultado['receta'])) {
            $nombre = $resultado['receta']['medicamento'];
            if ($nombre !== '' && isset($vistos[$nombre])) {
                $errores[] = "Medicamento $posicion: '$nombre' está repetido";
            }
            $vistos[$nombre] = true;
            $recetas[] = $resultado['receta'];
        }
    }
    return ['errores' => $errores, 'recetas' => $recetas];
}

/**
 * Guarda las recetas de una consulta calculando las fechas:
 *   fecha_inicio = fecha de inicio indicada (hoy)
 *   fecha_fin    = fecha_inicio + número de días
 * Las recetas deben venir ya validadas con validar_recetas().
 * No abre transacción: lo hace quien la llama (registrar consulta).
 */
function guardar_recetas(PDO $pdo, int $idConsulta, array $recetas, string $fechaInicio): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO receta
            (id_consulta, nombre_medicamento, cantidad, frecuencia,
             dias, cronica, fecha_inicio, fecha_fin)
         VALUES
            (:consulta, :medicamento, :cantidad, :frecuencia,
             :dias, :cronica, :inicio, :fin)'
    );

    foreach ($recetas as $r) {
        $fechaFin = (new DateTime($fechaInicio))
            ->modify('+' . $r['dias'] . ' days')
            ->format('Y-m-d');

        $stmt->execute([
            ':consulta'    => $idConsulta,
            ':medicamento' => $r['medicamento'],
            ':cantidad'    => $r['cantidad'],
            ':frecuencia'  => $r['frecuencia'],
            ':dias'        => $r['dias'],
            ':cronica'     => $r['cronica'] ? 1 : 0,
            ':inicio'      => $fechaInicio,
            ':fin'         => $fechaFin,
        ]);
    }
}
