// Las brasas de la portada: chispas que suben y titilan, dibujadas en un lienzo (canvas).
// Cada chispa es un sello ya pintado (un punto con su resplandor) que se copia en cada cuadro: así cuesta poco
// también en un celular. Devuelve cómo prenderlas, pararlas y dejar un cuadro fijo (para quien pide menos movimiento).

const COLORES = ['255,214,102', '255,150,46', '255,96,26', '236,58,20'];

function hacerSello(rgb) {
    const sello = document.createElement('canvas');
    sello.width = sello.height = 64;
    const c = sello.getContext('2d');
    const brillo = c.createRadialGradient(32, 32, 0, 32, 32, 32);
    brillo.addColorStop(0, 'rgba(255,255,240,1)');
    brillo.addColorStop(0.12, `rgba(${rgb},0.95)`);
    brillo.addColorStop(0.42, `rgba(${rgb},0.26)`);
    brillo.addColorStop(1, `rgba(${rgb},0)`);
    c.fillStyle = brillo;
    c.fillRect(0, 0, 64, 64);
    return sello;
}

export function encenderBrasas(lienzo) {
    const nada = { seguir() {}, parar() {}, fija() {} };
    if (!lienzo || !lienzo.getContext) {
        return nada;
    }
    const ctx = lienzo.getContext('2d');
    if (!ctx) {
        return nada;
    }
    const sellos = COLORES.map(hacerSello);
    let ancho = 0;
    let alto = 0;
    let brasas = [];
    let cuadro = 0;
    let antes = 0;
    let andando = false;

    function nueva(desdeAbajo) {
        // "cerca" decide el tamaño y la velocidad: las chispas grandes suben más rápido (se ven más cerca)
        const cerca = Math.random();
        return {
            x: Math.random() * ancho,
            y: desdeAbajo ? alto + 20 + Math.random() * 60 : Math.random() * alto,
            tam: 5 + cerca * cerca * 26,
            sube: 14 + cerca * 52,
            deriva: (Math.random() - 0.5) * 16,
            fase: Math.random() * 6.283,
            ritmo: 0.6 + Math.random() * 1.6,
            sello: sellos[Math.floor(Math.random() * sellos.length)],
            edad: desdeAbajo ? 0 : Math.random() * 4,
            vida: 5 + Math.random() * 7,
        };
    }

    function medir() {
        const dpr = Math.min(window.devicePixelRatio || 1, 2);
        ancho = lienzo.clientWidth;
        alto = lienzo.clientHeight;
        lienzo.width = Math.max(1, Math.round(ancho * dpr));
        lienzo.height = Math.max(1, Math.round(alto * dpr));
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        const cuantas = Math.round(Math.min(110, Math.max(26, (ancho * alto) / 15000)));
        while (brasas.length < cuantas) {
            brasas.push(nueva(false));
        }
        brasas.length = cuantas;
    }

    function dibujar(t, dt) {
        ctx.clearRect(0, 0, ancho, alto);
        ctx.globalCompositeOperation = 'lighter';
        for (let i = 0; i < brasas.length; i++) {
            const b = brasas[i];
            b.edad += dt;
            b.y -= b.sube * dt;
            b.x += (b.deriva + Math.sin(b.fase + t * 0.001 * b.ritmo) * 14) * dt;
            if (b.y < -30 || b.edad > b.vida || b.x < -40 || b.x > ancho + 40) {
                brasas[i] = nueva(true);
                continue;
            }
            const nace = Math.min(1, b.edad / 0.8);
            const muere = Math.max(0, 1 - Math.max(0, b.edad - b.vida + 1.5) / 1.5);
            const titila = 0.72 + 0.28 * Math.sin(b.fase * 3 + t * 0.006 * b.ritmo);
            // Más vivas abajo, cerca del fuego, y se apagan al subir
            ctx.globalAlpha = Math.max(0, nace * muere * titila * (0.3 + 0.7 * (b.y / alto)));
            ctx.drawImage(b.sello, b.x - b.tam / 2, b.y - b.tam / 2, b.tam, b.tam);
        }
        ctx.globalAlpha = 1;
    }

    function vuelta(t) {
        if (!andando) {
            return;
        }
        dibujar(t, Math.min(0.05, (t - antes) / 1000 || 0));
        antes = t;
        cuadro = requestAnimationFrame(vuelta);
    }

    medir();
    if (typeof ResizeObserver !== 'undefined') {
        new ResizeObserver(() => {
            medir();
            if (!andando) {
                dibujar(performance.now(), 0);
            }
        }).observe(lienzo);
    }

    return {
        seguir() {
            if (andando) {
                return;
            }
            andando = true;
            antes = performance.now();
            cuadro = requestAnimationFrame(vuelta);
        },
        parar() {
            andando = false;
            cancelAnimationFrame(cuadro);
        },
        fija() {
            dibujar(performance.now(), 0);
        },
    };
}
