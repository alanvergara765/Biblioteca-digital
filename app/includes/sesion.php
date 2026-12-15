<?php
/**
 * Archivo: app/includes/sesion.php
 * Sesiones seguras, protección CSRF y mensajes de aviso (flash).
 *
 * Una "sesión" es la memoria que el servidor guarda sobre cada visitante
 * (por ejemplo, quién inició sesión). El navegador solo guarda una cookie
 * con un identificador al azar.
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/funciones.php';

// Segundos de inactividad antes de cerrar la sesión (30 minutos).
const SESION_INACTIVIDAD = 1800;

/**
 * Guarda las sesiones en la base de datos. En Vercel cada pedido puede
 * atenderlo un servidor distinto y no hay disco compartido, así que las
 * sesiones en archivos se perderían.
 */
final class SesionEnBaseDeDatos implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    public function __construct(private PDO $pdo)
    {
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        $c = $this->pdo->prepare('SELECT datos FROM sesiones WHERE id = ?');
        $c->execute([$id]);
        $datos = $c->fetchColumn();

        return $datos === false ? '' : (string) $datos;
    }

    public function write(string $id, string $data): bool
    {
        $c = $this->pdo->prepare(
            'INSERT INTO sesiones (id, datos, actualizado) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE datos = VALUES(datos), actualizado = VALUES(actualizado)'
        );

        return $c->execute([$id, $data, time()]);
    }

    public function destroy(string $id): bool
    {
        return $this->pdo->prepare('DELETE FROM sesiones WHERE id = ?')->execute([$id]);
    }

    public function gc(int $max_lifetime): int|false
    {
        $c = $this->pdo->prepare('DELETE FROM sesiones WHERE actualizado < ?');
        $c->execute([time() - $max_lifetime]);

        return $c->rowCount();
    }

    // Con session.use_strict_mode, PHP comprueba que el identificador exista.
    public function validateId(string $id): bool
    {
        $c = $this->pdo->prepare('SELECT 1 FROM sesiones WHERE id = ?');
        $c->execute([$id]);

        return $c->fetchColumn() !== false;
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        return $this->write($id, $data);
    }
}

/** ¿La conexión del visitante es HTTPS? (detrás de Vercel llega en una cabecera) */
function es_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

/**
 * Inicia la sesión con opciones seguras. Llamar ANTES de mostrar cualquier cosa.
 */
function iniciar_sesion_segura(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    // Cabeceras de seguridad básicas
    header('X-Content-Type-Options: nosniff');           // el navegador no "adivina" tipos de archivo
    header('X-Frame-Options: SAMEORIGIN');               // nadie puede incrustar el sitio en otra página
    header('Referrer-Policy: strict-origin-when-cross-origin');

    $esHttps = es_https();

    session_name('BDE_SESION');
    session_set_cookie_params([
        'lifetime' => 0,               // la cookie se borra al cerrar el navegador
        'path'     => BASE_URL === '' ? '/' : BASE_URL,   // solo vale para este sitio
        'secure'   => $esHttps,        // con HTTPS, solo viaja por conexión cifrada
        'httponly' => true,            // JavaScript no puede leer la cookie
        'samesite' => 'Lax',           // no se envía desde otros sitios en acciones peligrosas
    ]);
    ini_set('session.use_strict_mode', '1');   // rechaza identificadores inventados
    ini_set('session.use_only_cookies', '1');  // el identificador nunca va en la dirección

    if (EN_VERCEL || ALMACEN === 'db') {
        require_once __DIR__ . '/../config/database.php';
        session_set_save_handler(new SesionEnBaseDeDatos(conectar()), true);
    }

    session_start();

    // Cierre por inactividad
    if (isset($_SESSION['ultima_actividad'])
        && (time() - (int) $_SESSION['ultima_actividad']) > SESION_INACTIVIDAD) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['ultima_actividad'] = time();
}

/**
 * Cambia el identificador de la sesión. Se usa justo después de iniciar sesión,
 * para evitar que alguien reutilice un identificador robado.
 */
function regenerar_sesion(): void
{
    session_regenerate_id(true);
}

/**
 * Cierra la sesión por completo (datos, cookie y archivo del servidor).
 */
function cerrar_sesion(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 3600,
            'path'     => $p['path'],
            'domain'   => $p['domain'],
            'secure'   => $p['secure'],
            'httponly' => $p['httponly'],
            'samesite' => $p['samesite'] ?? 'Lax',
        ]);
    }

    session_destroy();
}

/* ---------------------------------------------------------------------
   PROTECCIÓN CSRF
   Cada formulario lleva un "sello" secreto. Si el sello no coincide,
   el servidor rechaza el envío. Así una página maliciosa no puede enviar
   formularios en nombre de un usuario.
   --------------------------------------------------------------------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf'];
}

/** Devuelve el campo oculto que hay que poner dentro de cada formulario. */
function csrf_campo(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/** Comprueba el sello del formulario recibido. */
function csrf_valido(): bool
{
    $enviado = $_POST['csrf'] ?? '';

    return is_string($enviado)
        && isset($_SESSION['csrf'])
        && hash_equals($_SESSION['csrf'], $enviado);   // comparación segura
}

/** Corta la ejecución si el sello no es válido. */
function csrf_exigir(): void
{
    if (!csrf_valido()) {
        prohibido('El formulario no es válido o venció. Volvé a intentarlo.');
    }
}

/**
 * Muestra una página de "acceso denegado" (error 403) y corta la ejecución.
 */
function prohibido(string $mensaje = 'No tenés permiso para ver esta página.'): never
{
    http_response_code(403);
    $titulo = 'Acceso denegado';
    require RUTA_RAIZ . '/app/views/encabezado.php';
    echo '<div class="estado-vacio"><p>' . e($mensaje) . '</p>';
    echo '<p><a href="' . e(url('index.php')) . '">Volver al inicio</a></p></div>';
    require RUTA_RAIZ . '/app/views/pie.php';
    exit;
}

/* ---------------------------------------------------------------------
   MENSAJES DE AVISO (flash)
   Se guardan en la sesión y se muestran una sola vez, en la página siguiente.
   Ejemplo: flash('exito', 'Material publicado correctamente.');
   --------------------------------------------------------------------- */

function flash(string $tipo, string $mensaje): void
{
    $_SESSION['flash'][] = ['tipo' => $tipo, 'mensaje' => $mensaje];
}

function mostrar_flash(): void
{
    if (empty($_SESSION['flash'])) {
        return;
    }

    foreach ($_SESSION['flash'] as $aviso) {
        $clase = $aviso['tipo'] === 'exito' ? 'aviso--exito' : 'aviso--error';
        echo '<div class="aviso ' . $clase . '" role="alert">' . e($aviso['mensaje']) . '</div>';
    }

    unset($_SESSION['flash']);
}
