-- Inventario: lo que se cuenta (el pollo, en presas, y cada bebida envasada) y el historial de sus movimientos.
--
-- 1. A `menu` le agrega `presas`: cuántas presas de pollo descuenta del inventario cada uno que se vende.
-- 2. Crea `articulo`: lo que se cuenta. Un solo pollo, guardado en presas (8 por pollo), y una fila por cada
--    bebida envasada, que es un producto de la carta (su nombre sale de ahí, no se escribe dos veces).
--    Guarda cuánto hay, el mínimo para el aviso, el costo promedio y desde cuándo se controla.
-- 3. Crea `movimiento_inventario` (el kardex): cada compra, venta, anulación, salida sin venta (con su motivo;
--    también las presas que sobran al cerrar la caja) y conteo, con lo que quedó después, quién y cuándo.
--    La base rechaza un movimiento que no tiene sentido (una venta que suma, una compra sin lo pagado...) y dos
--    compras o salidas con la misma clave, aunque sean de artículos distintos.
-- 4. Carga el pollo y las 16 bebidas envasadas (productos 5 a 20), y las presas de cada producto, como se
--    acordó el 16 de noviembre de 2026: Económico, Económico extra, Salchipollo, Porción pollo y Broaster
--    Eco., 1; Cuarto, 2; Medio pollo y Medio pollo completo, 4; Pollo entero y Entero completo, 8. Los demás
--    no descuentan nada (porciones, Salchipapa, Salchi con huevo, Vasos y Jarra). Se cambia desde Productos.
-- 5. Quita las tablas del inventario anterior (insumo, receta, compra y consumo_interno), que nunca se usaron.
--    Si alguna tiene datos, se detiene antes de borrar (error 3819 en MySQL, 4025 en MariaDB) y no borra nada.
--
-- Se puede volver a correr (por ejemplo, si se cortó a mitad): lo que ya está no se repite, y las presas de
-- esos productos vuelven a quedar como se acordaron.
-- Es para las bases creadas con instalacion/01_estructura.sql antes de este cambio; las instalaciones
-- nuevas ya lo traen. Sirve en MySQL 8 y en MariaDB. Antes de correrla: respaldar la base.

SET NAMES utf8mb4;
-- El paso 4 cambia varias filas a la vez: con Workbench, su "modo seguro" podría rechazarlo
SET SQL_SAFE_UPDATES = 0;

-- 1. Presas de pollo por producto. MySQL no tiene "ADD COLUMN IF NOT EXISTS": se pregunta antes si la
--    columna existe y la orden se arma según la respuesta (así se puede volver a correr)
SET @falta_presas = (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
                      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'menu' AND COLUMN_NAME = 'presas');
SET @orden = IF(@falta_presas,
  'ALTER TABLE `menu` ADD COLUMN `presas` TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT ''Presas de pollo que descuenta del inventario cada uno que se vende (8 = un pollo entero)''',
  'DO 0');
PREPARE paso FROM @orden;
EXECUTE paso;
DEALLOCATE PREPARE paso;

-- 2. Lo que se cuenta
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

-- 3. El historial de movimientos (kardex): no se borra ni se cambia; un error se corrige con un conteo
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

-- 4. El pollo, las bebidas envasadas y las presas de cada producto. Con los mismos números que una
--    instalación nueva: el pollo es el 1 y la bebida del producto 5 es la 2, la del 6 la 3, y así
INSERT IGNORE INTO `articulo` (`id_articulo`, `tipo`, `menu_id`) VALUES (1, 'pollo', NULL);
INSERT IGNORE INTO `articulo` (`id_articulo`, `tipo`, `menu_id`)
  SELECT `id_menu` - 3, 'bebida', `id_menu` FROM `menu` WHERE `id_menu` BETWEEN 5 AND 20 ORDER BY `id_menu`;

UPDATE `menu` SET `presas` = CASE `id_menu`
    WHEN 1 THEN 1   -- Económico
    WHEN 2 THEN 1   -- Económico extra
    WHEN 3 THEN 1   -- Salchipollo
    WHEN 21 THEN 2  -- Cuarto
    WHEN 22 THEN 4  -- Medio pollo completo
    WHEN 23 THEN 8  -- Entero completo
    WHEN 24 THEN 1  -- Porción pollo
    WHEN 28 THEN 8  -- Pollo entero
    WHEN 29 THEN 4  -- Medio pollo
    WHEN 31 THEN 1  -- Broaster Eco.
  END
WHERE `id_menu` IN (1, 2, 3, 21, 22, 23, 24, 28, 29, 31);

-- 5. El inventario anterior: sus tablas se quitan solo si están vacías. Se cuentan sus filas (solo las de las
--    tablas que todavía existen) y la cuenta va a una tabla de paso que solo admite 0: si hay datos, la
--    base rechaza la cuenta y la migración se detiene aquí, sin borrar nada
CREATE TEMPORARY TABLE IF NOT EXISTS `revisar_inventario_anterior` (
  `filas` INT NOT NULL,
  CONSTRAINT `chk_inventario_anterior_vacio` CHECK (`filas` = 0)
);
SET @cuentas = (SELECT GROUP_CONCAT(CONCAT('(SELECT COUNT(*) FROM `', `TABLE_NAME`, '`)') SEPARATOR ' + ')
                  FROM information_schema.TABLES
                 WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` IN ('insumo', 'receta', 'compra', 'consumo_interno'));
SET @orden = CONCAT('INSERT INTO `revisar_inventario_anterior` (`filas`) SELECT ', COALESCE(@cuentas, '0'));
PREPARE paso FROM @orden;
EXECUTE paso;
DEALLOCATE PREPARE paso;
DROP TEMPORARY TABLE `revisar_inventario_anterior`;
DROP TABLE IF EXISTS `consumo_interno`, `compra`, `receta`, `insumo`;
