<?php
/**
 * Recupera y actualiza las consultas médicas y comprueba a quién
 * pertenecen. Este fichero no recibe peticiones HTTP.
 *
 * Para registrar el resultado de una consulta necesita funciones de
 * otros ficheros de APP (recetas, citas y asignaciones), por eso los
 * incluye aquí.
 */

require_once __DIR__ . '/pacientes.php';     // registrar_cita()
require_once __DIR__ . '/medicos.php';       // asignar_medico_a_paciente()
require_once __DIR__ . '/medicamentos.php';  // guardar_recetas()

/**
 * Información completa de una consulta: médico, paciente, fecha,
 * sintomatología, diagnóstico y estado. Devuelve null si no existe.
 */
function obtener_consulta(PDO $pdo, int $idConsulta): ?array
{
    $stmt = $pdo->prepare(
        'SELECT c.id, c.id_medico, m.nombre_apellido AS medico,
                c.id_paciente, p.nombre_apellido AS paciente,
                c.fecha, c.sintomatologia, c.diagnostico, c.estado
         FROM consulta c
         JOIN medico m   ON m.id = c.id_medico
         JOIN paciente p ON p.id = c.id_paciente
         WHERE c.id = :id'
    );
    $stmt->execute([':id' => $idConsulta]);
    $fila = $stmt->fetch();
    return $fila ?: null;
}

/**
 * ¿La consulta pertenece a este médico?
 */
function consulta_pertenece_a_medico(PDO $pdo, int $idConsulta, int $idMedico): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM consulta WHERE id = :consulta AND id_medico = :medico'
    );
    $stmt->execute([':consulta' => $idConsulta, ':medico' => $idMedico]);
    return (int) $stmt->fetchColumn() > 0;
}

/**
 * ¿La consulta pertenece a este paciente?
 */
function consulta_pertenece_a_paciente(PDO $pdo, int $idConsulta, int $idPaciente): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM consulta WHERE id = :consulta AND id_paciente = :paciente'
    );
    $stmt->execute([':consulta' => $idConsulta, ':paciente' => $idPaciente]);
    return (int) $stmt->fetchColumn() > 0;
}

/**
 * Registra el resultado de una consulta PENDIENTE DE HOY, todo dentro
 * de una transacción (o se guarda todo o no se guarda nada):
 *   1. Bloquea la consulta y comprueba pertenencia, estado y fecha.
 *   2. Actualiza síntomas y diagnóstico y la marca como "realizada".
 *   3. Guarda las recetas (si hay).
 *   4. Registra la derivación (si hay): nueva cita pendiente del mismo
 *      paciente con el especialista, que se le asigna si no lo tenía.
 *
 * Como se comprueba el estado con la fila bloqueada (FOR UPDATE),
 * dos envíos a la vez no pueden registrar la consulta dos veces.
 *
 * @param string|null $sintomas    Nuevo texto de síntomas (null = no cambiar)
 * @param array  $recetas     Recetas YA validadas (puede ser vacío)
 * @param array|null  $derivacion  ['id_medico' => int, 'fecha' => string,
 *                                  'motivo' => string] o null
 * @return array ['ok' => bool, 'codigo' => int, 'mensaje' => string,
 *                'id_cita_derivada' => int|null]
 */
function registrar_resultado_consulta(
    PDO $pdo,
    int $idConsulta,
    int $idMedico,
    ?string $sintomas,
    string $diagnostico,
    array $recetas,
    ?array $derivacion,
    string $hoy
): array {
    $pdo->beginTransaction();

    try {
        // 1) Leemos la consulta bloqueando la fila hasta terminar
        $stmt = $pdo->prepare(
            'SELECT id_medico, id_paciente, fecha, estado
             FROM consulta WHERE id = :id FOR UPDATE'
        );
        $stmt->execute([':id' => $idConsulta]);
        $consulta = $stmt->fetch();

        if (!$consulta) {
            $pdo->rollBack();
            return ['ok' => false, 'codigo' => 404, 'mensaje' => 'La consulta no existe', 'id_cita_derivada' => null];
        }
        if ((int) $consulta['id_medico'] !== $idMedico) {
            $pdo->rollBack();
            return ['ok' => false, 'codigo' => 403, 'mensaje' => 'Esta consulta no es tuya', 'id_cita_derivada' => null];
        }
        if ($consulta['estado'] !== 'pendiente') {
            $pdo->rollBack();
            return ['ok' => false, 'codigo' => 409, 'mensaje' => 'La consulta ya está registrada como realizada', 'id_cita_derivada' => null];
        }
        if ($consulta['fecha'] !== $hoy) {
            $pdo->rollBack();
            return ['ok' => false, 'codigo' => 409, 'mensaje' => 'Solo se puede registrar el resultado de consultas de hoy', 'id_cita_derivada' => null];
        }

        // 2) Actualizamos síntomas/diagnóstico y marcamos como realizada.
        //    Médico, paciente y fecha NO se tocan nunca.
        $stmt = $pdo->prepare(
            "UPDATE consulta
             SET sintomatologia = COALESCE(:sintomas, sintomatologia),
                 diagnostico    = :diagnostico,
                 estado         = 'realizada'
             WHERE id = :id AND estado = 'pendiente'"
        );
        $stmt->execute([
            ':sintomas'    => $sintomas,   // si es null, COALESCE conserva el valor actual
            ':diagnostico' => $diagnostico,
            ':id'          => $idConsulta,
        ]);

        // 3) Recetas (fecha de inicio = hoy)
        guardar_recetas($pdo, $idConsulta, $recetas, $hoy);

        // 4) Derivación a especialista (opcional)
        $idCitaDerivada = null;
        if ($derivacion !== null) {
            $idCitaDerivada = registrar_cita(
                $pdo,
                (int) $consulta['id_paciente'],
                $derivacion['id_medico'],
                $derivacion['fecha'],
                $derivacion['motivo']
            );
            asignar_medico_a_paciente($pdo, $derivacion['id_medico'], (int) $consulta['id_paciente']);
        }

        $pdo->commit();
        return ['ok' => true, 'codigo' => 200, 'mensaje' => 'Consulta registrada correctamente', 'id_cita_derivada' => $idCitaDerivada];

    } catch (Throwable $e) {
        // Si algo falla se deshace TODO lo hecho en la transacción
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e; // lo recoge el manejador global (JSON 500)
    }
}
