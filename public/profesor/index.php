<?php
/**
 * Archivo: public/profesor/index.php
 * Panel del profesor: muestra solo las materias que tiene asignadas.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/database.php';
require_once __DIR__ . '/../../app/includes/funciones.php';
require_once __DIR__ . '/../../app/includes/sesion.php';
require_once __DIR__ . '/../../app/includes/autenticacion.php';

$usuario = requerir_rol('profesor');

$pdo   = conectar();
$ciclo = ciclo_activo($pdo);
$asignaciones = [];

if ($ciclo !== null) {
    $consulta = $pdo->prepare(
        "SELECT md.id, m.nombre AS materia, a.numero, d.nombre AS division,
                (SELECT COUNT(*) FROM documentos doc
                  WHERE doc.materia_division_id = md.id AND doc.estado = 'publicado') AS total
         FROM asignaciones_profesor ap
         JOIN materias_division md ON md.id = ap.materia_division_id
         JOIN materias m           ON m.id = md.materia_id
         JOIN divisiones d         ON d.id = md.division_id
         JOIN anios a              ON a.id = d.anio_id
         WHERE ap.usuario_id = ? AND md.ciclo_id = ?
         ORDER BY a.numero, d.nombre, m.nombre"
    );
    $consulta->execute([$usuario['id'], $ciclo['id']]);
    $asignaciones = $consulta->fetchAll();
}

$titulo = 'Mi panel';
require __DIR__ . '/../../app/views/encabezado.php';

migas([
    ['Inicio', url('index.php')],
    ['Mi panel', null],
]);
?>

<h1 class="titulo-pagina">Mi panel</h1>
<p class="subtitulo">
    Estas son las materias en las que podés publicar material.
    <?php if ($ciclo !== null): ?>Ciclo lectivo <?= e((string) $ciclo['anio_lectivo']) ?>.<?php endif; ?>
</p>

<?php if ($ciclo === null): ?>
    <div class="estado-vacio">En este momento no hay un ciclo lectivo activo.</div>
<?php elseif (count($asignaciones) === 0): ?>
    <div class="estado-vacio">
        Todavía no tenés materias asignadas. Pedile a un administrador que te las asigne.
    </div>
<?php else: ?>
    <section class="grilla" aria-label="Mis materias">
        <?php foreach ($asignaciones as $fila): ?>
            <a class="tarjeta" href="<?= e(url('profesor/materia.php?id=' . $fila['id'])) ?>">
                <span class="tarjeta__principal tarjeta__principal--texto"><?= e($fila['materia']) ?></span>
                <span class="tarjeta__secundario"><?= e($fila['numero'] . '° ' . $fila['division']) ?></span>
                <span class="tarjeta__secundario">
                    <?php $n = (int) $fila['total']; ?>
                    <?= $n === 1 ? '1 material' : $n . ' materiales' ?>
                </span>
            </a>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/../../app/views/pie.php'; ?>
