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

// Dinero y fechas: una sola forma en todo el sistema, la misma que usa Helpers.php en el servidor.
// Si el dueño quiere otro formato, se cambia aquí (y en Helpers.php)

// 1234.5 → "1,234.50": solo el número, con dos decimales. Redondea como PHP (1.005 → 1.01 y
// 999.995 → 1,000.00): primero a 15 cifras, para no arrastrar el error de los decimales binarios
function formatoNumero(monto) {
    const n = Number(monto);
    const valor = Number.isFinite(n) ? Math.sign(n) * Math.round(Number((Math.abs(n) * 100).toPrecision(15))) / 100 : 0;
    const [entero, decimales] = valor.toFixed(2).split('.');
    return entero.replace(/\B(?=(\d{3})+(?!\d))/g, ',') + '.' + decimales;
}

// 1234.5 → "Bs 1,234.50"
function formatoBs(monto) {
    return 'Bs ' + formatoNumero(monto);
}

// "2026-11-26 23:14:05" (como lo guarda la base) → "26/11/2026 23:14"; "2026-11-26" → "26/11/2026".
// Sin fecha, texto vacío; lo que no es una fecha se devuelve tal cual
function formatoFecha(fecha) {
    const partes = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/.exec(String(fecha ?? ''));
    if (!partes) return String(fecha ?? '');
    return partes[3] + '/' + partes[2] + '/' + partes[1] + (partes[4] ? ' ' + partes[4] + ':' + partes[5] : '');
}
