// Piezas comunes a todas las pantallas. Se carga en el pie, antes del script de cada pantalla.

// Un texto escrito por una persona, listo para meterlo en HTML: se muestra como texto y nunca
// se ejecuta como código (protección contra XSS). Para tablas, usar $.fn.dataTable.render.text().
function escaparHtml(texto) {
    return String(texto ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}
