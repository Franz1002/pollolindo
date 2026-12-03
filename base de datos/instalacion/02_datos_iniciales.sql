-- =====================================================================
-- Chicken Lindo a la Leña — datos iniciales
--
-- Se carga DESPUÉS de 01_estructura.sql, en una base recién creada.
-- Trae lo mínimo para empezar a trabajar: tipos de usuario, categorías, la carta
-- con sus precios, lo que se cuenta en el inventario y la configuración. No trae
-- ventas ni usuarios: el primer administrador se crea con crear_admin.php.
--
-- INSERT IGNORE: si el archivo se corre dos veces, no duplica ni pisa nada.
-- =====================================================================

SET NAMES utf8mb4;

-- Tipos de usuario. El 1 es el administrador y el 2 el cajero; el sistema solo distingue esos dos.
INSERT IGNORE INTO `tipo` (`id_tipo`, `nombre_tipo`, `descripcion_tipo`) VALUES (1,'Admin','Administrador del sistema');
INSERT IGNORE INTO `tipo` (`id_tipo`, `nombre_tipo`, `descripcion_tipo`) VALUES (2,'Cajero','Encargado de procesar ventas');
INSERT IGNORE INTO `tipo` (`id_tipo`, `nombre_tipo`, `descripcion_tipo`) VALUES (3,'Cocinero','Encargado de la preparación de alimentos');
INSERT IGNORE INTO `tipo` (`id_tipo`, `nombre_tipo`, `descripcion_tipo`) VALUES (4,'Mesero','Encargado de atender a los clientes');
INSERT IGNORE INTO `tipo` (`id_tipo`, `nombre_tipo`, `descripcion_tipo`) VALUES (5,'Repartidor','Encargado de entregas a domicilio');
INSERT IGNORE INTO `tipo` (`id_tipo`, `nombre_tipo`, `descripcion_tipo`) VALUES (6,'Supervisor','Encargado de controlar operaciones');
INSERT IGNORE INTO `tipo` (`id_tipo`, `nombre_tipo`, `descripcion_tipo`) VALUES (7,'Contador','Encargado de finanzas');
INSERT IGNORE INTO `tipo` (`id_tipo`, `nombre_tipo`, `descripcion_tipo`) VALUES (8,'Gerente','Administrador general del restaurante');
INSERT IGNORE INTO `tipo` (`id_tipo`, `nombre_tipo`, `descripcion_tipo`) VALUES (9,'Limpieza','Encargado del mantenimiento del local');
INSERT IGNORE INTO `tipo` (`id_tipo`, `nombre_tipo`, `descripcion_tipo`) VALUES (10,'Seguridad','Encargado de la vigilancia');

-- Categorías de la carta
INSERT IGNORE INTO `categoria` (`id_categoria`, `nombre_categoria`, `descripcion_categoria`) VALUES (1,'Platos','Platos principales');
INSERT IGNORE INTO `categoria` (`id_categoria`, `nombre_categoria`, `descripcion_categoria`) VALUES (2,'Refrescos','Bebidas y jugos');
INSERT IGNORE INTO `categoria` (`id_categoria`, `nombre_categoria`, `descripcion_categoria`) VALUES (3,'Combos','Acompanamientos');

