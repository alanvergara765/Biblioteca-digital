<?php
/**
 * Archivo: public/historico_materia.php
 * Materiales publicados de una materia/división en un ciclo anterior.
 * Ejemplo de uso: historico_materia.php?id=7   (id de materias_division)
 */
declare(strict_types=1);

require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/includes/funciones.php';
require_once __DIR__ . '/../app/includes/sesion.php';
require_once __DIR__ . '/../app/includes/autenticacion.php';
require_once __DIR__ . '/../app/includes/historico.php';

$pdo = conectar();
exigir_historico($pdo);

$id = id_desde_get();
if ($id === null) {
    no_encontrado();
}

$consulta = $pdo->prepare(
    "SELECT md.id, m.nombre AS materia, d.id AS division_id, d.nombre AS division,
            a.numero, c.id AS ciclo_id, c.anio_lectivo
     FROM materias_division md
     JOIN materias m        ON m.id = md.materia_id
     JOIN divisiones d      ON d.id = md.division_id
     JOIN anios a           ON a.id = d.anio_id
     JOIN ciclos_lectivos c ON c.id = md.ciclo_id
     WHERE md.id = ? AND c.estado IN ('cerrado', 'archivado')"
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

$titulo = $materia['materia'] . ' - ' . $nombreDivision . ' (' . $materia['anio_lectivo'] . ')';
require __DIR__ . '/../app/views/encabezado.php';

migas([
    ['Inicio', url('index.php')],
    ['Ciclos anteriores', url('historico.php')],
    ['Ciclo ' . $materia['anio_lectivo'], url('historico.php?ciclo=' . $materia['ciclo_id'])],
    [$nombreDivision, url('historico.php?ciclo=' . $materia['ciclo_id'] . '&division=' . $materia['division_id'])],
    [$materia['materia'], null],
]);
?>

<h1 class="titulo-pagina"><?= e($materia['materia']) ?></h1>
<p class="subtitulo"><?= e($nombreDivision) ?> &middot; Ciclo lectivo <?= e((string) $materia['anio_lectivo']) ?></p>

<?php if (count($documentos) === 0): ?>
    <div class="estado-vacio">No hay materiales publicados de esta materia en ese ciclo.</div>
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
                    <a class="boton boton--azul" href="<?= e(url('historico_archivo.php?id=' . $doc['id'])) ?>" target="_blank" rel="noopener">Ver</a>
                    <a class="boton boton--claro" href="<?= e(url('historico_archivo.php?id=' . $doc['id'] . '&descargar=1')) ?>">Descargar</a>
                </div>
            </article>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/../app/views/pie.php'; ?>
