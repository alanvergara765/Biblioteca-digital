<?php
/**
 * Archivo: public/cuenta.php
 * Mi cuenta: datos básicos y cambio de contraseña (profesores y administradores).
 */
declare(strict_types=1);

require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/includes/funciones.php';
require_once __DIR__ . '/../app/includes/sesion.php';
require_once __DIR__ . '/../app/includes/validacion.php';
require_once __DIR__ . '/../app/includes/autenticacion.php';

$usuario = requerir_login();

$pdo     = conectar();
$errores = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_exigir();

    $actual = post_crudo('clave_actual');
    $nueva  = post_crudo('clave_nueva');
    $nueva2 = post_crudo('clave_nueva2');

    $consulta = $pdo->prepare('SELECT password_hash FROM usuarios WHERE id = ?');
    $consulta->execute([$usuario['id']]);
    $hashActual = (string) $consulta->fetchColumn();

    if (strlen($actual) > 200 || !password_verify($actual, $hashActual)) {
        // Si alguien con una sesión ajena prueba claves a ciegas, se le cierra la sesión.
        $_SESSION['cuenta_fallos'] = (int) ($_SESSION['cuenta_fallos'] ?? 0) + 1;
        if ($_SESSION['cuenta_fallos'] >= 5) {
            cerrar_sesion();
            iniciar_sesion_segura();
            flash('error', 'Demasiados intentos fallidos. Por seguridad se cerró tu sesión.');
            header('Location: ' . url('login.php'));
            exit;
        }
        $errores[] = 'La contraseña actual no es correcta.';
    } else {
        $errores = clave_errores($nueva);
        if ($nueva !== $nueva2) {
            $errores[] = 'Las dos contraseñas nuevas no coinciden.';
        }
        if ($nueva === $actual) {
            $errores[] = 'La contraseña nueva tiene que ser distinta de la actual.';
        }
    }

    if (count($errores) === 0) {
        $consulta = $pdo->prepare('UPDATE usuarios SET password_hash = ? WHERE id = ?');
        $consulta->execute([password_hash($nueva, PASSWORD_DEFAULT), $usuario['id']]);

        unset($_SESSION['cuenta_fallos']);
        regenerar_sesion();

        flash('exito', 'Contraseña actualizada correctamente.');
        header('Location: ' . url('cuenta.php'));
        exit;
    }
}

$titulo = 'Mi cuenta';
require __DIR__ . '/../app/views/encabezado.php';

migas([
    ['Inicio', url('index.php')],
    ['Mi cuenta', null],
]);
?>

<h1 class="titulo-pagina">Mi cuenta</h1>
<p class="subtitulo">
    <?= e($usuario['nombre'] . ' ' . $usuario['apellido']) ?> &middot;
    <?= e($usuario['email']) ?> &middot; <?= e(etiqueta_rol($usuario['rol'])) ?>
</p>

<h2>Cambiar contraseña</h2>

<?php if (count($errores) > 0): ?>
    <div class="aviso aviso--error" role="alert">
        <strong>No se pudo cambiar la contraseña:</strong>
        <ul class="lista-errores">
            <?php foreach ($errores as $error): ?>
                <li><?= e($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form class="formulario" method="post" action="" novalidate>
    <?= csrf_campo() ?>

    <div class="campo">
        <label for="clave_actual">Contraseña actual</label>
        <input type="password" id="clave_actual" name="clave_actual" maxlength="200" required autocomplete="current-password">
    </div>

    <div class="campo">
        <label for="clave_nueva">Contraseña nueva</label>
        <input type="password" id="clave_nueva" name="clave_nueva" maxlength="72" required autocomplete="new-password">
        <p class="ayuda">Mínimo 10 caracteres, con al menos una letra y un número.</p>
    </div>

    <div class="campo">
        <label for="clave_nueva2">Repetir contraseña nueva</label>
        <input type="password" id="clave_nueva2" name="clave_nueva2" maxlength="72" required autocomplete="new-password">
    </div>

    <button class="boton boton--azul" type="submit">Cambiar contraseña</button>
</form>

<?php require __DIR__ . '/../app/views/pie.php'; ?>
