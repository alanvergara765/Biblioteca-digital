<?php
/**
 * Archivo: public/admin/documentos.php
 * Gestión de todos los materiales: buscar, ver, ocultar, publicar, eliminar y restaurar.
 * Nada se borra físicamente: "eliminar" solo cambia el estado y el archivo se conserva.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/database.php';
require_once __DIR__ . '/../../app/includes/funciones.php';
require_once __DIR__ . '/../../app/includes/sesion.php';
require_once __DIR__ . '/../../app/includes/validacion.php';
require_once __DIR__ . '/../../app/includes/autenticacion.php';

$usuario = requerir_rol('administrador');

$pdo = conectar();

const DOCUMENTOS_POR_PAGINA = 20;

$estados = [
    'vigentes'  => 'Vigentes (publicados y ocultos)',
    'publicado' => 'Publicados',
    'oculto'    => 'Ocultos',
    'eliminado' => 'Eliminados',
    'todos'     => 'Todos',
];

/** Lee y valida los filtros desde $_GET o $_POST. */
function filtros_desde(array $origen, array $estados): array
{
    $estado = (isset($origen['estado']) && is_string($origen['estado']) && isset($estados[$origen['estado']]))
        ? $origen['estado']
        : 'vigentes';

    $division = filter_var($origen['division'] ?? null, FILTER_VALIDATE_INT);
    $division = ($division === false || $division < 1) ? null : $division;

    $q = (isset($origen['q']) && is_string($origen['q'])) ? mb_substr(trim($origen['q']), 0, 100) : '';

    $pagina = filter_var($origen['pagina'] ?? 1, FILTER_VALIDATE_INT);
    $pagina = ($pagina === false || $pagina < 1) ? 1 : $pagina;

    return ['estado' => $estado, 'division' => $division, 'q' => $q, 'pagina' => $pagina];
}

/** Arma el texto de la dirección con los filtros (sin valores por defecto). */
function consulta_filtros(array $f, array $cambios = []): string
{
    $f = array_merge($f, $cambios);
    $p = [];
    if ($f['estado'] !== 'vigentes') {
        $p['estado'] = $f['estado'];
    }
    if ($f['division'] !== null) {
        $p['division'] = $f['division'];
    }
    if ($f['q'] !== '') {
        $p['q'] = $f['q'];
    }
    if ($f['pagina'] > 1) {
        $p['pagina'] = $f['pagina'];
    }

    return http_build_query($p);
}

/** Dibuja un botón que envía una acción sobre un documento, conservando los filtros. */
function boton_documento(string $accion, string $texto, string $clase, array $doc, array $f, ?string $confirmar = null): string
{
    $atributo = $confirmar !== null ? ' data-confirmar="' . e($confirmar) . '"' : '';

    return '<form method="post" action=""' . $atributo . '>'
         . csrf_campo()
         . '<input type="hidden" name="accion" value="' . e($accion) . '">'
         . '<input type="hidden" name="id" value="' . e((string) $doc['id']) . '">'
         . '<input type="hidden" name="estado" value="' . e($f['estado']) . '">'
         . '<input type="hidden" name="division" value="' . e((string) ($f['division'] ?? '')) . '">'
         . '<input type="hidden" name="q" value="' . e($f['q']) . '">'
         . '<input type="hidden" name="pagina" value="' . e((string) $f['pagina']) . '">'
         . '<button class="boton ' . e($clase) . '" type="submit">' . e($texto) . '</button>'
         . '</form>';
}

// ---------------------------------------------------------------------
// Acciones (POST con sello CSRF)
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_exigir();

    $filtros = filtros_desde($_POST, $estados);
    $accion  = post_texto('accion');
    $id      = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

    $operaciones = [
        'ocultar' => [
            "UPDATE documentos SET estado = 'oculto' WHERE id = ? AND estado = 'publicado'",
            'Material oculto: los alumnos ya no lo ven.',
        ],
        'publicar' => [
            "UPDATE documentos SET estado = 'publicado' WHERE id = ? AND estado = 'oculto'",
            'Material publicado: los alumnos ya pueden verlo.',
        ],
        'eliminar' => [
            "UPDATE documentos SET estado = 'eliminado' WHERE id = ? AND estado IN ('publicado', 'oculto')",
            'Material eliminado. El archivo se conserva en el servidor y se puede restaurar.',
        ],
        'restaurar' => [
            "UPDATE documentos SET estado = 'oculto' WHERE id = ? AND estado = 'eliminado'",
            'Material restaurado como oculto. Publicalo cuando quieras que se vea.',
        ],
    ];

    if (!isset($operaciones[$accion]) || $id === false || $id === null || $id < 1) {
        flash('error', 'La acción solicitada no es válida.');
    } else {
        [$sql, $mensajeExito] = $operaciones[$accion];

        $consulta = $pdo->prepare($sql);
        $consulta->execute([$id]);

        if ($consulta->rowCount() === 1) {
            flash('exito', $mensajeExito);
        } else {
            flash('error', 'No se pudo aplicar la acción. Puede que el material ya haya cambiado.');
        }
    }

    $texto = consulta_filtros($filtros);
    header('Location: ' . url('admin/documentos.php' . ($texto !== '' ? '?' . $texto : '')));
    exit;
}

