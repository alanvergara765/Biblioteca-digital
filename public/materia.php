<?php
/**
 * Archivo: public/materia.php
 * Muestra los materiales publicados de una materia en una división.
 * Ejemplo de uso: materia.php?id=7   (el id es el de la tabla materias_division)
 */
declare(strict_types=1);

require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/includes/funciones.php';

$id = id_desde_get();
if ($id === null) {
    no_encontrado();
}

$pdo = conectar();

$consulta = $pdo->prepare(
    "SELECT md.id, m.nombre AS materia,
            d.id AS division_id, d.nombre AS division,
            a.id AS anio_id, a.numero, a.nombre AS anio_nombre,
            c.anio_lectivo
     FROM materias_division md
     JOIN materias m        ON m.id = md.materia_id
     JOIN divisiones d      ON d.id = md.division_id
     JOIN anios a           ON a.id = d.anio_id
     JOIN ciclos_lectivos c ON c.id = md.ciclo_id
     WHERE md.id = ? AND c.estado = 'activo' AND m.activa = 1 AND d.activa = 1"
);
$consulta->execute([$id]);
$materia = $consulta->fetch();

if ($materia === false) {
    no_encontrado('Esa materia no está disponible.');
}

$consulta = $pdo->prepare(
    "SELECT id, titulo, descripcion, tamano_bytes, fecha_publicacion
     FROM documentos
     WHERE materia_division_id = ? AND estado = 'publicado'
     ORDER BY fecha_publicacion DESC"
);
$consulta->execute([$materia['id']]);
$documentos = $consulta->fetchAll();

$nombreDivision = $materia['numero'] . '° ' . $materia['division'];

$titulo = $materia['materia'] . ' - ' . $nombreDivision;
require __DIR__ . '/../app/views/encabezado.php';

migas([
    ['Inicio', url('index.php')],
    [$materia['anio_nombre'], url('anio.php?id=' . $materia['anio_id'])],
    [$nombreDivision, url('division.php?id=' . $materia['division_id'])],
    [$materia['materia'], null],
]);
?>

<h1 class="titulo-pagina"><?= e($materia['materia']) ?></h1>
<p class="subtitulo"><?= e($nombreDivision) ?> &middot; Ciclo lectivo <?= e((string) $materia['anio_lectivo']) ?></p>

<?php if (count($documentos) === 0): ?>
    <div class="estado-vacio">Todavía no hay materiales publicados en esta materia. Volvé a consultar más adelante.</div>
<?php else: ?>
    <section class="lista-documentos" aria-label="Materiales">
        <?php foreach ($documentos as $doc): ?>
            <article class="documento">
                <div class="documento__info">
                    <h2 class="documento__titulo"><?= e($doc['titulo']) ?></h2>
                    <?php if (!empty($doc['descripcion'])): ?>
                        <p class="documento__descripcion"><?= e($doc['descripcion']) ?></p>
                    <?php endif; ?>
                    <p class="documento__datos">
                        Publicado: <?= e(formato_fecha($doc['fecha_publicacion'])) ?>
                        &middot; PDF &middot; <?= e(formato_tamano((int) $doc['tamano_bytes'])) ?>
                    </p>
                </div>
                <div class="documento__acciones">
                    <a class="boton boton--azul" href="<?= e(url('ver.php?id=' . $doc['id'])) ?>" target="_blank" rel="noopener">Ver</a>
                    <a class="boton boton--claro" href="<?= e(url('descargar.php?id=' . $doc['id'])) ?>">Descargar</a>
                </div>
            </article>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/../app/views/pie.php'; ?>
