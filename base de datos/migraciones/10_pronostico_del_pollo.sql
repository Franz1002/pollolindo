-- IA: el pronóstico del pollo de cada día.
--
-- Crea `pronostico`: cada mañana el sistema pronostica cuántas presas se venderán en cada uno de los 7 días
-- siguientes, con lo vendido hasta la noche anterior, y lo guarda aquí (lo hace herramientas/pronosticar.php,
-- que corre una tarea de Windows, o el botón "Calcular ahora" de Reportes). Inicio y Reportes solo leen esta
-- tabla: nunca esperan a la IA. Se guarda lo que dijo cada método:
--   - chronos2: el modelo Chronos-2. Lo más probable, el rango (de 1 de cada 10 días que se vende menos a 1 de
--     cada 10 que se vende más) y cuánto conviene tener listo para vender, con el nivel con el que se calculó;
--   - regla7: el promedio de los últimos 7 días, la regla de siempre, para comparar.
-- Lo de una noche solo se reemplaza si se vuelve a calcular esa misma noche: así se puede medir, día por día,
-- cuánto se equivocó cada método con lo que se sabía la noche anterior. La base rechaza un pronóstico que no
-- tiene sentido (un rango al revés, presas negativas, un día que no es posterior a la noche).
-- Agrega también a la configuración los días que tarda en llegar el pollo pedido (2; se cambia en Configuración):
-- con esa anticipación avisa Inicio que hay que pedir.
--
-- Se puede volver a correr: lo que ya está no se repite (la tabla, solo con el aviso 1050).
-- Es para las bases creadas con instalacion/01_estructura.sql antes de este cambio; las instalaciones
-- nuevas ya la traen. Sirve en MySQL 8 y en MariaDB. Antes de correrla: respaldar la base.

SET NAMES utf8mb4;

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

INSERT IGNORE INTO `configuracion` (`clave`, `valor`, `descripcion`) VALUES ('pollo_dias_pedido','2','Días que tarda en llegar el pollo pedido: Inicio avisa con esa anticipación');
