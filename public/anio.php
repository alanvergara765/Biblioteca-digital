<?php
/**
 * Archivo: public/anio.php
 * Muestra las divisiones de un año. Ejemplo de uso: anio.php?id=3
 */
declare(strict_types=1);

require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/includes/funciones.php';

$id = id_desde_get();
if ($id === null) {
    no_encontrado();
}

$pdo = conectar();

// Consulta preparada: el "?" se reemplaza de forma segura por el valor recibido.
$consulta = $pdo->prepare('SELECT id, numero, nombre FROM anios WHERE id = ?');
$consulta->execute([$id]);
$anio = $consulta->fetch();

if ($anio === false) {
    no_encontrado('Ese año no existe.');
}

$consulta = $pdo->prepare('SELECT id, nombre FROM divisiones WHERE anio_id = ? AND activa = 1 ORDER BY id');
$consulta->execute([$id]);
$divisiones = $consulta->fetchAll();

$titulo = $anio['nombre'];
require __DIR__ . '/../app/views/encabezado.php';

migas([
    ['Inicio', url('index.php')],
    [$anio['nombre'], null],
]);
?>

<h1 class="titulo-pagina"><?= e($anio['nombre']) ?></h1>
<p class="subtitulo">Elegí tu división.</p>

<?php if (count($divisiones) === 0): ?>
    <div class="estado-vacio">Todavía no hay divisiones cargadas para este año.</div>
<?php else: ?>
    <section class="grilla" aria-label="Divisiones">
        <?php foreach ($divisiones as $division): ?>
            <a class="tarjeta" href="<?= e(url('division.php?id=' . $division['id'])) ?>">
                <span class="tarjeta__principal"><?= e((string) $anio['numero']) ?>° <?= e($division['nombre']) ?></span>
                <span class="tarjeta__secundario">división</span>
            </a>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/../app/views/pie.php'; ?>