-- Carta con los precios vigentes al 16 de noviembre de 2026.
-- Los precios se cambian después desde el sistema (Productos); cada venta guarda el precio del momento.
-- La última columna son las presas de pollo que descuenta del inventario cada uno que se vende.
INSERT IGNORE INTO `menu` (`id_menu`, `nombre_menu`, `precio_menu`, `categoria_id`, `detalle_menu`, `img_menu`, `estado`, `presas`) VALUES (1,'Economico',16.00,1,'Pollo economico','1742234466_PechugaBrasa.jpg',1,1);
INSERT IGNORE INTO `menu` (`id_menu`, `nombre_menu`, `precio_menu`, `categoria_id`, `detalle_menu`, `img_menu`, `estado`, `presas`) VALUES (2,'Economico extra',18.00,1,'pollo con doble porcion arroz','1742234628_PechugaBrasa.jpg',1,1);
INSERT IGNORE INTO `menu` (`id_menu`, `nombre_menu`, `precio_menu`, `categoria_id`, `detalle_menu`, `img_menu`, `estado`, `presas`) VALUES (3,'Salchipollo',22.00,3,'pollo con chorizo','1742234783_images.jpg',1,1);
INSERT IGNORE INTO `menu` (`id_menu`, `nombre_menu`, `precio_menu`, `categoria_id`, `detalle_menu`, `img_menu`, `estado`, `presas`) VALUES (4,'Salchi con huevo',25.00,3,'salchipollo con hjuevo','1742234828_images.jpg',1,1);
INSERT IGNORE INTO `menu` (`id_menu`, `nombre_menu`, `precio_menu`, `categoria_id`, `detalle_menu`, `img_menu`, `estado`, `presas`) VALUES (5,'Coca cola 3L.',22.00,2,'bebida','1742234932_cocas.webp',1,0);
INSERT IGNORE INTO `menu` (`id_menu`, `nombre_menu`, `precio_menu`, `categoria_id`, `detalle_menu`, `img_menu`, `estado`, `presas`) VALUES (6,'Coca cola 2L.',16.00,2,'bebida','1742234991_cocas.webp',1,0);
INSERT IGNORE INTO `menu` (`id_menu`, `nombre_menu`, `precio_menu`, `categoria_id`, `detalle_menu`, `img_menu`, `estado`, `presas`) VALUES (7,'Coca cola Pop.',7.00,2,'bebida','1742235031_cocas.webp',1,0);
INSERT IGNORE INTO `menu` (`id_menu`, `nombre_menu`, `precio_menu`, `categoria_id`, `detalle_menu`, `img_menu`, `estado`, `presas`) VALUES (8,'Coca cola Mini',3.00,2,'bebida','1742235071_cocas.webp',1,0);
INSERT IGNORE INTO `menu` (`id_menu`, `nombre_menu`, `precio_menu`, `categoria_id`, `detalle_menu`, `img_menu`, `estado`, `presas`) VALUES (9,'Fanta 3L.',22.00,2,'bebida','1742235238_fanta.jpg',1,0);
INSERT IGNORE INTO `menu` (`id_menu`, `nombre_menu`, `precio_menu`, `categoria_id`, `detalle_menu`, `img_menu`, `estado`, `presas`) VALUES (10,'Fanta 2L.',16.00,2,'bebida','1742235255_fanta.jpg',1,0);
INSERT IGNORE INTO `menu` (`id_menu`, `nombre_menu`, `precio_menu`, `categoria_id`, `detalle_menu`, `img_menu`, `estado`, `presas`) VALUES (11,'Fanta Pop.',7.00,2,'bebida','1742235280_fanta.jpg',1,0);
INSERT IGNORE INTO `menu` (`id_menu`, `nombre_menu`, `precio_menu`, `categoria_id`, `detalle_menu`, `img_menu`, `estado`, `presas`) VALUES (12,'Fanta Mini',2.50,2,'bebida','1742235295_fanta.jpg',1,0);
INSERT IGNORE INTO `menu` (`id_menu`, `nombre_menu`, `precio_menu`, `categoria_id`, `detalle_menu`, `img_menu`, `estado`, `presas`) VALUES (13,'Simba 2L.',14.00,2,'Bebida','1742235926_simba.jpg',1,0);
INSERT IGNORE INTO `menu` (`id_menu`, `nombre_menu`, `precio_menu`, `categoria_id`, `detalle_menu`, `img_menu`, `estado`, `presas`) VALUES (14,'Sprite 2L.',14.00,2,'Bebida','1742236041_sprite.jpg',1,0);
INSERT IGNORE INTO `menu` (`id_menu`, `nombre_menu`, `precio_menu`, `categoria_id`, `detalle_menu`, `img_menu`, `estado`, `presas`) VALUES (15,'Acuarius 2L.',15.00,2,'Bebida','1742236126_acuaru¡ius.jpg',1,0);
INSERT IGNORE INTO `menu` (`id_menu`, `nombre_menu`, `precio_menu`, `categoria_id`, `detalle_menu`, `img_menu`, `estado`, `presas`) VALUES (16,'Fresh 3L.',20.00,2,'Bebida','1742236189_fresh.jpg',1,0);
INSERT IGNORE INTO `menu` (`id_menu`, `nombre_menu`, `precio_menu`, `categoria_id`, `detalle_menu`, `img_menu`, `estado`, `presas`) VALUES (17,'Fresh',15.00,2,'Bebida','1742236280_fresh.jpg',1,0);
INSERT IGNORE INTO `menu` (`id_menu`, `nombre_menu`, `precio_menu`, `categoria_id`, `detalle_menu`, `img_menu`, `estado`, `presas`) VALUES (18,'Del Valle 2L.',16.00,2,'Bebida','1742236379_del valle.webp',1,0);
INSERT IGNORE INTO `menu` (`id_menu`, `nombre_menu`, `precio_menu`, `categoria_id`, `detalle_menu`, `img_menu`, `estado`, `presas`) VALUES (19,'Del Valle 1L.',12.00,2,'Bebida','1742236428_del valle.webp',1,0);
INSERT IGNORE INTO `menu` (`id_menu`, `nombre_menu`, `precio_menu`, `categoria_id`, `detalle_menu`, `img_menu`, `estado`, `presas`) VALUES (20,'Agua Vital 2L.',9.00,2,'Bebida','1742236756_vital.webp',1,0);
INSERT IGNORE INTO `menu` (`id_menu`, `nombre_menu`, `precio_menu`, `categoria_id`, `detalle_menu`, `img_menu`, `estado`, `presas`) VALUES (21,'Cuarto',28.00,1,'Platos','1742236862_PechugaBrasa.jpg',1,2);
INSERT IGNORE INTO `menu` (`id_menu`, `nombre_menu`, `precio_menu`, `categoria_id`, `detalle_menu`, `img_menu`, `estado`, `presas`) VALUES (22,'Medio pollo completo',50.00,1,'plato','1742237047_PechugaBrasa.jpg',1,4);
INSERT IGNORE INTO `menu` (`id_menu`, `nombre_menu`, `precio_menu`, `categoria_id`, `detalle_menu`, `img_menu`, `estado`, `presas`) VALUES (23,'Entero completo',110.00,1,'plato','1742237171_PechugaBrasa.jpg',1,8);
INSERT IGNORE INTO `menu` (`id_menu`, `nombre_menu`, `precio_menu`, `categoria_id`, `detalle_menu`, `img_menu`, `estado`, `presas`) VALUES (24,'Porcion pollo',9.00,1,'plato','1742237311_images.jpg',1,1);
INSERT IGNORE INTO `menu` (`id_menu`, `nombre_menu`, `precio_menu`, `categoria_id`, `detalle_menu`, `img_menu`, `estado`, `presas`) VALUES (25,'Porcion papa',8.00,1,'plato','1742237334_PechugaBrasa.jpg',1,0);
INSERT IGNORE INTO `menu` (`id_menu`, `nombre_menu`, `precio_menu`, `categoria_id`, `detalle_menu`, `img_menu`, `estado`, `presas`) VALUES (26,'Porcion arroz',8.00,1,'plato','1742237364_PechugaBrasa.jpg',1,0);
INSERT IGNORE INTO `menu` (`id_menu`, `nombre_menu`, `precio_menu`, `categoria_id`, `detalle_menu`, `img_menu`, `estado`, `presas`) VALUES (27,'Porcion fideo',8.00,1,'plato','1742237388_PechugaBrasa.jpg',1,0);
INSERT IGNORE INTO `menu` (`id_menu`, `nombre_menu`, `precio_menu`, `categoria_id`, `detalle_menu`, `img_menu`, `estado`, `presas`) VALUES (28,'Pollo entero',70.00,1,'plato','1742237430_PechugaBrasa.jpg',1,8);
INSERT IGNORE INTO `menu` (`id_menu`, `nombre_menu`, `precio_menu`, `categoria_id`, `detalle_menu`, `img_menu`, `estado`, `presas`) VALUES (29,'Medio pollo',40.00,1,'plato','1742237559_PechugaBrasa.jpg',1,4);
INSERT IGNORE INTO `menu` (`id_menu`, `nombre_menu`, `precio_menu`, `categoria_id`, `detalle_menu`, `img_menu`, `estado`, `presas`) VALUES (30,'Salchipapa',12.00,3,'Combo','1742237596_images.jpg',1,0);
INSERT IGNORE INTO `menu` (`id_menu`, `nombre_menu`, `precio_menu`, `categoria_id`, `detalle_menu`, `img_menu`, `estado`, `presas`) VALUES (31,'Broaster Eco.',12.00,3,'Combo','1742237645_images.jpg',1,1);
INSERT IGNORE INTO `menu` (`id_menu`, `nombre_menu`, `precio_menu`, `categoria_id`, `detalle_menu`, `img_menu`, `estado`, `presas`) VALUES (32,'Vasos',2.50,2,'refresco','1742247060_vital.webp',1,0);
INSERT IGNORE INTO `menu` (`id_menu`, `nombre_menu`, `precio_menu`, `categoria_id`, `detalle_menu`, `img_menu`, `estado`, `presas`) VALUES (33,'Jarra',6.00,2,'refresco','1742247080_vital.webp',1,0);

