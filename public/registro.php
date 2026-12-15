<?php
/**
 * Archivo: public/registro.php
 * Registro de profesores. La cuenta queda "pendiente" hasta que un
 * administrador la apruebe.
 */
declare(strict_types=1);

require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/includes/funciones.php';
require_once __DIR__ . '/../app/includes/sesion.php';
require_once __DIR__ . '/../app/includes/validacion.php';

iniciar_sesion_segura();

$mensajeExito = 'Recibimos tu solicitud de registro. Un administrador la revisará y, '
              . 'cuando la apruebe, vas a poder iniciar sesión. '
              . 'Si ya habías solicitado el registro con ese email, no hace falta repetirlo.';

$errores  = [];
$nombre   = '';
$apellido = '';
$email    = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_exigir();

    $nombre   = post_texto('nombre');
    $apellido = post_texto('apellido');
    $email    = mb_strtolower(post_texto('email'));
    $clave    = post_crudo('clave');
    $clave2   = post_crudo('clave2');

    // Campo trampa: las personas no lo ven, los robots sí lo completan.
    if (post_texto('web') !== '') {
        flash('exito', $mensajeExito);
        header('Location: ' . url('registro.php'));
        exit;
    }

    if (!nombre_valido($nombre)) {
        $errores[] = 'Escribí un nombre válido (entre 2 y 60 letras).';
    }
    if (!nombre_valido($apellido)) {
        $errores[] = 'Escribí un apellido válido (entre 2 y 60 letras).';
    }
    if (!email_valido($email)) {
        $errores[] = 'Escribí un email válido.';
    }
    $errores = array_merge($errores, clave_errores($clave));
    if ($clave !== $clave2) {
        $errores[] = 'Las dos contraseñas no coinciden.';
    }

    if (count($errores) === 0) {
        // La contraseña se guarda convertida en un "hash": no se puede volver al texto original.
        $hash = password_hash($clave, PASSWORD_DEFAULT);

        $pdo = conectar();

        $consulta = $pdo->prepare('SELECT id FROM usuarios WHERE email = ?');
        $consulta->execute([$email]);

        if ($consulta->fetch() === false) {
            try {
                $consulta = $pdo->prepare(
                    "INSERT INTO usuarios (rol_id, nombre, apellido, email, password_hash, estado)
                     SELECT id, ?, ?, ?, ?, 'pendiente' FROM roles WHERE nombre = 'profesor'"
                );
                $consulta->execute([$nombre, $apellido, $email, $hash]);
            } catch (PDOException $excepcion) {
                // 23000 = email repetido (dos envíos al mismo tiempo). Cualquier otro error se informa.
                if ($excepcion->getCode() !== '23000') {
                    throw $excepcion;
                }
            }
        }

        // Se muestra el mismo mensaje exista o no el email, para no revelar quién tiene cuenta.
        flash('exito', $mensajeExito);
        header('Location: ' . url('registro.php'));
        exit;
    }
}

$titulo = 'Registro de profesores';
require __DIR__ . '/../app/views/encabezado.php';

migas([
    ['Inicio', url('index.php')],
    ['Registro de profesores', null],
]);
?>

<h1 class="titulo-pagina">Registro de profesores</h1>
<p class="subtitulo">Completá tus datos. Un administrador va a revisar tu solicitud antes de habilitarte.</p>

<?php if (count($errores) > 0): ?>
    <div class="aviso aviso--error" role="alert">
        <strong>Revisá los siguientes puntos:</strong>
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
        <label for="nombre">Nombre</label>
        <input type="text" id="nombre" name="nombre" maxlength="60" required
               autocomplete="given-name" value="<?= e($nombre) ?>">
    </div>

    <div class="campo">
        <label for="apellido">Apellido</label>
        <input type="text" id="apellido" name="apellido" maxlength="60" required
               autocomplete="family-name" value="<?= e($apellido) ?>">
    </div>

    <div class="campo">
        <label for="email">Email</label>
        <input type="email" id="email" name="email" maxlength="150" required
               autocomplete="email" value="<?= e($email) ?>">
    </div>

    <div class="campo">
        <label for="clave">Contraseña</label>
        <input type="password" id="clave" name="clave" maxlength="72" required
               autocomplete="new-password">
        <p class="ayuda">Mínimo 10 caracteres, con al menos una letra y un número.</p>
    </div>

    <div class="campo">
        <label for="clave2">Repetir contraseña</label>
        <input type="password" id="clave2" name="clave2" maxlength="72" required
               autocomplete="new-password">
    </div>

    <!-- Campo trampa contra robots: no completar -->
    <div class="campo-trampa" aria-hidden="true">
        <label for="web">No completar este campo</label>
        <input type="text" id="web" name="web" tabindex="-1" autocomplete="off">
    </div>

    <button class="boton boton--azul" type="submit">Solicitar registro</button>
</form>

<p class="enlace-secundario">¿Ya tenés cuenta? <a href="<?= e(url('login.php')) ?>">Ingresar</a></p>

<?php require __DIR__ . '/../app/views/pie.php'; ?>
