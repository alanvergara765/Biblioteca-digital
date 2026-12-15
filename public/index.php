<?php
/**
 * Archivo: public/index.php
 * Página de inicio: muestra los años (1° a 7°).
 */
declare(strict_types=1);

require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/includes/funciones.php';
require_once __DIR__ . '/../app/includes/sesion.php';
require_once __DIR__ . '/../app/includes/autenticacion.php';
require_once __DIR__ . '/../app/includes/historico.php';

$pdo = conectar();

// Consulta fija, sin datos del usuario: no hace falta prepararla.
$anios = $pdo->query('SELECT id, numero, nombre FROM anios ORDER BY numero')->fetchAll();
$ciclo = ciclo_activo($pdo);

// ¿Se muestra el enlace a los ciclos anteriores? Depende de la política de la escuela.
$hayHistorico = false;
if (puede_ver_historico(politica_historico($pdo), usuario_para_historico())) {
    $hayHistorico = (int) $pdo->query(
        "SELECT COUNT(*) FROM ciclos_lectivos WHERE estado IN ('cerrado', 'archivado')"
    )->fetchColumn() > 0;
}

$titulo = 'Inicio';
require __DIR__ . '/../app/views/encabezado.php';
?>

<section class="portada">
    <h1>Biblioteca Digital Escolar</h1>
    <p>Todos los materiales de tu año, en un solo lugar.</p>
    <?php if ($ciclo !== null): ?>
        <span class="ciclo">Ciclo lectivo <?= e((string) $ciclo['anio_lectivo']) ?></span>
    <?php endif; ?>
    <?php if ($ciclo === null): ?>
        <p class="subtitulo">En este momento no hay un ciclo lectivo activo.</p>
    <?php endif; ?>
    <?php if ($hayHistorico): ?>
        <p><a href="<?= e(url('historico.php')) ?>">Consultar ciclos anteriores</a></p>
    <?php endif; ?>
</section>

<?php if (count($anios) === 0): ?>
    <div class="estado-vacio">Todavía no hay años cargados en el sistema.</div>
<?php else: ?>
    <section class="grilla" aria-label="Elegí tu año">
        <?php foreach ($anios as $anio): ?>
            <a class="tarjeta" href="<?= e(url('anio.php?id=' . $anio['id'])) ?>">
                <span class="tarjeta__principal"><?= e((string) $anio['numero']) ?>°</span>
                <span class="tarjeta__secundario">año</span>
            </a>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/../app/views/pie.php'; ?>
