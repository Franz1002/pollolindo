-- Módulo Carta: historial de precios y categorías protegidas.
--
-- 1) Crea la tabla `historial_precio`: cada cambio de precio queda guardado con el
--    precio anterior, el nuevo, quién lo hizo y cuándo. No toca los precios actuales.
-- 2) Cambia la llave foránea de `menu` hacia `categoria`: antes, borrar una categoría
--    borraba también todos sus productos (ON DELETE CASCADE). Ahora la base rechaza
--    borrar una categoría que todavía tiene productos.
--
-- No borra ni modifica ningún producto, categoría ni venta.
-- Se puede correr más de una vez sin dañar nada.
-- Es para las bases creadas con instalacion/01_estructura.sql antes de este cambio;
-- las instalaciones nuevas ya lo traen. Sirve en MySQL 8 y en MariaDB.
-- Antes de correrla: respaldar la base.

SET NAMES utf8mb4;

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

-- En dos pasos: primero se quita la llave anterior y después se crea la nueva, sin CASCADE
ALTER TABLE `menu` DROP FOREIGN KEY `fk_menu_categoria`;

ALTER TABLE `menu`
  ADD CONSTRAINT `fk_menu_categoria` FOREIGN KEY (`categoria_id`) REFERENCES `categoria` (`id_categoria`);
