<?php
/**
 * Archivo: app/includes/permisos.php
 * Reglas de qué puede hacer cada usuario sobre cada materia.
 * Estas funciones se llaman en el SERVIDOR antes de cada acción.
 */
declare(strict_types=1);

/**
 * ¿Este profesor tiene asignada esa materia/división en el ciclo activo?
 */
function profesor_asignado(PDO $pdo, int $usuarioId, int $materiaDivisionId): bool
{
    $consulta = $pdo->prepare(
        "SELECT 1
         FROM asignaciones_profesor ap
         JOIN materias_division md ON md.id = ap.materia_division_id
         JOIN ciclos_lectivos c    ON c.id = md.ciclo_id
         WHERE ap.usuario_id = ?
           AND ap.materia_division_id = ?
           AND c.estado = 'activo'
         LIMIT 1"
    );
    $consulta->execute([$usuarioId, $materiaDivisionId]);

    return $consulta->fetchColumn() !== false;
}

/**
 * Devuelve los datos de un documento SOLO si el profesor puede modificarlo.
 * Regla: el documento tiene que ser suyo (lo subió él), no estar eliminado y
 * su materia/división tiene que seguir asignada al profesor.
 * Si no cumple, devuelve null.
 */
function documento_editable(PDO $pdo, int $usuarioId, int $documentoId): ?array
{
    $consulta = $pdo->prepare(
        "SELECT doc.id, doc.materia_division_id, doc.titulo, doc.descripcion,
                doc.nombre_original, doc.nombre_archivo, doc.tamano_bytes, doc.fecha_publicacion,
                m.nombre AS materia, a.numero, d.nombre AS division, c.anio_lectivo
         FROM documentos doc
         JOIN materias_division md ON md.id = doc.materia_division_id
         JOIN materias m           ON m.id = md.materia_id
         JOIN divisiones d         ON d.id = md.division_id
         JOIN anios a              ON a.id = d.anio_id
         JOIN ciclos_lectivos c    ON c.id = md.ciclo_id
         WHERE doc.id = ? AND doc.subido_por = ? AND doc.estado <> 'eliminado'"
    );
    $consulta->execute([$documentoId, $usuarioId]);
    $documento = $consulta->fetch();

    if ($documento === false) {
        return null;
    }

    if (!profesor_asignado($pdo, $usuarioId, (int) $documento['materia_division_id'])) {
        return null;
    }

    return $documento;
}
