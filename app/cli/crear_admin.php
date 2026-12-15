<?php
/**
 * Archivo: app/cli/crear_admin.php
 * Crea una cuenta de administrador desde la consola (no desde el navegador).
 * Se ejecuta con:  php C:\xampp\htdocs\biblioteca-digital\app\cli\crear_admin.php
 */
declare(strict_types=1);

// Seguridad: este programa solo funciona desde la línea de comandos.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Acceso denegado.');
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/validacion.php';

/** Pregunta algo por consola y devuelve lo que escribió el usuario. */
function preguntar(string $texto): string
{
    echo $texto . ' ';
    $linea = fgets(STDIN);

    if ($linea === false) {
        exit("\nEntrada cancelada.\n");
    }

    $linea = trim($linea);

    // La consola de Windows puede usar otra codificación para las tildes.
    if (!mb_check_encoding($linea, 'UTF-8')) {
        $linea = mb_convert_encoding($linea, 'UTF-8', 'CP850');
    }

    return $linea;
}

echo "\n=== Crear cuenta de administrador ===\n\n";

$pdo = conectar();

$consulta = $pdo->query(
    "SELECT COUNT(*) FROM usuarios u JOIN roles r ON r.id = u.rol_id WHERE r.nombre = 'administrador'"
);
$existentes = (int) $consulta->fetchColumn();

if ($existentes > 0) {
    echo "Ya existe(n) $existentes administrador(es).\n";
    $respuesta = mb_strtolower(preguntar('¿Querés crear otro igualmente? (s/n):'));
    if ($respuesta !== 's') {
        exit("No se creó ninguna cuenta.\n");
    }
}

// --- Nombre y apellido ---
do {
    $nombre = preguntar('Nombre:');
    $ok = nombre_valido($nombre);
    if (!$ok) {
        echo "  Nombre no válido (2 a 60 letras). Si tiene tilde y falla, escribilo sin tilde.\n";
    }
} while (!$ok);

do {
    $apellido = preguntar('Apellido:');
    $ok = nombre_valido($apellido);
    if (!$ok) {
        echo "  Apellido no válido (2 a 60 letras). Si tiene tilde y falla, escribilo sin tilde.\n";
    }
} while (!$ok);

// --- Email ---
do {
    $email = mb_strtolower(preguntar('Email:'));
    $ok = email_valido($email);
    if (!$ok) {
        echo "  Email no válido.\n";
        continue;
    }

    $consulta = $pdo->prepare('SELECT id FROM usuarios WHERE email = ?');
    $consulta->execute([$email]);
    if ($consulta->fetch() !== false) {
        echo "  Ya existe una cuenta con ese email.\n";
        $ok = false;
    }
} while (!$ok);

// --- Contraseña ---
echo "\nLa contraseña se ve mientras la escribís: asegurate de que nadie esté mirando la pantalla.\n";
echo "Usá solo letras sin tilde, números y símbolos comunes (la consola de Windows se confunde con otros caracteres).\n";

do {
    $clave = preguntar('Contraseña:');
    $clave2 = preguntar('Repetir contraseña:');

    $problemas = clave_errores($clave);
    if (preg_match('/[^\x20-\x7E]/', $clave) === 1) {
        $problemas[] = 'Usá solo caracteres comunes (sin tildes ni ñ) para evitar problemas de codificación.';
    }
    if ($clave !== $clave2) {
        $problemas[] = 'Las dos contraseñas no coinciden.';
    }

    foreach ($problemas as $problema) {
        echo "  $problema\n";
    }
} while (count($problemas) > 0);

// --- Confirmación ---
echo "\nSe va a crear este administrador:\n";
echo "  Nombre:  $nombre $apellido\n";
echo "  Email:   $email\n";
$confirmar = mb_strtolower(preguntar('¿Confirmás? (s/n):'));
if ($confirmar !== 's') {
    exit("No se creó ninguna cuenta.\n");
}

$hash = password_hash($clave, PASSWORD_DEFAULT);

$consulta = $pdo->prepare(
    "INSERT INTO usuarios (rol_id, nombre, apellido, email, password_hash, estado)
     SELECT id, ?, ?, ?, ?, 'activo' FROM roles WHERE nombre = 'administrador'"
);
$consulta->execute([$nombre, $apellido, $email, $hash]);

if ($consulta->rowCount() === 1) {
    echo "\nListo: cuenta de administrador creada. Ya podés iniciar sesión en el sitio.\n";
    echo "Cerrá esta ventana para borrar de la pantalla lo que escribiste.\n";
} else {
    echo "\nNo se pudo crear la cuenta. Revisá que la tabla roles tenga el rol 'administrador'.\n";
}
