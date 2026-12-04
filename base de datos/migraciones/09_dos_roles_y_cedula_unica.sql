-- Usuarios: dos roles, cédula única, contraseña temporal y sin correo.
--
-- 1. Deja solo dos roles: 1 = Administrador y 2 = Cajero. Quien tenía otro cargo (Cocinero, Mesero...) pasa a
--    cajero, que es como ya entraba: el sistema solo distinguía al administrador. Se quitan los otros ocho cargos.
-- 2. Cada usuario está activo (1) o dado de baja (0): otro estado pasa a 0, que es como ya se lo trataba.
-- 3. En la tabla usuario:
--    - cambiar_clave: la contraseña es temporal (la puso el administrador) y la persona elige la suya al entrar;
--    - se quita el correo: sin internet no sirve, y un dato personal que no se usa no se guarda;
--    - el celular pasa a ser opcional (vacío si no tiene; antes se anotaba 0);
--    - la base no admite dos usuarios con la misma cédula, ni un rol o un estado que el sistema no conoce.
--    Si dos usuarios tienen la misma cédula, la migración se detiene en el paso 3 (error 1062, que dice cuál;
--    en MariaDB el error es otro, 1834) sin cambiar la tabla. Las repetidas se ven con
--        SELECT cedula FROM usuario GROUP BY cedula HAVING COUNT(*) > 1
--    Se corrige la cédula de uno de ellos y se vuelve a correr.
-- 4. Un celular anotado como 0 queda vacío.
--
-- Se puede volver a correr (por ejemplo, si se cortó a mitad): lo que ya está no se repite.
-- Es para las bases creadas con instalacion/01_estructura.sql antes de este cambio; las instalaciones
-- nuevas ya lo traen. Sirve en MySQL 8 y en MariaDB. Antes de correrla: respaldar la base.

SET NAMES utf8mb4;
-- Los pasos 1, 2 y 4 cambian varias filas a la vez: con Workbench, su "modo seguro" podría rechazarlo
SET SQL_SAFE_UPDATES = 0;

-- 1. Dos roles, con los mismos nombres que una instalación nueva (si ya existen, el INSERT no hace nada)
INSERT INTO `tipo` (`id_tipo`, `nombre_tipo`, `descripcion_tipo`) VALUES (1, 'Administrador', ''), (2, 'Cajero', '')
  ON DUPLICATE KEY UPDATE `nombre_tipo` = `nombre_tipo`;
UPDATE `tipo`
   SET `nombre_tipo` = CASE `id_tipo` WHEN 1 THEN 'Administrador' ELSE 'Cajero' END,
       `descripcion_tipo` = CASE `id_tipo`
           WHEN 1 THEN 'Ve y maneja todo el sistema: ventas, caja, carta, inventario, reportes, usuarios y configuración'
           ELSE 'Vende, abre y cierra su caja y anota en Inventario lo que sale sin venderse'
         END
 WHERE `id_tipo` IN (1, 2);
UPDATE `usuario` SET `tipo` = 2 WHERE `tipo` NOT IN (1, 2);
DELETE FROM `tipo` WHERE `id_tipo` NOT IN (1, 2);
-- El contador de números de la tabla sigue después del 2, como en una instalación nueva
ALTER TABLE `tipo` AUTO_INCREMENT = 3;

-- 2. Activo o dado de baja
UPDATE `usuario` SET `estado` = 0 WHERE `estado` <> 1;

-- 3. La tabla usuario. MySQL no tiene "ADD COLUMN IF NOT EXISTS": se pregunta antes si la columna nueva existe
--    y la orden se arma según la respuesta (así se puede volver a correr). Es una sola orden: si la base la
--    rechaza (dos usuarios con la misma cédula), no cambia nada de la tabla
SET @falta_cambiar_clave = (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
                             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuario' AND COLUMN_NAME = 'cambiar_clave');
SET @orden = IF(@falta_cambiar_clave,
  'ALTER TABLE `usuario`
     DROP COLUMN `email`,
     ADD COLUMN `cambiar_clave` BOOLEAN NOT NULL DEFAULT FALSE COMMENT ''La contraseña es temporal (la puso el administrador): al entrar, la persona elige la suya'' AFTER `password`,
     MODIFY COLUMN `cedula` VARCHAR(30) NOT NULL COMMENT ''Con ella se inicia sesión: no se repite'',
     MODIFY COLUMN `celular` INT DEFAULT NULL COMMENT ''Opcional'',
     MODIFY COLUMN `tipo` INT NOT NULL COMMENT ''1 = administrador; 2 = cajero'',
     MODIFY COLUMN `estado` INT NOT NULL COMMENT ''1 = activo; 0 = dado de baja (no se borra: sus ventas y sus cierres lo nombran)'',
     ADD UNIQUE KEY `uq_usuario_cedula` (`cedula`),
     ADD CONSTRAINT `chk_usuario_tipo` CHECK (`tipo` IN (1, 2)),
     ADD CONSTRAINT `chk_usuario_estado` CHECK (`estado` IN (0, 1))',
  'DO 0');
PREPARE paso FROM @orden;
EXECUTE paso;
DEALLOCATE PREPARE paso;

-- 4. Sin celular: vacío en lugar de 0
UPDATE `usuario` SET `celular` = NULL WHERE `celular` = 0;
