<?php
/**
 * Lógica de base de datos relacionada con el médico: sus datos,
 * sus consultas y las asignaciones médico-paciente.
 * Este fichero no recibe peticiones HTTP.
 */

/**nombre y especialidad del médico*/
function obtener_medico(PDO $pdo, int $idMedico): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id, nombre_apellido, especialidad FROM medico WHERE id = :id'
    );
    $stmt->execute([':id' => $idMedico]);
    $fila = $stmt->fetch();
    return $fila ?: null;
}

/**comprueba que existe un médico con ese id*/
function medico_existe(PDO $pdo, int $idMedico): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM medico WHERE id = :id');
    $stmt->execute([':id' => $idMedico]);
    return (int) $stmt->fetchColumn() > 0;
}

/** número de consultas del médico entre dos fechas (ambas incluidas).
 * para "próximos siete días, incluido hoy": desde hoy hasta hoy + 6.
 */
function contar_consultas_rango(PDO $pdo, int $idMedico, string $desde, string $hasta): int
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM consulta
         WHERE id_medico = :medico AND fecha BETWEEN :desde AND :hasta'
    );
    $stmt->execute([':medico' => $idMedico, ':desde' => $desde, ':hasta' => $hasta]);
    return (int) $stmt->fetchColumn();
}

/**
 * consultas de hoy del médico: ID de cita, paciente y los primeros
 * 100 caracteres de la sintomatología (null si no hay sintomatología).
 * solo devuelve consultas del médico indicado.
 */
function obtener_consultas_hoy(PDO $pdo, int $idMedico, string $hoy): array
{
    $stmt = $pdo->prepare(
        "SELECT c.id AS id_cita,
                c.id_paciente,
                p.nombre_apellido AS paciente,
                NULLIF(LEFT(c.sintomatologia, 100), '') AS sintomatologia,
                c.estado
         FROM consulta c
         JOIN paciente p ON p.id = c.id_paciente
         WHERE c.id_medico = :medico AND c.fecha = :hoy
         ORDER BY c.id ASC"
    );
    $stmt->execute([':medico' => $idMedico, ':hoy' => $hoy]);
    return $stmt->fetchAll();
}

/**
 * listado del resto de médicos (para derivar a un especialista).
 */
function obtener_otros_medicos(PDO $pdo, int $idMedico): array
{
    $stmt = $pdo->prepare(
        'SELECT id, nombre_apellido AS nombre, especialidad
         FROM medico WHERE id <> :medico
         ORDER BY especialidad, nombre_apellido'
    );
    $stmt->execute([':medico' => $idMedico]);
    return $stmt->fetchAll();
}

/**
 * asigna un médico a un paciente (tabla paciente_medico).
 * si ya estaba asignado no hace nada (INSERT IGNORE evita el error
 * de clave primaria duplicada).
 */
function asignar_medico_a_paciente(PDO $pdo, int $idMedico, int $idPaciente): void
{
    $stmt = $pdo->prepare(
        'INSERT IGNORE INTO paciente_medico (id_paciente, id_medico)
         VALUES (:paciente, :medico)'
    );
    $stmt->execute([':paciente' => $idPaciente, ':medico' => $idMedico]);
}
