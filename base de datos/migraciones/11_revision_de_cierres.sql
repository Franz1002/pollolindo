-- IA: la revisión de los cierres de caja.
--
-- Agrega a `caja` lo que hace falta para revisar un cierre que quedó para revisar:
--   - ia_variable: lo que más alejó el cierre de lo habitual según el modelo de IA, cuando lo evaluó (el nombre de
--     la variable y "+" si fue más que de costumbre o "-" si fue menos; por ejemplo "anuladas+");
--   - pronostico_noche: con el pronóstico de qué noche se compararon las presas vendidas al cerrar (vacía si no se
--     pudo comparar: sin pronóstico de ese día, o con otra caja que vendió ese mismo día). Así la revisión muestra
--     siempre lo mismo que vio el cierre;
--   - revision, revision_nota, revisada_por y fecha_revision: lo que dijo el administrador al revisarlo ("cierto":
--     faltó o sobró dinero, o algo se anotó mal; "falsa": estaba todo bien, fue una falsa alarma), qué pasó, quién
--     y cuándo. Con esto se mide en el uso real cuántas veces acierta cada aviso.
-- La base no admite una revisión sin quién ni cuándo, ni la revisión de una caja abierta o que no quedó para
-- revisar.
--
-- Se puede volver a correr: si las columnas ya están, no hace nada.
-- Es para las bases creadas con instalacion/01_estructura.sql antes de este cambio; las instalaciones
-- nuevas ya lo traen. Sirve en MySQL 8 y en MariaDB. Antes de correrla: respaldar la base.

SET NAMES utf8mb4;

SET @falta_revision = (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'caja' AND COLUMN_NAME = 'revision');
SET @orden = IF(@falta_revision,
  'ALTER TABLE `caja`
     ADD COLUMN `ia_variable` VARCHAR(40) DEFAULT NULL COMMENT ''Lo que más alejó el cierre de lo habitual según la IA: la variable y + (más que de costumbre) o - (menos)'' AFTER `score_anomalia`,
     ADD COLUMN `pronostico_noche` DATE DEFAULT NULL COMMENT ''Con el pronóstico de qué noche se compararon las presas vendidas al cerrar; vacía si no se pudo comparar'' AFTER `ia_variable`,
     ADD COLUMN `revision` ENUM(''cierto'',''falsa'') DEFAULT NULL COMMENT ''Lo que dijo el administrador al revisarlo: cierto (faltó o sobró dinero, o algo se anotó mal) o falsa (falsa alarma)'' AFTER `motivo_anomalia`,
     ADD COLUMN `revision_nota` VARCHAR(200) DEFAULT NULL COMMENT ''Qué pasó, en palabras del administrador (opcional)'' AFTER `revision`,
     ADD COLUMN `revisada_por` INT DEFAULT NULL COMMENT ''Quién lo revisó'' AFTER `revision_nota`,
     ADD COLUMN `fecha_revision` DATETIME DEFAULT NULL COMMENT ''Cuándo se revisó'' AFTER `revisada_por`,
     ADD KEY `idx_caja_revisada_por` (`revisada_por`),
     ADD CONSTRAINT `fk_caja_revisada_por` FOREIGN KEY (`revisada_por`) REFERENCES `usuario` (`id`),
     ADD CONSTRAINT `chk_caja_revision` CHECK (`revision` IS NULL OR (`estado` = ''cerrada'' AND `es_anomalia` = 1
       AND `revisada_por` IS NOT NULL AND `fecha_revision` IS NOT NULL))',
  'DO 0');
PREPARE paso FROM @orden;
EXECUTE paso;
DEALLOCATE PREPARE paso;
