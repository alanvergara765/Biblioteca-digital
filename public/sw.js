/* Archivo: public/sw.js
   Service worker mínimo: hace posible instalar el sitio como aplicación.
   No guarda NADA en caché (ni páginas ni archivos), así nunca queda información
   privada en el dispositivo. Si no hay internet, muestra un aviso claro. */
self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (e) { e.waitUntil(self.clients.claim()); });
self.addEventListener('fetch', function (e) {
    if (e.request.mode !== 'navigate') { return; }
    e.respondWith(fetch(e.request).catch(function () {
        return new Response(
            '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8">' +
            '<meta name="viewport" content="width=device-width, initial-scale=1">' +
            '<title>Sin conexión</title></head><body style="font-family:sans-serif;padding:2rem;text-align:center">' +
            '<h1>Sin conexión</h1><p>La Biblioteca Digital Escolar necesita internet. ' +
            'Revisá tu conexión y volvé a intentar.</p></body></html>',
            { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } }
        );
    }));
});
