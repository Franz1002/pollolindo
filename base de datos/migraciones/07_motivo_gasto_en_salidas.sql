-- Salidas de dinero de la caja: "Compra" y "Pago" pasan a ser un solo motivo, "Gasto".
--
-- Para la caja daban la misma cuenta (las dos restan lo que salió del cajón) y en el local se confundían;
-- en qué se gastó lo dice el detalle (gas, delivery...). Quedan tres motivos: gasto, retiro (del dueño)
-- y otro.
--
-- 1. Agrega "gasto" a la lista de motivos, junto a los de antes.
-- 2. Las salidas anotadas como compra o pago pasan a gasto. No cambia ningún otro dato.
-- 3. Quita "compra" y "pago" de la lista.
--
-- Se puede volver a correr (por ejemplo, si se cortó a mitad): repite los mismos pasos y no cambia nada más.
-- Es para las bases creadas con instalacion/01_estructura.sql antes de este cambio; las instalaciones
-- nuevas ya lo traen. Sirve en MySQL 8 y en MariaDB. Antes de correrla: respaldar la base.

SET NAMES utf8mb4;
-- El "modo seguro" de Workbench rechazaría el paso 2 aunque usa la llave
SET SQL_SAFE_UPDATES = 0;

-- 1. "gasto" se suma a la lista
ALTER TABLE `salida_caja`
  MODIFY `motivo` ENUM('compra','pago','retiro','otro','gasto') NOT NULL COMMENT 'gasto: compras y pagos del local; retiro: retiro del dueño';

-- 2. Las compras y los pagos ya anotados pasan a ser gastos
UPDATE `salida_caja` SET `motivo` = 'gasto' WHERE `id_salida` > 0 AND `motivo` IN ('compra', 'pago');

-- 3. La lista queda con los tres motivos
ALTER TABLE `salida_caja`
  MODIFY `motivo` ENUM('gasto','retiro','otro') NOT NULL COMMENT 'gasto: compras y pagos del local; retiro: retiro del dueño';
