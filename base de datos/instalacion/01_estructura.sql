-- =====================================================================
-- Chicken Lindo a la Leña — estructura de la base de datos
--
-- Crea todas las tablas en una base VACÍA. No trae ventas ni usuarios.
-- Sirve igual en MySQL 8 y en MariaDB (la que trae XAMPP).
--
-- Orden de instalación:
--   1) este archivo
--   2) 02_datos_iniciales.sql   (los dos roles, categorías, productos, configuración)
--   3) crear_admin.php          (crea el primer administrador, desde la consola)
--
-- Las tablas van en un orden que respeta las llaves foráneas:
-- primero las que no dependen de nadie, después las que apuntan a ellas.
-- =====================================================================

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- Usuarios y su rol (tipo): 1 = administrador, 2 = cajero. No hay otros.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `tipo` (
  `id_tipo` INT NOT NULL AUTO_INCREMENT,
  `nombre_tipo` VARCHAR(30) NOT NULL,
  `descripcion_tipo` TEXT NOT NULL,
  PRIMARY KEY (`id_tipo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS `usuario` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `nombre` VARCHAR(30) NOT NULL,
  `apellido` VARCHAR(30) NOT NULL,
  `password` VARCHAR(255) NOT NULL COMMENT 'Clave cifrada con bcrypt; nunca en texto',
  `cambiar_clave` BOOLEAN NOT NULL DEFAULT FALSE COMMENT 'La contraseña es temporal (la puso el administrador): al entrar, la persona elige la suya',
  `cedula` VARCHAR(30) NOT NULL COMMENT 'Con ella se inicia sesión: no se repite',
  `celular` INT DEFAULT NULL COMMENT 'Opcional',
  `tipo` INT NOT NULL COMMENT '1 = administrador; 2 = cajero',
  `estado` INT NOT NULL COMMENT '1 = activo; 0 = dado de baja (no se borra: sus ventas y sus cierres lo nombran)',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_usuario_cedula` (`cedula`),
  KEY `idx_usuario_tipo` (`tipo`),
  CONSTRAINT `fk_usuario_tipo` FOREIGN KEY (`tipo`) REFERENCES `tipo` (`id_tipo`),
  CONSTRAINT `chk_usuario_tipo` CHECK (`tipo` IN (1, 2)),
  CONSTRAINT `chk_usuario_estado` CHECK (`estado` IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Intentos fallidos de inicio de sesión: frenan a quien prueba claves una y otra vez
CREATE TABLE IF NOT EXISTS `intento_login` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `cedula` VARCHAR(30) NOT NULL,
  `ip` VARCHAR(45) NOT NULL,
  `fecha` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_cedula_fecha` (`cedula`, `fecha`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ---------------------------------------------------------------------
-- Carta: categorías y productos
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `categoria` (
  `id_categoria` INT NOT NULL AUTO_INCREMENT,
  `nombre_categoria` VARCHAR(30) NOT NULL,
  `descripcion_categoria` MEDIUMTEXT NOT NULL,
  PRIMARY KEY (`id_categoria`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Una categoría que todavía tiene productos no se puede borrar: la llave foránea lo impide.
CREATE TABLE IF NOT EXISTS `menu` (
  `id_menu` INT NOT NULL AUTO_INCREMENT,
  `nombre_menu` VARCHAR(30) NOT NULL,
  `precio_menu` DECIMAL(10,2) NOT NULL,
  `categoria_id` INT NOT NULL,
  `detalle_menu` TEXT NOT NULL,
  `img_menu` VARCHAR(150) NOT NULL,
  `estado` INT NOT NULL DEFAULT 1 COMMENT '1 = activo, 2 = inactivo',
  `presas` TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Presas de pollo que descuenta del inventario cada uno que se vende (8 = un pollo entero)',
  PRIMARY KEY (`id_menu`),
  KEY `idx_menu_categoria` (`categoria_id`),
  CONSTRAINT `fk_menu_categoria` FOREIGN KEY (`categoria_id`) REFERENCES `categoria` (`id_categoria`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Historial de precios: cada cambio guarda el precio anterior, el nuevo, quién lo hizo y cuándo
CREATE TABLE IF NOT EXISTS `historial_precio` (
  `id_historial` INT NOT NULL AUTO_INCREMENT,
  `menu_id` INT NOT NULL COMMENT 'Producto al que se le cambió el precio',
  `precio_anterior` DECIMAL(10,2) NOT NULL,
  `precio_nuevo` DECIMAL(10,2) NOT NULL,
  `usuario_id` INT NOT NULL COMMENT 'Quién hizo el cambio',
  `fecha` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_historial`),
  KEY `idx_historial_menu` (`menu_id`, `fecha`),
  KEY `idx_historial_usuario` (`usuario_id`),
  CONSTRAINT `fk_historial_menu` FOREIGN KEY (`menu_id`) REFERENCES `menu` (`id_menu`),
  CONSTRAINT `fk_historial_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuario` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Tabla de la versión 1. Hoy solo la leen los tickets antiguos; las ventas nuevas no la usan.
CREATE TABLE IF NOT EXISTS `cliente` (
  `id_cliente` INT NOT NULL AUTO_INCREMENT,
  `nombre_cliente` VARCHAR(50) DEFAULT NULL,
  `celular_cliente` VARCHAR(255) DEFAULT '123465',
  PRIMARY KEY (`id_cliente`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ---------------------------------------------------------------------
-- Caja: una fila por cada apertura y su cierre
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `caja` (
  `id_caja` INT NOT NULL AUTO_INCREMENT,
  `usuario_id` INT DEFAULT NULL COMMENT 'Quién abrió la caja',
  `fecha_apertura` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `fondo_inicial` DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Cambio con el que se abrió la caja',
  `fecha_cierre` DATETIME DEFAULT NULL,
  `total_cierre` DECIMAL(10,2) DEFAULT NULL COMMENT 'Se deja de usar con el módulo Caja: guardaba lo mismo que efectivo_esperado',
  `total_vendido` DECIMAL(10,2) DEFAULT NULL COMMENT 'Lo vendido, sin las ventas anuladas (se guarda al cerrar)',
  `ventas_efectivo` DECIMAL(10,2) DEFAULT NULL COMMENT 'Lo cobrado en efectivo (se guarda al cerrar)',
  `ventas_qr` DECIMAL(10,2) DEFAULT NULL COMMENT 'Lo cobrado por QR, que no entra al cajón (se guarda al cerrar)',
  `total_salidas` DECIMAL(10,2) DEFAULT NULL COMMENT 'Lo que se sacó del cajón, sin las salidas anuladas (se guarda al cerrar)',
  `efectivo_esperado` DECIMAL(10,2) DEFAULT NULL COMMENT 'Debe haber en el cajón: cambio inicial + ventas en efectivo - salidas',
  `efectivo_declarado` DECIMAL(10,2) DEFAULT NULL,
  `cantidad_tickets` INT DEFAULT 0,
  `num_descuentos` INT DEFAULT 0,
  `diferencia` DECIMAL(10,2) DEFAULT NULL COMMENT 'Declarado menos esperado',
  `tolerancia` DECIMAL(10,2) DEFAULT NULL COMMENT 'Diferencia en Bs que se aceptaba sin revisar al cerrar; vacía en los cierres de antes (regla del 15 %)',
  `score_anomalia` DECIMAL(6,4) DEFAULT NULL COMMENT 'Puntaje del modelo de IA; NULL si no respondió',
  `ia_variable` VARCHAR(40) DEFAULT NULL COMMENT 'Lo que más alejó el cierre de lo habitual según la IA: la variable y + (más que de costumbre) o - (menos)',
  `pronostico_noche` DATE DEFAULT NULL COMMENT 'Con el pronóstico de qué noche se compararon las presas vendidas al cerrar; vacía si no se pudo comparar',
  `es_anomalia` BOOLEAN DEFAULT 0,
  `motivo_anomalia` VARCHAR(255) DEFAULT NULL,
  `revision` ENUM('cierto','falsa') DEFAULT NULL COMMENT 'Lo que dijo el administrador al revisarlo: cierto (faltó o sobró dinero, o algo se anotó mal) o falsa (falsa alarma)',
  `revision_nota` VARCHAR(200) DEFAULT NULL COMMENT 'Qué pasó, en palabras del administrador (opcional)',
  `revisada_por` INT DEFAULT NULL COMMENT 'Quién lo revisó',
  `fecha_revision` DATETIME DEFAULT NULL COMMENT 'Cuándo se revisó',
  `estado` ENUM('abierta','cerrada') DEFAULT 'abierta',
  `cerrado_por` INT DEFAULT NULL,
  `abierta_de` INT GENERATED ALWAYS AS (CASE WHEN `estado` = 'abierta' THEN `usuario_id` END) VIRTUAL COMMENT 'Quién la tiene abierta: la base no admite dos cajas abiertas de la misma persona',
  PRIMARY KEY (`id_caja`),
  UNIQUE KEY `uq_caja_abierta_de` (`abierta_de`),
  KEY `idx_caja_usuario` (`usuario_id`),
  KEY `idx_caja_cerrado_por` (`cerrado_por`),
  KEY `idx_caja_revisada_por` (`revisada_por`),
  CONSTRAINT `fk_caja_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuario` (`id`),
  CONSTRAINT `fk_caja_cerrado_por` FOREIGN KEY (`cerrado_por`) REFERENCES `usuario` (`id`),
  CONSTRAINT `fk_caja_revisada_por` FOREIGN KEY (`revisada_por`) REFERENCES `usuario` (`id`),
  -- Un cierre se revisa solo si está cerrado y quedó para revisar, y la revisión dice quién y cuándo
  CONSTRAINT `chk_caja_revision` CHECK (`revision` IS NULL OR (`estado` = 'cerrada' AND `es_anomalia` = 1
    AND `revisada_por` IS NOT NULL AND `fecha_revision` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ---------------------------------------------------------------------
-- Salidas de dinero del cajón durante el turno (compras, pagos, retiros del dueño)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `salida_caja` (
  `id_salida` INT NOT NULL AUTO_INCREMENT,
  `caja_id` INT NOT NULL COMMENT 'Caja abierta de la que salió el dinero',
  `monto` DECIMAL(10,2) NOT NULL,
  `motivo` ENUM('gasto','retiro','otro') NOT NULL COMMENT 'gasto: compras y pagos del local; retiro: retiro del dueño',
  `detalle` VARCHAR(60) DEFAULT NULL COMMENT 'Opcional, por ejemplo: gas',
  `usuario_id` INT NOT NULL COMMENT 'Quién la anotó',
  `fecha` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `clave_salida` CHAR(32) NOT NULL COMMENT 'Código al azar que el navegador le pone a cada salida: la misma salida enviada dos veces se guarda una sola vez',
  `estado` ENUM('vigente','anulada') NOT NULL DEFAULT 'vigente' COMMENT 'Una salida anulada no cuenta en el cierre',
  `anulada_por` INT DEFAULT NULL COMMENT 'Administrador que la anuló',
  `fecha_anulacion` DATETIME DEFAULT NULL COMMENT 'Cuándo se anuló',
  `motivo_anulacion` VARCHAR(200) DEFAULT NULL COMMENT 'Motivo obligatorio de la anulación',
  PRIMARY KEY (`id_salida`),
  UNIQUE KEY `uq_salida_clave` (`clave_salida`),
  KEY `idx_salida_caja` (`caja_id`),
  KEY `idx_salida_usuario` (`usuario_id`),
  KEY `idx_salida_anulada_por` (`anulada_por`),
  CONSTRAINT `fk_salida_caja` FOREIGN KEY (`caja_id`) REFERENCES `caja` (`id_caja`),
  CONSTRAINT `fk_salida_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuario` (`id`),
  CONSTRAINT `fk_salida_anulada_por` FOREIGN KEY (`anulada_por`) REFERENCES `usuario` (`id`),
  CONSTRAINT `chk_salida_monto` CHECK (`monto` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ---------------------------------------------------------------------
-- Ventas: la venta, sus productos y su ticket
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `venta` (
  `id_venta` INT NOT NULL AUTO_INCREMENT,
  `usuario_id` INT DEFAULT NULL COMMENT 'Quién cobró',
  `fecha_venta` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `total_venta` DECIMAL(10,2) DEFAULT NULL COMMENT 'Total cobrado, ya con el descuento',
  `caja_id` INT DEFAULT NULL COMMENT 'Caja abierta en la que se cobró',
  `tipo_pedido` ENUM('mesa','llevar') DEFAULT NULL COMMENT 'NULL si no se indicó',
  `mesa` TINYINT UNSIGNED DEFAULT NULL COMMENT 'Número de mesa; NULL si es para llevar',
  `nota_pedido` VARCHAR(120) DEFAULT NULL COMMENT 'Nota para cocina, por ejemplo la presa',
  `metodo_pago` ENUM('efectivo','qr','mixto') NOT NULL DEFAULT 'efectivo',
  `monto_efectivo` DECIMAL(10,2) DEFAULT NULL COMMENT 'Parte cobrada en efectivo',
  `monto_qr` DECIMAL(10,2) DEFAULT NULL COMMENT 'Parte cobrada por QR',
  `clave_cobro` CHAR(32) DEFAULT NULL COMMENT 'Código al azar que el navegador le pone a cada cobro: la base no admite dos ventas con la misma clave',
  `estado` ENUM('vigente','anulada') NOT NULL DEFAULT 'vigente' COMMENT 'Una venta anulada no cuenta en caja ni en reportes',
  `anulada_por` INT DEFAULT NULL COMMENT 'Administrador que autorizó la anulación',
  `fecha_anulacion` DATETIME DEFAULT NULL COMMENT 'Cuándo se anuló',
  `motivo_anulacion` VARCHAR(200) DEFAULT NULL COMMENT 'Motivo obligatorio de la anulación',
  PRIMARY KEY (`id_venta`),
  UNIQUE KEY `uq_venta_clave_cobro` (`clave_cobro`),
  KEY `idx_venta_usuario` (`usuario_id`),
  KEY `idx_venta_caja` (`caja_id`),
  KEY `idx_venta_anulada_por` (`anulada_por`),
  KEY `idx_venta_fecha` (`fecha_venta`),
  CONSTRAINT `fk_venta_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuario` (`id`),
  CONSTRAINT `fk_venta_caja` FOREIGN KEY (`caja_id`) REFERENCES `caja` (`id_caja`),
  CONSTRAINT `fk_venta_anulada_por` FOREIGN KEY (`anulada_por`) REFERENCES `usuario` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS `detalle_venta` (
  `id_detalle` INT NOT NULL AUTO_INCREMENT,
  `venta_id` INT DEFAULT NULL,
  `menu_id` INT DEFAULT NULL,
  `cantidad` INT DEFAULT NULL,
  `subtotal` DECIMAL(10,2) DEFAULT NULL,
  `precio_unitario` DECIMAL(10,2) DEFAULT NULL COMMENT 'Precio del producto al momento de la venta',
  PRIMARY KEY (`id_detalle`),
  KEY `idx_detalle_venta` (`venta_id`),
  KEY `idx_detalle_menu` (`menu_id`),
  CONSTRAINT `fk_detalle_venta` FOREIGN KEY (`venta_id`) REFERENCES `venta` (`id_venta`),
  CONSTRAINT `fk_detalle_menu` FOREIGN KEY (`menu_id`) REFERENCES `menu` (`id_menu`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS `ticket` (
  `id_ticket` INT NOT NULL AUTO_INCREMENT,
  `venta_id` INT DEFAULT NULL,
  `cliente_id` INT DEFAULT NULL,
  `fecha_emision` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `numero_pedido` INT DEFAULT NULL COMMENT 'Número del día: vuelve a empezar en 1 cada mañana',
  `emitido_por` INT DEFAULT NULL,
  `descuento` DECIMAL(10,2) DEFAULT 0.00 COMMENT 'Porcentaje de descuento',
  `total` DECIMAL(10,2) DEFAULT NULL,
  `efectivo_recibido` DECIMAL(10,2) DEFAULT 0.00,
  `cambio` DECIMAL(10,2) DEFAULT 0.00,
  PRIMARY KEY (`id_ticket`),
  KEY `idx_ticket_venta` (`venta_id`),
  KEY `idx_ticket_cliente` (`cliente_id`),
  KEY `idx_ticket_emitido_por` (`emitido_por`),
  KEY `idx_ticket_fecha` (`fecha_emision`),
  CONSTRAINT `fk_ticket_venta` FOREIGN KEY (`venta_id`) REFERENCES `venta` (`id_venta`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_ticket_cliente` FOREIGN KEY (`cliente_id`) REFERENCES `cliente` (`id_cliente`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_ticket_emitido_por` FOREIGN KEY (`emitido_por`) REFERENCES `usuario` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ---------------------------------------------------------------------
-- Inventario: lo que se cuenta (el pollo, en presas, y cada bebida envasada, que es un producto de la
-- carta) y el historial de sus movimientos (kardex): compras, ventas, anulaciones, salidas sin venta y
-- conteos. Cuántas presas descuenta cada producto está en menu.presas.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `articulo` (
  `id_articulo` INT NOT NULL AUTO_INCREMENT,
  `tipo` ENUM('pollo','bebida') NOT NULL COMMENT 'pollo: se cuenta en presas (8 por pollo); bebida: por unidad',
  `menu_id` INT DEFAULT NULL COMMENT 'La bebida es este producto de la carta (de ahí sale su nombre); vacío para el pollo',
  `stock` INT NOT NULL DEFAULT 0 COMMENT 'Lo que hay, en presas o unidades. Puede quedar negativo: la venta nunca se frena',
  `minimo` INT NOT NULL DEFAULT 0 COMMENT 'Se avisa cuando queda esto o menos (presas o unidades); 0: solo cuando se acaba',
  `costo_promedio` DECIMAL(10,4) NOT NULL DEFAULT 0.0000 COMMENT 'Lo que cuesta una presa o una unidad, promedio de las compras',
  `controlado_desde` DATETIME DEFAULT NULL COMMENT 'Primer conteo o primera compra: desde ahí lo que dice el sistema es real',
  `estado` ENUM('activo','inactivo') NOT NULL DEFAULT 'activo' COMMENT 'inactivo: su producto dejó de contarse por unidad',
  `un_solo_pollo` TINYINT GENERATED ALWAYS AS (CASE WHEN `tipo` = 'pollo' THEN 1 END) VIRTUAL COMMENT 'La base no admite un segundo pollo',
  PRIMARY KEY (`id_articulo`),
  UNIQUE KEY `uq_articulo_menu` (`menu_id`),
  UNIQUE KEY `uq_articulo_un_solo_pollo` (`un_solo_pollo`),
  CONSTRAINT `fk_articulo_menu` FOREIGN KEY (`menu_id`) REFERENCES `menu` (`id_menu`),
  CONSTRAINT `chk_articulo_menu` CHECK ((`tipo` = 'pollo' AND `menu_id` IS NULL) OR (`tipo` = 'bebida' AND `menu_id` IS NOT NULL)),
  CONSTRAINT `chk_articulo_minimo` CHECK (`minimo` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- El historial de movimientos (kardex): no se borra ni se cambia; un error se corrige con un conteo
CREATE TABLE IF NOT EXISTS `movimiento_inventario` (
  `id_movimiento` INT NOT NULL AUTO_INCREMENT,
  `articulo_id` INT NOT NULL,
  `tipo` ENUM('inicial','compra','venta','anulacion','salida','conteo') NOT NULL COMMENT 'inicial: el primer conteo (o el cero antes de la primera compra); anulacion: lo que devuelve una venta anulada',
  `cantidad` INT NOT NULL COMMENT 'Presas o unidades: positiva si entra, negativa si sale; en un conteo, lo contado menos lo que decía el sistema',
  `saldo` INT NOT NULL COMMENT 'Lo que quedó después de este movimiento',
  `costo_total` DECIMAL(10,2) DEFAULT NULL COMMENT 'Solo en las compras: lo que se pagó',
  `motivo` ENUM('almuerzo','cena','cortesia','danio','sobrante','otro') DEFAULT NULL COMMENT 'Solo en las salidas. almuerzo y cena: del personal; sobrante: presas cocidas que sobraron al cerrar la caja',
  `detalle` VARCHAR(60) DEFAULT NULL COMMENT 'Opcional; obligatorio en una salida por otro motivo',
  `venta_id` INT DEFAULT NULL COMMENT 'La venta que lo descontó o que se anuló',
  `caja_id` INT DEFAULT NULL COMMENT 'La caja en cuyo cierre se anotó el sobrante',
  `usuario_id` INT NOT NULL COMMENT 'Quién lo hizo',
  `fecha` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `clave` VARCHAR(32) DEFAULT NULL COMMENT 'Código al azar del navegador: la misma compra, salida o conteo enviado dos veces se guarda una sola vez',
  `clave_envio` VARCHAR(32) GENERATED ALWAYS AS (CASE WHEN `tipo` IN ('compra', 'salida') THEN `clave` END) VIRTUAL COMMENT 'La clave de una compra o salida: la base no admite dos con la misma, aunque sean de artículos distintos',
  PRIMARY KEY (`id_movimiento`),
  UNIQUE KEY `uq_movimiento_clave` (`clave`, `articulo_id`),
  UNIQUE KEY `uq_movimiento_clave_envio` (`clave_envio`),
  KEY `idx_movimiento_articulo` (`articulo_id`, `fecha`),
  KEY `idx_movimiento_fecha` (`fecha`),
  KEY `idx_movimiento_venta` (`venta_id`),
  KEY `idx_movimiento_caja` (`caja_id`),
  KEY `idx_movimiento_usuario` (`usuario_id`),
  CONSTRAINT `fk_movimiento_articulo` FOREIGN KEY (`articulo_id`) REFERENCES `articulo` (`id_articulo`),
  CONSTRAINT `fk_movimiento_venta` FOREIGN KEY (`venta_id`) REFERENCES `venta` (`id_venta`),
  CONSTRAINT `fk_movimiento_caja` FOREIGN KEY (`caja_id`) REFERENCES `caja` (`id_caja`),
  CONSTRAINT `fk_movimiento_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuario` (`id`),
  CONSTRAINT `chk_movimiento_signo` CHECK ((`tipo` IN ('compra', 'anulacion') AND `cantidad` > 0) OR (`tipo` IN ('venta', 'salida') AND `cantidad` < 0) OR `tipo` IN ('inicial', 'conteo')),
  CONSTRAINT `chk_movimiento_motivo` CHECK ((`tipo` = 'salida' AND `motivo` IS NOT NULL) OR (`tipo` <> 'salida' AND `motivo` IS NULL)),
  CONSTRAINT `chk_movimiento_costo` CHECK ((`tipo` = 'compra' AND `costo_total` IS NOT NULL AND `costo_total` > 0) OR (`tipo` <> 'compra' AND `costo_total` IS NULL)),
  CONSTRAINT `chk_movimiento_venta` CHECK ((`tipo` IN ('venta', 'anulacion') AND `venta_id` IS NOT NULL) OR (`tipo` NOT IN ('venta', 'anulacion') AND `venta_id` IS NULL)),
  CONSTRAINT `chk_movimiento_sobrante` CHECK ((`motivo` IS NOT NULL AND `motivo` = 'sobrante' AND `caja_id` IS NOT NULL) OR ((`motivo` IS NULL OR `motivo` <> 'sobrante') AND `caja_id` IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ---------------------------------------------------------------------
-- Pronóstico del pollo: cada mañana, las presas que se venderán en cada uno de los 7 días siguientes, con lo
-- vendido hasta la noche anterior. chronos2 es el modelo Chronos-2 (con su rango y cuánto conviene preparar);
-- regla7, el promedio de los últimos 7 días, para comparar. Lo de una noche solo se reemplaza si se vuelve
-- a calcular esa misma noche: así se mide cuánto se equivocó cada uno
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `pronostico` (
  `id_pronostico` INT NOT NULL AUTO_INCREMENT,
  `noche` DATE NOT NULL COMMENT 'El último día de ventas que conoció el pronóstico (se calcula a la mañana siguiente)',
  `fecha` DATE NOT NULL COMMENT 'El día pronosticado',
  `metodo` ENUM('chronos2','regla7') NOT NULL COMMENT 'chronos2: el modelo Chronos-2; regla7: el promedio de los últimos 7 días, para comparar',
  `p10` DECIMAL(7,1) DEFAULT NULL COMMENT 'Presas: 1 de cada 10 días se vende menos (solo chronos2)',
  `p50` DECIMAL(7,1) NOT NULL COMMENT 'Presas: lo más probable',
  `p90` DECIMAL(7,1) DEFAULT NULL COMMENT 'Presas: 1 de cada 10 días se vende más (solo chronos2)',
  `nivel` DECIMAL(3,2) DEFAULT NULL COMMENT 'El nivel con el que se calculó cuánto preparar, de 0.50 a 0.90 (solo chronos2)',
  `preparar` DECIMAL(7,1) DEFAULT NULL COMMENT 'Presas a ese nivel: lo que conviene tener listo para vender (solo chronos2)',
  `personal` DECIMAL(6,1) NOT NULL DEFAULT 0.0 COMMENT 'Presas por día del almuerzo y la cena del personal (promedio de la semana anterior)',
  `calculado` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Cuándo se calculó',
  PRIMARY KEY (`id_pronostico`),
  UNIQUE KEY `uq_pronostico` (`noche`, `fecha`, `metodo`),
  KEY `idx_pronostico_fecha` (`fecha`, `metodo`, `noche`),
  CONSTRAINT `chk_pronostico_fecha` CHECK (`fecha` > `noche`),
  CONSTRAINT `chk_pronostico_metodo` CHECK (
    (`metodo` = 'chronos2' AND `p10` IS NOT NULL AND `p90` IS NOT NULL AND `nivel` IS NOT NULL AND `preparar` IS NOT NULL
      AND `p10` >= 0 AND `p10` <= `p50` AND `p50` <= `preparar` AND `preparar` <= `p90` AND `nivel` BETWEEN 0.50 AND 0.90)
    OR (`metodo` = 'regla7' AND `p10` IS NULL AND `p90` IS NULL AND `nivel` IS NULL AND `preparar` IS NULL AND `p50` >= 0)),
  CONSTRAINT `chk_pronostico_personal` CHECK (`personal` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ---------------------------------------------------------------------
-- Ajustes que el dueño cambia desde el sistema, sin tocar el código
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `configuracion` (
  `clave` VARCHAR(50) NOT NULL,
  `valor` VARCHAR(255) NOT NULL,
  `descripcion` VARCHAR(150) DEFAULT NULL,
  PRIMARY KEY (`clave`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;