// ---------------------------------------------------------------------
// Listado con filtros y paginación
// ---------------------------------------------------------------------
$filtros = filtros_desde($_GET, $estados);

$condiciones = [];
$parametros  = [];

if ($filtros['estado'] === 'vigentes') {
    $condiciones[] = "doc.estado IN ('publicado', 'oculto')";
} elseif ($filtros['estado'] !== 'todos') {
    $condiciones[] = 'doc.estado = ?';
    $parametros[]  = $filtros['estado'];
}
if ($filtros['division'] !== null) {
    $condiciones[] = 'd.id = ?';
    $parametros[]  = $filtros['division'];
}
if ($filtros['q'] !== '') {
    $condiciones[] = 'doc.titulo LIKE ?';
    $parametros[]  = '%' . addcslashes($filtros['q'], '%_\\') . '%';
}

$desde = 'FROM documentos doc
          JOIN materias_division md ON md.id = doc.materia_division_id
          JOIN materias m           ON m.id = md.materia_id
          JOIN divisiones d         ON d.id = md.division_id
          JOIN anios a              ON a.id = d.anio_id
          JOIN ciclos_lectivos c    ON c.id = md.ciclo_id
          JOIN usuarios u           ON u.id = doc.subido_por';
$donde = count($condiciones) > 0 ? ' WHERE ' . implode(' AND ', $condiciones) : '';

$consulta = $pdo->prepare('SELECT COUNT(*) ' . $desde . $donde);
$consulta->execute($parametros);
$total = (int) $consulta->fetchColumn();

$paginas = max(1, (int) ceil($total / DOCUMENTOS_POR_PAGINA));
if ($filtros['pagina'] > $paginas) {
    $filtros['pagina'] = $paginas;
}
$salto = ($filtros['pagina'] - 1) * DOCUMENTOS_POR_PAGINA;

$consulta = $pdo->prepare(
    'SELECT doc.id, doc.titulo, doc.estado, doc.tamano_bytes, doc.fecha_publicacion,
            m.nombre AS materia, a.numero, d.nombre AS division, c.anio_lectivo,
            CONCAT(u.nombre, " ", u.apellido) AS autor '
    . $desde . $donde
    . ' ORDER BY doc.fecha_publicacion DESC, doc.id DESC'
    . ' LIMIT ' . (int) DOCUMENTOS_POR_PAGINA . ' OFFSET ' . (int) $salto
);
$consulta->execute($parametros);
$documentos = $consulta->fetchAll();

$divisiones = $pdo->query(
    'SELECT d.id, d.nombre, a.numero FROM divisiones d JOIN anios a ON a.id = d.anio_id ORDER BY a.numero, d.id'
)->fetchAll();

$titulo = 'Documentos';
$seccionAdmin = 'documentos';
require __DIR__ . '/../../app/views/encabezado.php';

migas([
    ['Inicio', url('index.php')],
    ['Administración', url('admin/index.php')],
    ['Documentos', null],
]);
?>

<h1 class="titulo-pagina">Documentos</h1>
<p class="subtitulo">Todos los materiales del sistema. Nada se borra: los eliminados se pueden restaurar.</p>

<?php require __DIR__ . '/../../app/views/menu_admin.php'; ?>

