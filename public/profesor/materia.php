<?php
/**
 * Archivo: public/profesor/materia.php
 * Lista los materiales de una materia/división asignada al profesor.
 * Ejemplo de uso: profesor/materia.php?id=7
 */
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/database.php';
require_once __DIR__ . '/../../app/includes/funciones.php';
require_once __DIR__ . '/../../app/includes/sesion.php';
require_once __DIR__ . '/../../app/includes/autenticacion.php';
require_once __DIR__ . '/../../app/includes/permisos.php';

$usuario = requerir_rol('profesor');

$id = id_desde_get();
if ($id === null) {
    no_encontrado();
}

$pdo = conectar();

// Permiso: ¿esta materia/división está asignada a este profesor?
if (!profesor_asignado($pdo, (int) $usuario['id'], $id)) {
    prohibido('No tenés permiso para gestionar esta materia.');
}

$consulta = $pdo->prepare(
    "SELECT md.id, m.nombre AS materia, a.numero, d.nombre AS division, c.anio_lectivo
     FROM materias_division md
     JOIN materias m        ON m.id = md.materia_id
     JOIN divisiones d      ON d.id = md.division_id
     JOIN anios a           ON a.id = d.anio_id
     JOIN ciclos_lectivos c ON c.id = md.ciclo_id
     WHERE md.id = ?"
);
$consulta->execute([$id]);
$materia = $consulta->fetch();

if ($materia === false) {
    no_encontrado('Esa materia no existe.');
}

$consulta = $pdo->prepare(
    "SELECT doc.id, doc.titulo, doc.descripcion, doc.estado, doc.tamano_bytes,
            doc.fecha_publicacion, doc.subido_por,
            CONCAT(u.nombre, ' ', u.apellido) AS autor
     FROM documentos doc
     JOIN usuarios u ON u.id = doc.subido_por
     WHERE doc.materia_division_id = ? AND doc.estado <> 'eliminado'
     ORDER BY doc.fecha_publicacion DESC"
);
$consulta->execute([$id]);
$documentos = $consulta->fetchAll();

$nombreDivision = $materia['numero'] . '° ' . $materia['division'];

$titulo = $materia['materia'] . ' - ' . $nombreDivision;
require __DIR__ . '/../../app/views/encabezado.php';

migas([
    ['Inicio', url('index.php')],
    ['Mi panel', url('profesor/index.php')],
    [$materia['materia'] . ' · ' . $nombreDivision, null],
]);
?>

<h1 class="titulo-pagina"><?= e($materia['materia']) ?></h1>
<p class="subtitulo"><?= e($nombreDivision) ?> &middot; Ciclo lectivo <?= e((string) $materia['anio_lectivo']) ?></p>

<p>
    <a class="boton boton--azul" href="<?= e(url('profesor/subir.php?id=' . $id)) ?>">+ Subir material</a>
</p>

<?php if (count($documentos) === 0): ?>
    <div class="estado-vacio">Todavía no hay materiales en esta materia.</div>
<?php else: ?>
    <section class="lista-documentos" aria-label="Materiales">
        <?php foreach ($documentos as $doc): ?>
            <?php $esPropio = ((int) $doc['subido_por'] === (int) $usuario['id']); ?>
            <article class="documento">
                <div class="documento__info">
                    <h2 class="documento__titulo">
                        <?= e($doc['titulo']) ?>
                        <?php if ($esPropio): ?><span class="etiqueta etiqueta--propio">Tuyo</span><?php endif; ?>
                        <?php if ($doc['estado'] === 'oculto'): ?><span class="etiqueta">Oculto</span><?php endif; ?>
                    </h2>
                    <?php if (!empty($doc['descripcion'])): ?>
                        <p class="documento__descripcion"><?= e($doc['descripcion']) ?></p>
                    <?php endif; ?>
                    <p class="documento__datos">
                        Subido por <?= e($doc['autor']) ?>
                        &middot; <?= e(formato_fecha($doc['fecha_publicacion'])) ?>
                        &middot; <?= e(formato_tamano((int) $doc['tamano_bytes'])) ?>
                    </p>
                </div>
                <?php if ($esPropio): ?>
                    <div class="documento__acciones">
                        <a class="boton boton--claro" href="<?= e(url('profesor/editar.php?id=' . $doc['id'])) ?>">Editar</a>
                        <a class="boton boton--peligro" href="<?= e(url('profesor/eliminar.php?id=' . $doc['id'])) ?>">Eliminar</a>
                    </div>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/../../app/views/pie.php'; ?>
