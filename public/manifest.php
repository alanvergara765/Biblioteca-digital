<?php
/**
 * Archivo: public/manifest.php
 * "Manifiesto" de la aplicación instalable (PWA): le dice al navegador cómo se llama la app,
 * qué ícono usa y qué página abre. No toca la base de datos ni muestra datos de nadie.
 * Se genera con PHP para que las direcciones sirvan tanto en XAMPP como en Vercel.
 */
declare(strict_types=1);

require_once __DIR__ . '/../app/config/config.php';

$base = BASE_URL . '/';

header('Content-Type: application/manifest+json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=3600');

echo json_encode([
    'name'             => 'Biblioteca Digital Escolar',
    'short_name'       => 'Biblioteca',
    'description'      => 'Materiales de estudio de la escuela, ordenados por año, división y materia.',
    'lang'             => 'es',
    'start_url'        => $base . 'index.php',
    'scope'            => $base,
    'display'          => 'standalone',
    'background_color' => '#F4F6F9',
    'theme_color'      => '#1F3A5F',
    'icons'            => [
        ['src' => $base . 'assets/img/icono-192.png',          'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => $base . 'assets/img/icono-512.png',          'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => $base . 'assets/img/icono-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
