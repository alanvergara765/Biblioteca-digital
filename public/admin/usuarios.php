<?php
/**
 * Archivo: public/admin/usuarios.php
 * Gestión de cuentas de profesores: aprobar, rechazar, suspender, reactivar y desbloquear.
 * Las cuentas de administrador se muestran pero no se pueden modificar desde acá.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/database.php';
require_once __DIR__ . '/../../app/includes/funciones.php';
require_once __DIR__ . '/../../app/includes/sesion.php';
require_once __DIR__ . '/../../app/includes/validacion.php';
require_once __DIR__ . '/../../app/includes/autenticacion.php';

$usuario = requerir_rol('administrador');

$pdo = conectar();

$filtros = [
    'todos'      => 'Todos',
    'pendiente'  => 'Pendientes',
    'activo'     => 'Activos',
    'suspendido' => 'Suspendidos',
];

/** Dibuja un botón que envía un formulario con una acción sobre un usuario. */
function boton_usuario(string $accion, string $texto, string $clase, array $fila, string $volver, ?string $confirmar = null): string
{
    $atributo = $confirmar !== null ? ' data-confirmar="' . e($confirmar) . '"' : '';

    return '<form method="post" action=""' . $atributo . '>'
         . csrf_campo()
         . '<input type="hidden" name="accion" value="' . e($accion) . '">'
         . '<input type="hidden" name="usuario_id" value="' . e((string) $fila['id']) . '">'
         . '<input type="hidden" name="volver" value="' . e($volver) . '">'
         . '<button class="boton ' . e($clase) . '" type="submit">' . e($texto) . '</button>'
         . '</form>';
}

// ---------------------------------------------------------------------
// Acciones (llegan por POST, con sello CSRF)
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_exigir();

    $accion = post_texto('accion');
    $volver = post_texto('volver');
    if (!isset($filtros[$volver])) {
        $volver = 'todos';
    }

    $idObjetivo = filter_input(INPUT_POST, 'usuario_id', FILTER_VALIDATE_INT);

    // Solo se puede actuar sobre cuentas de profesor.
    $soloProfesores = "rol_id = (SELECT id FROM roles WHERE nombre = 'profesor')";

    $operaciones = [
        'aprobar' => [
            "UPDATE usuarios SET estado = 'activo' WHERE id = ? AND estado = 'pendiente' AND $soloProfesores",
            'Cuenta aprobada. El profesor ya puede iniciar sesión.',
        ],
        'rechazar' => [
            "DELETE FROM usuarios WHERE id = ? AND estado = 'pendiente' AND $soloProfesores",
            'Solicitud rechazada y eliminada.',
        ],
        'suspender' => [
            "UPDATE usuarios SET estado = 'suspendido' WHERE id = ? AND estado = 'activo' AND $soloProfesores",
            'Cuenta suspendida. El profesor ya no puede ingresar.',
        ],
        'reactivar' => [
            "UPDATE usuarios SET estado = 'activo', intentos_fallidos = 0, bloqueado_hasta = NULL
             WHERE id = ? AND estado = 'suspendido' AND $soloProfesores",
            'Cuenta reactivada.',
        ],
        'desbloquear' => [
            "UPDATE usuarios SET intentos_fallidos = 0, bloqueado_hasta = NULL WHERE id = ? AND $soloProfesores",
            'Cuenta desbloqueada.',
        ],
    ];

    if (!isset($operaciones[$accion]) || $idObjetivo === false || $idObjetivo === null || $idObjetivo < 1) {
        flash('error', 'La acción solicitada no es válida.');
    } else {
        [$sql, $mensajeExito] = $operaciones[$accion];

        $consulta = $pdo->prepare($sql);
        $consulta->execute([$idObjetivo]);

        if ($consulta->rowCount() === 1) {
            flash('exito', $mensajeExito);
        } else {
            flash('error', 'No se pudo aplicar la acción. Puede que la cuenta ya haya cambiado.');
        }
    }

    header('Location: ' . url('admin/usuarios.php?estado=' . $volver));
    exit;
}

// ---------------------------------------------------------------------
// Listado
// ---------------------------------------------------------------------
$filtro = $_GET['estado'] ?? 'todos';
if (!is_string($filtro) || !isset($filtros[$filtro])) {
    $filtro = 'todos';
}

// Con ?rol=profesor se muestran solo las cuentas de profesores (lo usan las tarjetas del panel).
$verSoloProfesores = (($_GET['rol'] ?? '') === 'profesor');

// Cantidad de cuentas por estado, para mostrar en las pestañas
$conteos = ['todos' => 0, 'pendiente' => 0, 'activo' => 0, 'suspendido' => 0];
foreach ($pdo->query('SELECT estado, COUNT(*) AS total FROM usuarios GROUP BY estado')->fetchAll() as $fila) {
    $conteos[$fila['estado']] = (int) $fila['total'];
    $conteos['todos'] += (int) $fila['total'];
}

