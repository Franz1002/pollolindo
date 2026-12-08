// Instalar el sistema como aplicación (PWA): registra el service worker, que está en la raíz del sistema (sw.js).
// El navegador solo lo permite en una dirección segura (localhost en la PC del local, o HTTPS): en otra no hace
// nada y el sistema funciona igual.
(function () {
    if (!('serviceWorker' in navigator) || !document.currentScript) {
        return;
    }
    // La raíz del sistema sale de la dirección de este mismo archivo (…/Assets/js/pwa.js)
    const raiz = document.currentScript.src.replace(/Assets\/js\/pwa\.js.*$/, '');
    window.addEventListener('load', function () {
        navigator.serviceWorker.register(raiz + 'sw.js', { scope: raiz }).catch(function () {
            // Sin service worker el sistema funciona igual: solo no se puede instalar
        });
    });
})();
