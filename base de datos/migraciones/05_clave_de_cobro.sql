-- Vender: clave de cobro, para que una misma venta no se guarde dos veces.
--
-- Agrega a `venta` la columna `clave_cobro`: un código al azar que el navegador le pone a
-- cada cobro. La base no admite dos ventas con la misma clave. Así, si el mismo cobro llega
-- dos veces (por ejemplo, no hubo respuesta y se volvió a pulsar Cobrar), se guarda una sola.
--
-- No borra ni modifica ninguna venta: las que ya existen quedan sin clave (NULL), y la base
-- sí permite muchas ventas sin clave.
-- Si se corre por segunda vez, da el error 1060 ("la columna ya existe") y no cambia nada.
-- Es para las bases creadas con instalacion/01_estructura.sql antes de este cambio;
-- las instalaciones nuevas ya lo traen. Sirve en MySQL 8 y en MariaDB.
-- Antes de correrla: respaldar la base.

SET NAMES utf8mb4;

ALTER TABLE `venta`
  ADD COLUMN `clave_cobro` CHAR(32) DEFAULT NULL COMMENT 'Código al azar que el navegador le pone a cada cobro: la base no admite dos ventas con la misma clave' AFTER `monto_qr`,
  ADD UNIQUE KEY `uq_venta_clave_cobro` (`clave_cobro`);
