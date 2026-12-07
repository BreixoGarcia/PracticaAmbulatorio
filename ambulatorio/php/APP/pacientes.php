<?php
/**
 * Lógica de base de datos relacionada con el paciente: sus datos,
 * citas, médicos y el registro de nuevas citas.
 * Todas las funciones reciben la conexión PDO y usan consultas
 * preparadas. Este fichero no recibe peticiones HTTP.
 */

/**especialidades que identifican al médico de cabecera / familia. */
const ESPECIALIDADES_CABECERA = ['CABECERA', 'FAMILIA'];

/**datos personales del paciente (nunca devuelve la contraseña)*/
function obtener_paciente(PDO $pdo, int $idPaciente): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id, dni, nombre_apellido, fecha_nacimiento, sexo
         FROM paciente WHERE id = :id'
    );
    $stmt->execute([':id' => $idPaciente]);
    $fila = $stmt->fetch();
    return $fila ?: null;
}

/**
 * próximas citas: pendientes con fecha de hoy o posterior.
 * devuelve ID, médico y fecha.
 */
function obtener_proximas_citas(PDO $pdo, int $idPaciente, string $hoy): array
{
    $stmt = $pdo->prepare(
        "SELECT c.id, c.id_medico, m.nombre_apellido AS medico, c.fecha
         FROM consulta c
         JOIN medico m ON m.id = c.id_medico
         WHERE c.id_paciente = :paciente
           AND c.estado = 'pendiente'
           AND c.fecha >= :hoy
         ORDER BY c.fecha ASC, c.id ASC"
    );
    $stmt->execute([':paciente' => $idPaciente, ':hoy' => $hoy]);
    return $stmt->fetchAll();
}

/**
 * consultas pasadas (ya realizadas): solo ID y fecha.
 */
function obtener_consultas_pasadas(PDO $pdo, int $idPaciente): array
{
    $stmt = $pdo->prepare(
        "SELECT id, fecha
         FROM consulta
         WHERE id_paciente = :paciente AND estado = 'realizada'
         ORDER BY fecha DESC, id DESC"
    );
    $stmt->execute([':paciente' => $idPaciente]);
    return $stmt->fetchAll();
}

/**
 * detalle de una consulta SOLO si pertenece al paciente indicado.
 * si no existe o es de otro paciente devuelve null.
 */
function obtener_consulta_de_paciente(PDO $pdo, int $idConsulta, int $idPaciente): ?array
{
    $stmt = $pdo->prepare(
        'SELECT c.id, m.nombre_apellido AS medico, m.especialidad,
                c.fecha, c.sintomatologia, c.diagnostico, c.estado
         FROM consulta c
         JOIN medico m ON m.id = c.id_medico
         WHERE c.id = :consulta AND c.id_paciente = :paciente'
    );
    $stmt->execute([':consulta' => $idConsulta, ':paciente' => $idPaciente]);
    $fila = $stmt->fetch();
    return $fila ?: null;
}

/**
 * médicos que tratan al paciente (ID, nombre y especialidad).
 * cada médico lleva "es_cabecera" = true si su especialidad es
 * CABECERA o FAMILIA. El médico de cabecera aparece primero.
 */
function obtener_medicos_del_paciente(PDO $pdo, int $idPaciente): array
{
    $stmt = $pdo->prepare(
        'SELECT m.id, m.nombre_apellido AS nombre, m.especialidad
         FROM paciente_medico pm
         JOIN medico m ON m.id = pm.id_medico
         WHERE pm.id_paciente = :paciente
         ORDER BY m.nombre_apellido'
    );
    $stmt->execute([':paciente' => $idPaciente]);
    $medicos = $stmt->fetchAll();

    // Marcamos al médico de cabecera/familia
    foreach ($medicos as &$medico) {
        $medico['es_cabecera'] = in_array(strtoupper($medico['especialidad']), ESPECIALIDADES_CABECERA, true);
    }
    unset($medico);

    // Cabecera primero (true antes que false)
    usort($medicos, function ($a, $b) {
        return (int) $b['es_cabecera'] - (int) $a['es_cabecera'];
    });
    return $medicos;
}

/**
 * comprueba si un médico trata a un paciente (tabla paciente_medico).
 */
function medico_trata_paciente(PDO $pdo, int $idMedico, int $idPaciente): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM paciente_medico
         WHERE id_medico = :medico AND id_paciente = :paciente'
    );
    $stmt->execute([':medico' => $idMedico, ':paciente' => $idPaciente]);
    return (int) $stmt->fetchColumn() > 0;
}

/**
 * registra una cita como PENDIENTE y devuelve su identificador.
 * se usa tanto para la petición del paciente como para las derivaciones.
 * la sintomatología es opcional: si no hay, se guarda cadena vacía.
 */
function registrar_cita(PDO $pdo, int $idPaciente, int $idMedico, string $fecha, string $sintomatologia): int
{
    $stmt = $pdo->prepare(
        "INSERT INTO consulta (id_medico, id_paciente, fecha, sintomatologia, estado)
         VALUES (:medico, :paciente, :fecha, :sintomas, 'pendiente')"
    );
    $stmt->execute([
        ':medico'   => $idMedico,
        ':paciente' => $idPaciente,
        ':fecha'    => $fecha,
        ':sintomas' => $sintomatologia,
    ]);
    return (int) $pdo->lastInsertId();
}
