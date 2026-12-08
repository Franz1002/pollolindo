// Service worker del sistema: lo que hace falta para instalarlo como aplicación (PWA).
// No guarda nada: cada pantalla y cada dato se piden siempre a la PC del sistema, porque una venta o un precio
// no pueden salir de una copia vieja. Lo único que agrega es una página clara cuando esa PC no responde.
const SIN_RESPUESTA = '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8">'
    + '<meta name="viewport" content="width=device-width, initial-scale=1"><title>Sin respuesta · Chicken Lindo</title>'
    + '<style>body{margin:0;min-height:100vh;display:grid;place-items:center;background:#221D1A;color:#F1E9DD;'
    + 'font-family:system-ui,sans-serif;text-align:center}main{max-width:440px;padding:24px}h1{margin:0 0 12px;font-size:1.5rem}'
    + 'p{margin:0 0 22px;color:#B9AC9B;line-height:1.5}a{display:inline-block;padding:13px 24px;border-radius:10px;'
    + 'background:#C7511F;color:#fff;font-weight:600;text-decoration:none}</style></head><body><main>'
    + '<h1>El sistema no responde</h1>'
    + '<p>Revisa que la PC del sistema esté prendida y que este equipo siga conectado a ella. Lo que ya se guardó no se pierde.</p>'
    + '<a href="">Volver a intentar</a></main></body></html>';

// La versión nueva del service worker entra enseguida, sin esperar a que se cierren las pestañas
self.addEventListener('install', function () {
    self.skipWaiting();
});
self.addEventListener('activate', function (evento) {
    evento.waitUntil(self.clients.claim());
});

// Solo las pantallas (abrir el sistema o pasar de una a otra): los datos, los estilos y los scripts no pasan por aquí
self.addEventListener('fetch', function (evento) {
    if (evento.request.mode !== 'navigate') {
        return;
    }
    evento.respondWith(fetch(evento.request).catch(function () {
        return new Response(SIN_RESPUESTA, { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } });
    }));
});