<form class="form-linea form-linea--agregar" method="get" action="">
    <label for="estado">Estado</label>
    <select id="estado" name="estado">
        <?php foreach ($estados as $clave => $texto): ?>
            <option value="<?= e($clave) ?>" <?= $clave === $filtros['estado'] ? 'selected' : '' ?>><?= e($texto) ?></option>
        <?php endforeach; ?>
    </select>

    <label for="division">División</label>
    <select id="division" name="division">
        <option value="">Todas</option>
        <?php foreach ($divisiones as $fila): ?>
            <option value="<?= e((string) $fila['id']) ?>" <?= $filtros['division'] === (int) $fila['id'] ? 'selected' : '' ?>>
                <?= e($fila['numero'] . '° ' . $fila['nombre']) ?>
            </option>
        <?php endforeach; ?>
    </select>

    <input type="text" name="q" maxlength="100" placeholder="Buscar por título" aria-label="Buscar por título"
           value="<?= e($filtros['q']) ?>">

    <button class="boton boton--azul" type="submit">Filtrar</button>
    <a class="boton boton--claro" href="<?= e(url('admin/documentos.php')) ?>">Limpiar</a>
</form>

<p class="ayuda"><?= e((string) $total) ?> material(es) encontrado(s).</p>

<?php if (count($documentos) === 0): ?>
    <div class="estado-vacio">No hay materiales con estos filtros.</div>
<?php else: ?>
    <section class="lista-documentos" aria-label="Materiales">
        <?php foreach ($documentos as $doc): ?>
            <?php
            $claseEstado = match ($doc['estado']) {
                'publicado' => 'etiqueta--ok',
                'eliminado' => 'etiqueta--alerta',
                default     => 'etiqueta--propio',
            };
            ?>
            <article class="documento">
                <div class="documento__info">
                    <h2 class="documento__titulo">
                        <?= e($doc['titulo']) ?>
                        <span class="etiqueta <?= $claseEstado ?>"><?= e(ucfirst($doc['estado'])) ?></span>
                    </h2>
                    <p class="documento__datos">
                        <?= e($doc['materia']) ?> &middot; <?= e($doc['numero'] . '° ' . $doc['division']) ?>
                        &middot; Ciclo <?= e((string) $doc['anio_lectivo']) ?>
                    </p>
                    <p class="documento__datos">
                        Subido por <?= e($doc['autor']) ?>
                        &middot; <?= e(formato_fecha($doc['fecha_publicacion'])) ?>
                        &middot; <?= e(formato_tamano((int) $doc['tamano_bytes'])) ?>
                    </p>
                </div>

                <div class="documento__acciones">
                    <a class="boton boton--claro" target="_blank" rel="noopener"
                       href="<?= e(url('admin/archivo.php?id=' . $doc['id'])) ?>">Ver</a>
                    <a class="boton boton--claro"
                       href="<?= e(url('admin/archivo.php?id=' . $doc['id'] . '&descargar=1')) ?>">Descargar</a>

                    <?php if ($doc['estado'] === 'publicado'): ?>
                        <?= boton_documento('ocultar', 'Ocultar', 'boton--claro', $doc, $filtros) ?>
                    <?php elseif ($doc['estado'] === 'oculto'): ?>
                        <?= boton_documento('publicar', 'Publicar', 'boton--azul', $doc, $filtros) ?>
                    <?php else: ?>
                        <?= boton_documento('restaurar', 'Restaurar', 'boton--azul', $doc, $filtros) ?>
                    <?php endif; ?>

                    <?php if ($doc['estado'] !== 'eliminado'): ?>
                        <?= boton_documento('eliminar', 'Eliminar', 'boton--peligro', $doc, $filtros,
                            '¿Eliminar este material? Los alumnos dejarán de verlo. El archivo se conserva y se puede restaurar.') ?>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </section>

    <?php if ($paginas > 1): ?>
        <nav class="paginacion" aria-label="Páginas">
            <?php if ($filtros['pagina'] > 1): ?>
                <a class="boton boton--claro" href="<?= e(url('admin/documentos.php?' . consulta_filtros($filtros, ['pagina' => $filtros['pagina'] - 1]))) ?>">&laquo; Anterior</a>
            <?php endif; ?>
            <span>Página <?= e((string) $filtros['pagina']) ?> de <?= e((string) $paginas) ?></span>
            <?php if ($filtros['pagina'] < $paginas): ?>
                <a class="boton boton--claro" href="<?= e(url('admin/documentos.php?' . consulta_filtros($filtros, ['pagina' => $filtros['pagina'] + 1]))) ?>">Siguiente &raquo;</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/../../app/views/pie.php'; ?>