-- Inventario: el pollo (se cuenta en presas, 8 por pollo) y cada bebida envasada (por unidad; es el
-- producto de la carta con ese número). Empiezan sin contar: el primer conteo, o la primera compra, dice
-- cuánto hay. Qué se cuenta por unidad se cambia desde Productos.
INSERT IGNORE INTO `articulo` (`id_articulo`, `tipo`, `menu_id`) VALUES (1,'pollo',NULL);
INSERT IGNORE INTO `articulo` (`id_articulo`, `tipo`, `menu_id`) VALUES (2,'bebida',5);
INSERT IGNORE INTO `articulo` (`id_articulo`, `tipo`, `menu_id`) VALUES (3,'bebida',6);
INSERT IGNORE INTO `articulo` (`id_articulo`, `tipo`, `menu_id`) VALUES (4,'bebida',7);
INSERT IGNORE INTO `articulo` (`id_articulo`, `tipo`, `menu_id`) VALUES (5,'bebida',8);
INSERT IGNORE INTO `articulo` (`id_articulo`, `tipo`, `menu_id`) VALUES (6,'bebida',9);
INSERT IGNORE INTO `articulo` (`id_articulo`, `tipo`, `menu_id`) VALUES (7,'bebida',10);
INSERT IGNORE INTO `articulo` (`id_articulo`, `tipo`, `menu_id`) VALUES (8,'bebida',11);
INSERT IGNORE INTO `articulo` (`id_articulo`, `tipo`, `menu_id`) VALUES (9,'bebida',12);
INSERT IGNORE INTO `articulo` (`id_articulo`, `tipo`, `menu_id`) VALUES (10,'bebida',13);
INSERT IGNORE INTO `articulo` (`id_articulo`, `tipo`, `menu_id`) VALUES (11,'bebida',14);
INSERT IGNORE INTO `articulo` (`id_articulo`, `tipo`, `menu_id`) VALUES (12,'bebida',15);
INSERT IGNORE INTO `articulo` (`id_articulo`, `tipo`, `menu_id`) VALUES (13,'bebida',16);
INSERT IGNORE INTO `articulo` (`id_articulo`, `tipo`, `menu_id`) VALUES (14,'bebida',17);
INSERT IGNORE INTO `articulo` (`id_articulo`, `tipo`, `menu_id`) VALUES (15,'bebida',18);
INSERT IGNORE INTO `articulo` (`id_articulo`, `tipo`, `menu_id`) VALUES (16,'bebida',19);
INSERT IGNORE INTO `articulo` (`id_articulo`, `tipo`, `menu_id`) VALUES (17,'bebida',20);

-- Configuración inicial. El dueño la cambia desde la pantalla Configuración.
INSERT IGNORE INTO `configuracion` (`clave`, `valor`, `descripcion`) VALUES ('numero_mesas','15','Cantidad de mesas que se muestran en Vender');
INSERT IGNORE INTO `configuracion` (`clave`, `valor`, `descripcion`) VALUES ('tolerancia_caja','5.00','Diferencia en Bs que se acepta al cerrar la caja sin marcarla para revisar');
