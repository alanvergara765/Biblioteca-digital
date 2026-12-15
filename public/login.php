<?php
/**
 * Archivo: public/login.php
 * Inicio de sesión de profesores y administradores.
 */
declare(strict_types=1);

require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/includes/funciones.php';
require_once __DIR__ . '/../app/includes/sesion.php';
require_once __DIR__ . '/../app/includes/validacion.php';
require_once __DIR__ . '/../app/includes/autenticacion.php';

iniciar_sesion_segura();

// Si ya inició sesión, no tiene sentido mostrar el formulario.
$yaLogueado = usuario_actual();
if ($yaLogueado !== null) {
    header('Location: ' . destino_por_rol($yaLogueado['rol']));
    exit;
}

$mensaje = '';
$tipoMensaje = 'error';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_exigir();

    $email = mb_strtolower(post_texto('email'));
    $clave = post_crudo('clave');

    $resultado = intentar_login($email, $clave);

    if ($resultado['estado'] === 'ok') {
        $usuario = usuario_actual();
        flash('exito', 'Iniciaste sesión correctamente.');
        header('Location: ' . destino_por_rol($usuario['rol'] ?? ''));
        exit;
    }

    $mensaje = $resultado['mensaje'];
}

$titulo = 'Ingresar';
require __DIR__ . '/../app/views/encabezado.php';

migas([
    ['Inicio', url('index.php')],
    ['Ingresar', null],
]);
?>

<h1 class="titulo-pagina">Ingresar</h1>
<p class="subtitulo">Acceso para profesores y administradores. Los alumnos no necesitan cuenta.</p>

<?php if ($mensaje !== ''): ?>
    <div class="aviso aviso--<?= $tipoMensaje ?>" role="alert"><?= e($mensaje) ?></div>
<?php endif; ?>

<form class="formulario" method="post" action="" novalidate>
    <?= csrf_campo() ?>

    <div class="campo">
        <label for="email">Email</label>
        <input type="email" id="email" name="email" maxlength="150" required
               autocomplete="email" value="<?= e($email) ?>">
    </div>

    <div class="campo">
        <label for="clave">Contraseña</label>
        <input type="password" id="clave" name="clave" maxlength="200" required
               autocomplete="current-password">
    </div>

    <button class="boton boton--azul" type="submit">Ingresar</button>
</form>

<p class="enlace-secundario">
    ¿Sos profesor y todavía no tenés cuenta? <a href="<?= e(url('registro.php')) ?>">Solicitar registro</a>
</p>

<?php require __DIR__ . '/../app/views/pie.php'; ?>
