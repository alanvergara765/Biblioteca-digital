/* Archivo: public/assets/js/confirmar.js
   Pide confirmación antes de enviar los formularios que tengan el atributo data-confirmar. */
document.addEventListener('submit', function (evento) {
    var mensaje = evento.target.getAttribute('data-confirmar');
    if (mensaje && !window.confirm(mensaje)) {
        evento.preventDefault();
    }
});
