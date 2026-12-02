-- Caja: cambio inicial, totales del cierre, salidas de dinero, tolerancia y una caja abierta por persona.
--
-- 1. Agrega a `configuracion` la tolerancia de la caja: Bs 5.00.
-- 2. Crea `salida_caja`: el dinero que se saca del cajón durante el turno (compras, pagos, retiros del
--    dueño), con quién y cuándo la anotó, y su anulación.
-- 3. A `caja` le agrega:
--    - `fondo_inicial`: el cambio con el que se abrió (0 si no hubo).
--    - lo que se guarda al cerrar: `total_vendido`, `ventas_efectivo`, `ventas_qr` y `total_salidas`.
--    - `tolerancia`: la diferencia en Bs que se aceptaba sin revisar al cerrar (queda vacía en los cierres
--      de antes, que usaban la regla del 15 %).
--    - `abierta_de`: una columna que calcula la base (quién la tiene abierta), con un índice único: así la
--      base no admite dos cajas abiertas de la misma persona.
--    Y documenta `efectivo_esperado` (desde ahora: cambio inicial + ventas en efectivo - salidas) y
--    `total_cierre` (se deja de usar: guardaba lo mismo que efectivo_esperado).
-- 4. Completa las cajas ya cerradas con sus totales, calculados de sus ventas sin las anuladas, con la
--    misma regla que usa el cierre. No cambia ninguna venta ni ningún otro dato.
--
-- Solo agrega: el sistema de hoy sigue funcionando igual con la migración corrida.
-- Se puede volver a correr si se cortó a mitad: los pasos 1 y 2 no se repiten (dan avisos, no errores),
-- el 3 se detiene con el error 1060 ("la columna ya existe") si ya estaba hecho, y el 4 solo completa
-- las cajas cerradas que no tengan sus totales. Si alguien tiene dos cajas abiertas, se detiene en el
-- paso 3 sin cambiar la tabla caja (error 1062): hay que cerrar una y volver a correrla.
-- Es para las bases creadas con instalacion/01_estructura.sql antes de este cambio; las instalaciones
-- nuevas ya lo traen. Sirve en MySQL 8 y en MariaDB. Antes de correrla: respaldar la base.

SET NAMES utf8mb4;
-- El paso 4 cambia varias filas a la vez: con Workbench, su "modo seguro" lo rechazaría
SET SQL_SAFE_UPDATES = 0;

-- 1. La tolerancia de la caja
INSERT IGNORE INTO `configuracion` (`clave`, `valor`, `descripcion`) VALUES
  ('tolerancia_caja', '5.00', 'Diferencia en Bs que se acepta al cerrar la caja sin marcarla para revisar');

-- 2. El dinero que sale del cajón durante el turno: resta de lo que debe haber al cerrar
CREATE TABLE IF NOT EXISTS `salida_caja` (
  `id_salida` INT NOT NULL AUTO_INCREMENT,
  `caja_id` INT NOT NULL COMMENT 'Caja abierta de la que salió el dinero',
  `monto` DECIMAL(10,2) NOT NULL,
  `motivo` ENUM('compra','pago','retiro','otro') NOT NULL COMMENT 'retiro: retiro del dueño',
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

-- 3. La tabla caja
ALTER TABLE `caja`
  ADD COLUMN `fondo_inicial` DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Cambio con el que se abrió la caja' AFTER `fecha_apertura`,
  MODIFY COLUMN `total_cierre` DECIMAL(10,2) DEFAULT NULL COMMENT 'Se deja de usar con el módulo Caja: guardaba lo mismo que efectivo_esperado',
  ADD COLUMN `total_vendido` DECIMAL(10,2) DEFAULT NULL COMMENT 'Lo vendido, sin las ventas anuladas (se guarda al cerrar)' AFTER `total_cierre`,
  ADD COLUMN `ventas_efectivo` DECIMAL(10,2) DEFAULT NULL COMMENT 'Lo cobrado en efectivo (se guarda al cerrar)' AFTER `total_vendido`,
  ADD COLUMN `ventas_qr` DECIMAL(10,2) DEFAULT NULL COMMENT 'Lo cobrado por QR, que no entra al cajón (se guarda al cerrar)' AFTER `ventas_efectivo`,
  ADD COLUMN `total_salidas` DECIMAL(10,2) DEFAULT NULL COMMENT 'Lo que se sacó del cajón, sin las salidas anuladas (se guarda al cerrar)' AFTER `ventas_qr`,
  MODIFY COLUMN `efectivo_esperado` DECIMAL(10,2) DEFAULT NULL COMMENT 'Debe haber en el cajón: cambio inicial + ventas en efectivo - salidas',
  ADD COLUMN `tolerancia` DECIMAL(10,2) DEFAULT NULL COMMENT 'Diferencia en Bs que se aceptaba sin revisar al cerrar; vacía en los cierres de antes (regla del 15 %)' AFTER `diferencia`,
  ADD COLUMN `abierta_de` INT GENERATED ALWAYS AS (CASE WHEN `estado` = 'abierta' THEN `usuario_id` END) VIRTUAL COMMENT 'Quién la tiene abierta: la base no admite dos cajas abiertas de la misma persona' AFTER `cerrado_por`,
  ADD UNIQUE KEY `uq_caja_abierta_de` (`abierta_de`);

-- 4. Las cajas ya cerradas, con sus totales: los mismos que calculó su cierre (sin salidas: no existían).
--    Solo completa las que todavía no los tienen: se puede volver a correr esta parte sola sin pisar nada
UPDATE `caja` c
  LEFT JOIN (
    SELECT v.caja_id,
           SUM(t.total) AS vendido,
           SUM(CASE v.metodo_pago WHEN 'qr' THEN 0 WHEN 'mixto' THEN COALESCE(v.monto_efectivo, 0) ELSE t.total END) AS efectivo,
           SUM(CASE v.metodo_pago WHEN 'qr' THEN t.total WHEN 'mixto' THEN COALESCE(v.monto_qr, 0) ELSE 0 END) AS qr
    FROM ticket t
    INNER JOIN venta v ON v.id_venta = t.venta_id
    WHERE v.estado = 'vigente' AND v.caja_id IS NOT NULL
    GROUP BY v.caja_id
  ) r ON r.caja_id = c.id_caja
SET c.total_vendido = COALESCE(r.vendido, 0),
    c.ventas_efectivo = COALESCE(r.efectivo, 0),
    c.ventas_qr = COALESCE(r.qr, 0),
    c.total_salidas = 0
WHERE c.id_caja > 0 AND c.estado = 'cerrada' AND c.total_vendido IS NULL;
