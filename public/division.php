<?php
/**
 * Archivo: public/division.php
 * Muestra las materias de una división en el ciclo lectivo activo.
 * Ejemplo de uso: division.php?id=12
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
    'SELECT d.id, d.nombre, a.id AS anio_id, a.numero, a.nombre AS anio_nombre
     FROM divisiones d
     JOIN anios a ON a.id = d.anio_id
     WHERE d.id = ? AND d.activa = 1'
);
$consulta->execute([$id]);
$division = $consulta->fetch();

if ($division === false) {
    no_encontrado('Esa división no existe.');
}

$ciclo    = ciclo_activo($pdo);
$materias = [];

if ($ciclo !== null) {
    $consulta = $pdo->prepare(
        "SELECT md.id, m.nombre,
                (SELECT COUNT(*) FROM documentos doc
                  WHERE doc.materia_division_id = md.id AND doc.estado = 'publicado') AS total
         FROM materias_division md
         JOIN materias m ON m.id = md.materia_id
         WHERE md.ciclo_id = ? AND md.division_id = ? AND m.activa = 1
         ORDER BY m.nombre"
    );
    $consulta->execute([$ciclo['id'], $division['id']]);
    $materias = $consulta->fetchAll();
}

$nombreDivision = $division['numero'] . '° ' . $division['nombre'];

$titulo = $nombreDivision;
require __DIR__ . '/../app/views/encabezado.php';

migas([
    ['Inicio', url('index.php')],
    [$division['anio_nombre'], url('anio.php?id=' . $division['anio_id'])],
    [$nombreDivision, null],
]);
?>

<h1 class="titulo-pagina"><?= e($nombreDivision) ?></h1>
<p class="subtitulo">
    Elegí la materia.
    <?php if ($ciclo !== null): ?>Ciclo lectivo <?= e((string) $ciclo['anio_lectivo']) ?>.<?php endif; ?>
</p>

<?php if ($ciclo === null): ?>
    <div class="estado-vacio">En este momento no hay un ciclo lectivo activo.</div>
<?php elseif (count($materias) === 0): ?>
    <div class="estado-vacio">Todavía no hay materias cargadas para esta división.</div>
<?php else: ?>
    <section class="grilla" aria-label="Materias">
        <?php foreach ($materias as $materia): ?>
            <a class="tarjeta" href="<?= e(url('materia.php?id=' . $materia['id'])) ?>">
                <span class="tarjeta__principal tarjeta__principal--texto"><?= e($materia['nombre']) ?></span>
                <span class="tarjeta__secundario">
                    <?php $n = (int) $materia['total']; ?>
                    <?= $n === 1 ? '1 material' : $n . ' materiales' ?>
                </span>
            </a>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/../app/views/pie.php'; ?>
