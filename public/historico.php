<?php
/**
 * Archivo: public/historico.php
 * Consulta de ciclos lectivos anteriores.
 *   historico.php                          -> lista de ciclos
 *   historico.php?ciclo=ID                 -> divisiones de ese ciclo
 *   historico.php?ciclo=ID&division=ID     -> materias de esa división
 */
declare(strict_types=1);

require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/includes/funciones.php';
require_once __DIR__ . '/../app/includes/sesion.php';
require_once __DIR__ . '/../app/includes/autenticacion.php';
require_once __DIR__ . '/../app/includes/historico.php';

$pdo = conectar();
exigir_historico($pdo);

$cicloId    = id_desde_get('ciclo');
$divisionId = id_desde_get('division');

// ---------------------------------------------------------------------
// Nivel 3: materias de una división en un ciclo
// ---------------------------------------------------------------------
if ($cicloId !== null && $divisionId !== null) {
    $consulta = $pdo->prepare(
        "SELECT c.id AS ciclo_id, c.anio_lectivo, d.id AS division_id, d.nombre AS division, a.numero
         FROM ciclos_lectivos c
         JOIN divisiones d ON d.id = ?
         JOIN anios a      ON a.id = d.anio_id
         WHERE c.id = ? AND c.estado IN ('cerrado', 'archivado')"
    );
    $consulta->execute([$divisionId, $cicloId]);
    $contexto = $consulta->fetch();

    if ($contexto === false) {
        no_encontrado('Ese ciclo o esa división no está disponible.');
    }

    $consulta = $pdo->prepare(
        "SELECT md.id, m.nombre,
                (SELECT COUNT(*) FROM documentos doc
                  WHERE doc.materia_division_id = md.id AND doc.estado = 'publicado') AS total
         FROM materias_division md
         JOIN materias m ON m.id = md.materia_id
         WHERE md.ciclo_id = ? AND md.division_id = ?
         ORDER BY m.nombre"
    );
    $consulta->execute([$cicloId, $divisionId]);
    $materias = $consulta->fetchAll();

    $nombreDivision = $contexto['numero'] . '° ' . $contexto['division'];

    $titulo = $nombreDivision . ' - Ciclo ' . $contexto['anio_lectivo'];
    require __DIR__ . '/../app/views/encabezado.php';

    migas([
        ['Inicio', url('index.php')],
        ['Ciclos anteriores', url('historico.php')],
        ['Ciclo ' . $contexto['anio_lectivo'], url('historico.php?ciclo=' . $cicloId)],
        [$nombreDivision, null],
    ]);
    ?>

    <h1 class="titulo-pagina"><?= e($nombreDivision) ?></h1>
    <p class="subtitulo">Ciclo lectivo <?= e((string) $contexto['anio_lectivo']) ?> &middot; Elegí la materia.</p>

    <?php if (count($materias) === 0): ?>
        <div class="estado-vacio">Esta división no tuvo materias cargadas en ese ciclo.</div>
    <?php else: ?>
        <section class="grilla" aria-label="Materias">
            <?php foreach ($materias as $materia): ?>
                <a class="tarjeta" href="<?= e(url('historico_materia.php?id=' . $materia['id'])) ?>">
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
    <?php
    exit;
}

// ---------------------------------------------------------------------
// Nivel 2: divisiones de un ciclo
// ---------------------------------------------------------------------
if ($cicloId !== null) {
    $consulta = $pdo->prepare(
        "SELECT id, anio_lectivo FROM ciclos_lectivos WHERE id = ? AND estado IN ('cerrado', 'archivado')"
    );
    $consulta->execute([$cicloId]);
    $ciclo = $consulta->fetch();

    if ($ciclo === false) {
        no_encontrado('Ese ciclo lectivo no está disponible.');
    }

    // En el historial se muestran todas las divisiones que tuvieron materias, incluso las desactivadas hoy.
    $consulta = $pdo->prepare(
        'SELECT d.id, d.nombre, a.numero, a.nombre AS anio_nombre, COUNT(md.id) AS materias
         FROM materias_division md
         JOIN divisiones d ON d.id = md.division_id
         JOIN anios a      ON a.id = d.anio_id
         WHERE md.ciclo_id = ?
         GROUP BY d.id, d.nombre, a.numero, a.nombre
         ORDER BY a.numero, d.id'
    );
    $consulta->execute([$cicloId]);

    $porAnio = [];
    foreach ($consulta->fetchAll() as $fila) {
        $porAnio[(int) $fila['numero']]['nombre'] = $fila['anio_nombre'];
        $porAnio[(int) $fila['numero']]['divisiones'][] = $fila;
    }

    $titulo = 'Ciclo ' . $ciclo['anio_lectivo'];
    require __DIR__ . '/../app/views/encabezado.php';

    migas([
        ['Inicio', url('index.php')],
        ['Ciclos anteriores', url('historico.php')],
        ['Ciclo ' . $ciclo['anio_lectivo'], null],
    ]);
    ?>

    <h1 class="titulo-pagina">Ciclo <?= e((string) $ciclo['anio_lectivo']) ?></h1>
    <p class="subtitulo">Elegí el año y la división.</p>

    <?php if (count($porAnio) === 0): ?>
        <div class="estado-vacio">Ese ciclo no tiene divisiones con materias cargadas.</div>
    <?php else: ?>
        <?php foreach ($porAnio as $grupo): ?>
            <h2><?= e($grupo['nombre']) ?></h2>
            <section class="grilla" aria-label="<?= e($grupo['nombre']) ?>">
                <?php foreach ($grupo['divisiones'] as $fila): ?>
                    <a class="tarjeta" href="<?= e(url('historico.php?ciclo=' . $cicloId . '&division=' . $fila['id'])) ?>">
                        <span class="tarjeta__principal"><?= e($fila['numero'] . '° ' . $fila['nombre']) ?></span>
                        <span class="tarjeta__secundario">división</span>
                    </a>
                <?php endforeach; ?>
            </section>
        <?php endforeach; ?>
    <?php endif; ?>

    <?php require __DIR__ . '/../app/views/pie.php'; ?>
    <?php
    exit;
}

// ---------------------------------------------------------------------
// Nivel 1: lista de ciclos anteriores
// ---------------------------------------------------------------------
$ciclos = $pdo->query(
    "SELECT id, anio_lectivo, estado FROM ciclos_lectivos
     WHERE estado IN ('cerrado', 'archivado')
     ORDER BY anio_lectivo DESC"
)->fetchAll();

$titulo = 'Ciclos anteriores';
require __DIR__ . '/../app/views/encabezado.php';

migas([
    ['Inicio', url('index.php')],
    ['Ciclos anteriores', null],
]);
?>

<h1 class="titulo-pagina">Ciclos anteriores</h1>
<p class="subtitulo">Materiales de años lectivos que ya terminaron.</p>

<?php if (count($ciclos) === 0): ?>
    <div class="estado-vacio">Todavía no hay ciclos anteriores.</div>
<?php else: ?>
    <section class="grilla" aria-label="Ciclos anteriores">
        <?php foreach ($ciclos as $fila): ?>
            <a class="tarjeta" href="<?= e(url('historico.php?ciclo=' . $fila['id'])) ?>">
                <span class="tarjeta__principal"><?= e((string) $fila['anio_lectivo']) ?></span>
                <span class="tarjeta__secundario">ciclo lectivo</span>
            </a>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/../app/views/pie.php'; ?>
