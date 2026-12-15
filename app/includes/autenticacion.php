<?php
/**
 * Archivo: app/includes/autenticacion.php
 * Inicio de sesión, usuario actual y control de permisos por rol.
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/funciones.php';
require_once __DIR__ . '/sesion.php';

const LOGIN_MAX_INTENTOS    = 5;    // intentos fallidos seguidos antes de bloquear
const LOGIN_BLOQUEO_MINUTOS = 15;   // minutos de bloqueo

/**
 * Devuelve los datos del usuario que inició sesión, o null si no hay nadie.
 * Se consulta la base en cada página: si un administrador suspende una cuenta,
 * el cambio se aplica enseguida y no recién cuando el usuario cierre sesión.
 */
function usuario_actual(): ?array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return null;
    }

    $id = $_SESSION['usuario_id'] ?? null;
    if (!is_int($id)) {
        return null;
    }

    $consulta = conectar()->prepare(
        "SELECT u.id, u.nombre, u.apellido, u.email, r.nombre AS rol
         FROM usuarios u
         JOIN roles r ON r.id = u.rol_id
         WHERE u.id = ? AND u.estado = 'activo'"
    );
    $consulta->execute([$id]);
    $usuario = $consulta->fetch();

    if ($usuario === false) {
        unset($_SESSION['usuario_id']);
        return null;
    }

    return $usuario;
}

/**
 * Exige que haya un usuario con sesión iniciada. Si no, lo manda a iniciar sesión.
 */
function requerir_login(): array
{
    iniciar_sesion_segura();

    $usuario = usuario_actual();
    if ($usuario === null) {
        flash('error', 'Iniciá sesión para continuar.');
        header('Location: ' . url('login.php'));
        exit;
    }

    return $usuario;
}

/**
 * Exige que el usuario tenga alguno de los roles indicados.
 * Ejemplo: requerir_rol('administrador');   requerir_rol('profesor', 'administrador');
 * La comprobación se hace en el SERVIDOR: ocultar un botón no alcanza como protección.
 */
function requerir_rol(string ...$roles): array
{
    $usuario = requerir_login();

    if (!in_array($usuario['rol'], $roles, true)) {
        prohibido();
    }

    return $usuario;
}

/** Texto para mostrar de cada rol. */
function etiqueta_rol(string $rol): string
{
    return match ($rol) {
        'administrador' => 'Administrador',
        'profesor'      => 'Profesor',
        default         => ucfirst($rol),
    };
}

/**
 * Dirección a la que se va después de iniciar sesión.
 * Cada rol entra a su propio panel.
 */
function destino_por_rol(string $rol): string
{
    return match ($rol) {
        'profesor'      => url('profesor/index.php'),
        'administrador' => url('admin/index.php'),
        default         => url('index.php'),
    };
}

/**
 * Intenta iniciar sesión. Devuelve ['estado' => ..., 'mensaje' => ...].
 * Estados: ok, error, pendiente, suspendido, bloqueado.
 */
function intentar_login(string $email, string $clave): array
{
    // Mensaje único para "email inexistente" y "clave incorrecta": no revela cuál falló.
    $generico = ['estado' => 'error', 'mensaje' => 'El email o la contraseña no son correctos.'];

    if ($email === '' || $clave === '' || strlen($clave) > 200) {
        return $generico;
    }

    $pdo = conectar();

    $consulta = $pdo->prepare(
        'SELECT id, password_hash, estado, intentos_fallidos,
                (bloqueado_hasta IS NOT NULL AND bloqueado_hasta > NOW()) AS bloqueado
         FROM usuarios
         WHERE email = ?'
    );
    $consulta->execute([$email]);
    $usuario = $consulta->fetch();

    if ($usuario === false) {
        // Se hace el mismo trabajo de cálculo para que la demora no delate si el email existe.
        password_hash($clave, PASSWORD_DEFAULT);
        return $generico;
    }

    if ((int) $usuario['bloqueado'] === 1) {
        return [
            'estado'  => 'bloqueado',
            'mensaje' => 'Por seguridad, el acceso está bloqueado temporalmente por demasiados '
                       . 'intentos. Probá de nuevo en unos minutos.',
        ];
    }

    if (!password_verify($clave, $usuario['password_hash'])) {
        $intentos = (int) $usuario['intentos_fallidos'] + 1;

        if ($intentos >= LOGIN_MAX_INTENTOS) {
            $consulta = $pdo->prepare(
                'UPDATE usuarios
                 SET intentos_fallidos = 0,
                     bloqueado_hasta = DATE_ADD(NOW(), INTERVAL ' . (int) LOGIN_BLOQUEO_MINUTOS . ' MINUTE)
                 WHERE id = ?'
            );
            $consulta->execute([$usuario['id']]);

            return [
                'estado'  => 'bloqueado',
                'mensaje' => 'Por seguridad, el acceso quedó bloqueado temporalmente por demasiados '
                           . 'intentos. Probá de nuevo en unos minutos.',
            ];
        }

        $consulta = $pdo->prepare('UPDATE usuarios SET intentos_fallidos = ? WHERE id = ?');
        $consulta->execute([$intentos, $usuario['id']]);

        return $generico;
    }

    // La contraseña es correcta. Ahora se mira el estado de la cuenta.
    if ($usuario['estado'] === 'pendiente') {
        return [
            'estado'  => 'pendiente',
            'mensaje' => 'Tu cuenta todavía está pendiente de aprobación. Un administrador tiene '
                       . 'que habilitarla antes de que puedas ingresar.',
        ];
    }
    if ($usuario['estado'] !== 'activo') {
        return [
            'estado'  => 'suspendido',
            'mensaje' => 'Tu cuenta no está habilitada. Consultá con la administración de la escuela.',
        ];
    }

    // Si el algoritmo de hash mejoró desde que se creó la cuenta, se actualiza.
    if (password_needs_rehash($usuario['password_hash'], PASSWORD_DEFAULT)) {
        $consulta = $pdo->prepare('UPDATE usuarios SET password_hash = ? WHERE id = ?');
        $consulta->execute([password_hash($clave, PASSWORD_DEFAULT), $usuario['id']]);
    }

    $consulta = $pdo->prepare(
        'UPDATE usuarios SET intentos_fallidos = 0, bloqueado_hasta = NULL, ultimo_acceso = NOW() WHERE id = ?'
    );
    $consulta->execute([$usuario['id']]);

    regenerar_sesion();
    $_SESSION['usuario_id'] = (int) $usuario['id'];

    return ['estado' => 'ok', 'mensaje' => ''];
}
