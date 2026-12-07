-- Caja: quita la columna `total_cierre`.
--
-- Desde la migración 06 el cierre guarda cada dato en su columna: lo vendido, lo cobrado en efectivo, lo cobrado
-- por QR, las salidas y lo que debía haber en el cajón. `total_cierre` quedó de la versión anterior: guardaba lo
-- mismo que `efectivo_esperado`, ningún programa la lee y desde entonces queda vacía. Una columna que nadie usa
-- confunde a quien mira la base (por el nombre parece "lo vendido" y no lo es): se quita.
--
-- No se pierde nada: antes de quitarla se cuentan las cajas donde `total_cierre` dice algo distinto de
-- `efectivo_esperado`. Si hay alguna, la base rechaza la cuenta (error 3819 en MySQL, 4025 en MariaDB), la
-- migración se detiene ahí y la columna no se quita, aunque el programa que la corre siga con lo que falta.
--
-- Se puede volver a correr: si la columna ya no está, no hace nada.
-- Es para las bases creadas con instalacion/01_estructura.sql antes de este cambio; las instalaciones
-- nuevas ya no la traen. Sirve en MySQL 8 y en MariaDB. Antes de correrla: respaldar la base.

SET NAMES utf8mb4;

SET @esta = (SELECT COUNT(*) > 0 FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'caja' AND COLUMN_NAME = 'total_cierre');

-- 1. Cuántas cajas guardan en `total_cierre` algo que no está en `efectivo_esperado` (la cuenta se arma solo si la
--    columna todavía está: nombrarla cuando ya no existe sería un error)
SET @distintas = 1;
SET @orden = IF(@esta,
  'SET @distintas = (SELECT COUNT(*) FROM `caja` WHERE `total_cierre` IS NOT NULL AND NOT (`total_cierre` <=> `efectivo_esperado`))',
  'SET @distintas = 0');
PREPARE paso FROM @orden;
EXECUTE paso;
DEALLOCATE PREPARE paso;

-- 2. La cuenta va a una tabla de paso que solo admite 0: si hay cajas así, la migración se detiene aquí
CREATE TEMPORARY TABLE IF NOT EXISTS `revisar_total_cierre` (
  `cajas` INT NOT NULL,
  CONSTRAINT `chk_total_cierre_repetido` CHECK (`cajas` = 0)
);
INSERT INTO `revisar_total_cierre` (`cajas`) VALUES (@distintas);
DROP TEMPORARY TABLE `revisar_total_cierre`;

-- 3. Quita la columna (solo si está y no guarda nada propio)
SET @orden = IF(@esta AND @distintas = 0, 'ALTER TABLE `caja` DROP COLUMN `total_cierre`', 'DO 0');
PREPARE paso FROM @orden;
EXECUTE paso;
DEALLOCATE PREPARE paso;
