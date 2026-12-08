// Los datos del sitio en un solo lugar: el local y el menú. Para cambiar un precio o un plato se cambia aquí
// y la página se arma sola con lo que diga este archivo.

export const negocio = {
    nombre: 'Chicken Lindo',
    ciudad: 'Shinahota',
    direccion: 'Frente a la terminal de buses de Shinahota',
    // El WhatsApp de los pedidos, con el código de Bolivia (591) adelante
    whatsapp: '59172254464',
    telefono: '72254464',
    // Atiende todos los días, de 11:00 a 22:30 (hora de Bolivia)
    abre: { hora: 11, minuto: 0 },
    cierra: { hora: 22, minuto: 30 },
    zonaHoraria: 'America/La_Paz',
    // Lo que cuesta el envío, en Bs
    delivery: 5,
};

export const grupos = [
    {
        id: 'pollo',
        nombre: 'Pollo a la leña',
        cuando: 'Todos los días',
        nota: 'Con arroz, fideo, papas fritas, guarnición extra y nuestras salsas.',
    },
    {
        id: 'chancho',
        nombre: 'Chancho a la leña',
        cuando: 'Fines de semana',
        nota: 'Solo los fines de semana. Con arroz, papa, yuca, mote, guarnición extra y nuestras salsas.',
    },
];

// foto: el nombre del archivo en img/ (sin la extensión); precio: en Bs
export const platos = [
    { id: 'economico', grupo: 'pollo', nombre: 'Económico', precio: 20, foto: 'economico',
        detalle: 'Una presa a la leña con arroz, fideo y papas fritas.',
        alt: 'Plato con una presa de pollo a la leña, arroz, fideo y papas fritas' },
    { id: 'cuarto', grupo: 'pollo', nombre: 'Cuarto pollo', precio: 32, foto: 'cuarto',
        detalle: 'Un cuarto de pollo a la leña con sus guarniciones.',
        alt: 'Cuarto de pollo a la leña con fideo, arroz y papas fritas' },
    { id: 'medio', grupo: 'pollo', nombre: 'Medio pollo', precio: 70, foto: 'medio',
        detalle: 'Medio pollo a la leña con guarniciones, para compartir.',
        alt: 'Medio pollo a la leña servido con papas fritas, arroz, fideo y salsas' },
    { id: 'entero', grupo: 'pollo', nombre: 'Pollo entero', precio: 140, foto: 'entero',
        detalle: 'El pollo entero con todas sus guarniciones, para toda la mesa.',
        alt: 'Pollo entero a la leña rodeado de papas fritas, fideo, arroz y salsas' },
    { id: 'salchipollo', grupo: 'pollo', nombre: 'Salchipollo', precio: 25, foto: 'salchipollo',
        detalle: 'Pollo a la leña con salchicha y papas fritas.',
        alt: 'Salchipollo: pollo, salchicha en rodajas y papas fritas' },
    { id: 'salchihuevo', grupo: 'pollo', nombre: 'Salchihuevo', precio: 28, foto: 'salchihuevo',
        detalle: 'El salchipollo, con huevo frito.',
        alt: 'Salchipollo con huevo frito, fideo y papas fritas' },
    { id: 'salchicono', grupo: 'pollo', nombre: 'Salchicono', precio: 20, foto: 'salchicono',
        detalle: 'Servido en cono, listo para llevar.',
        alt: 'Cono de Chicken Lindo para llevar' },
    { id: 'guarnicion', grupo: 'pollo', nombre: 'Guarnición extra', precio: 5, foto: 'guarnicion',
        detalle: 'Arroz, fideo o papas fritas.',
        alt: 'Porciones de fideo, arroz y papas fritas' },
    { id: 'chancho-economico', grupo: 'chancho', nombre: 'Chancho económico', precio: 50, foto: 'chancho-economico',
        detalle: 'Chancho a la leña con arroz, papa, yuca y mote.',
        alt: 'Plato de chancho a la leña con mote, papa y yuca' },
    { id: 'chancho-familiar', grupo: 'chancho', nombre: 'Chancho familiar', precio: 70, foto: 'chancho-familiar',
        detalle: 'Para compartir: chancho a la leña con arroz, papa, yuca y mote.',
        alt: 'Plato familiar de chancho a la leña con mote, papa y yuca' },
];

// Las promociones: "grande" es lo que se lee de lejos y "mensaje" es lo que se abre escrito en WhatsApp
export const promos = [
    { id: 'cumple', color: 'amarillo', icono: 'torta', nombre: 'Promoción cumpleañero', grande: 'Bs 1',
        texto: '¿Estás de cumpleaños? Aprovecha la promoción cumpleañero. No olvides traer tu cédula de identidad.',
        mensaje: 'Hola, quiero saber de la promoción cumpleañero.' },
    { id: 'combo', color: 'rojo', icono: 'moto', nombre: 'Combo Chicken Familiar', grande: 'Envío gratis',
        texto: 'Con el Combo Chicken Familiar no pagas el envío del delivery.',
        mensaje: 'Hola, quiero pedir el Combo Chicken Familiar.' },
];
