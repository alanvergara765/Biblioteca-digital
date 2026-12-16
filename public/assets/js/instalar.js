/* Archivo: public/assets/js/instalar.js
   Botón "Descargar app": instala el sitio como aplicación (PWA) en el celular o la PC.
   - Si el navegador permite instalar, abre el cuadro de instalación.
   - Si no, muestra cómo hacerlo a mano (por ejemplo en iPhone). */
(function () {
    'use strict';

    var script = document.currentScript;
    var boton  = document.getElementById('btn-instalar');
    var ayuda  = document.getElementById('ayuda-instalar');
    var texto  = document.getElementById('ayuda-instalar-texto');
    var cerrar = document.getElementById('ayuda-instalar-cerrar');
    var evento = null;   // el "permiso" que da el navegador para mostrar el cuadro de instalación

    // Registrar el service worker (solo funciona en HTTPS o en localhost).
    if ('serviceWorker' in navigator && script && script.dataset.sw) {
        navigator.serviceWorker.register(script.dataset.sw).catch(function () { /* sin instalar: no pasa nada */ });
    }

    if (!boton) { return; }

    // Si ya se abrió como aplicación instalada, el botón sobra.
    var instalada = (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) ||
                    window.navigator.standalone === true;
    if (instalada) { boton.hidden = true; return; }
    boton.hidden = false;

    window.addEventListener('beforeinstallprompt', function (e) {
        e.preventDefault();
        evento = e;
    });

    window.addEventListener('appinstalled', function () {
        boton.hidden = true;
        if (ayuda) { ayuda.hidden = true; }
    });

    function instrucciones() {
        var ua = navigator.userAgent || '';
        var esIos = /iPad|iPhone|iPod/.test(ua) || (/Macintosh/.test(ua) && navigator.maxTouchPoints > 1);
        if (esIos) {
            return 'En iPhone o iPad, abrí esta página con Safari, tocá el botón Compartir y elegí "Agregar a inicio".';
        }
        if (/Firefox/.test(ua)) {
            return 'Firefox no permite instalar aplicaciones en la computadora. Abrí esta página con Chrome o Edge.';
        }
        return 'Abrí el menú del navegador (los tres puntos) y elegí "Instalar Biblioteca Digital Escolar". ' +
               'En el celular puede decir "Instalar aplicación" o "Agregar a la pantalla de inicio".';
    }

    boton.addEventListener('click', function () {
        if (evento) {
            evento.prompt();
            evento.userChoice.then(function () { evento = null; });
            return;
        }
        if (ayuda && texto) {
            texto.textContent = instrucciones();
            ayuda.hidden = false;
        }
    });

    if (cerrar && ayuda) {
        cerrar.addEventListener('click', function () { ayuda.hidden = true; });
    }
})();