$sql = "SELECT u.id, u.nombre, u.apellido, u.email, u.estado, u.creado_en, u.ultimo_acceso,
               (u.bloqueado_hasta IS NOT NULL AND u.bloqueado_hasta > NOW()) AS bloqueado,
               r.nombre AS rol
        FROM usuarios u
        JOIN roles r ON r.id = u.rol_id";
$parametros  = [];
$condiciones = [];
if ($filtro !== 'todos') {
    $condiciones[] = 'u.estado = ?';
    $parametros[]  = $filtro;
}
if ($verSoloProfesores) {
    $condiciones[] = "r.nombre = 'profesor'";
}
if (count($condiciones) > 0) {
    $sql .= ' WHERE ' . implode(' AND ', $condiciones);
}
$sql .= " ORDER BY (u.estado = 'pendiente') DESC, r.id DESC, u.apellido, u.nombre";

$consulta = $pdo->prepare($sql);
$consulta->execute($parametros);
$usuarios = $consulta->fetchAll();

$titulo = 'Usuarios';
$seccionAdmin = 'usuarios';
require __DIR__ . '/../../app/views/encabezado.php';

migas([
    ['Inicio', url('index.php')],
    ['Administración', url('admin/index.php')],
    ['Usuarios', null],
]);
?>

<h1 class="titulo-pagina">Usuarios</h1>
<p class="subtitulo">Aprobá las solicitudes de registro y administrá las cuentas de los profesores.</p>

<?php require __DIR__ . '/../../app/views/menu_admin.php'; ?>

<nav class="filtros" aria-label="Filtrar por estado">
    <?php foreach ($filtros as $clave => $texto): ?>
        <a href="<?= e(url('admin/usuarios.php?estado=' . $clave)) ?>"
           class="filtros__item <?= $clave === $filtro ? 'filtros__item--activo' : '' ?>">
            <?= e($texto) ?> (<?= e((string) $conteos[$clave]) ?>)
        </a>
    <?php endforeach; ?>
</nav>

<?php if ($verSoloProfesores): ?>
    <p class="ayuda">
        Mostrando solo cuentas de profesores.
        <a href="<?= e(url('admin/usuarios.php?estado=' . $filtro)) ?>">Ver todas las cuentas</a>
    </p>
<?php endif; ?>

<?php if (count($usuarios) === 0): ?>
    <div class="estado-vacio">No hay cuentas en esta categoría.</div>
<?php else: ?>
    <section class="lista-documentos" aria-label="Cuentas">
        <?php foreach ($usuarios as $fila): ?>
            <?php
            $esProfesor = $fila['rol'] === 'profesor';
            $claseEstado = match ($fila['estado']) {
                'activo'     => 'etiqueta--ok',
                'suspendido' => 'etiqueta--alerta',
                default      => 'etiqueta--propio',
            };
            ?>
            <article class="documento">
                <div class="documento__info">
                    <h2 class="documento__titulo">
                        <?= e($fila['nombre'] . ' ' . $fila['apellido']) ?>
                        <span class="etiqueta"><?= e(etiqueta_rol($fila['rol'])) ?></span>
                        <span class="etiqueta <?= $claseEstado ?>"><?= e(ucfirst($fila['estado'])) ?></span>
                        <?php if ((int) $fila['bloqueado'] === 1): ?>
                            <span class="etiqueta etiqueta--alerta">Bloqueada</span>
                        <?php endif; ?>
                    </h2>
                    <p class="documento__datos">
                        <?= e($fila['email']) ?>
                        &middot; Registro: <?= e(formato_fecha($fila['creado_en'])) ?>
                        &middot; Último acceso: <?= $fila['ultimo_acceso'] !== null ? e(formato_fecha($fila['ultimo_acceso'])) : 'nunca' ?>
                    </p>
                </div>

                <?php if ($esProfesor): ?>
                    <div class="documento__acciones">
                        <?php if ($fila['estado'] === 'pendiente'): ?>
                            <?= boton_usuario('aprobar', 'Aprobar', 'boton--azul', $fila, $filtro) ?>
                            <?= boton_usuario('rechazar', 'Rechazar', 'boton--peligro', $fila, $filtro,
                                '¿Rechazar y eliminar esta solicitud? Esta acción no se puede deshacer.') ?>
                        <?php elseif ($fila['estado'] === 'activo'): ?>
                            <a class="boton boton--claro" href="<?= e(url('admin/asignaciones.php?profesor=' . $fila['id'])) ?>">Materias</a>
                            <?= boton_usuario('suspender', 'Suspender', 'boton--peligro', $fila, $filtro,
                                '¿Suspender esta cuenta? El profesor no podrá ingresar hasta que la reactives.') ?>
                        <?php elseif ($fila['estado'] === 'suspendido'): ?>
                            <?= boton_usuario('reactivar', 'Reactivar', 'boton--azul', $fila, $filtro) ?>
                        <?php endif; ?>

                        <?php if ((int) $fila['bloqueado'] === 1): ?>
                            <?= boton_usuario('desbloquear', 'Desbloquear', 'boton--claro', $fila, $filtro) ?>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/../../app/views/pie.php'; ?>
