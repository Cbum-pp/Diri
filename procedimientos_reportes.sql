USE diri2;

DROP PROCEDURE IF EXISTS sp_diri2_resumen_catalogo;
DROP PROCEDURE IF EXISTS sp_diri2_intentos_login;

DELIMITER $$

CREATE PROCEDURE sp_diri2_resumen_catalogo()
READS SQL DATA
SQL SECURITY INVOKER
BEGIN
    SELECT 'usuarios' AS grupo, estado AS etiqueta, COUNT(*) AS cantidad
    FROM usuarios
    GROUP BY estado
    UNION ALL
    SELECT 'tramites' AS grupo, estado AS etiqueta, COUNT(*) AS cantidad
    FROM tramites
    GROUP BY estado
    UNION ALL
    SELECT 'establecimientos' AS grupo, estado AS etiqueta, COUNT(*) AS cantidad
    FROM establecimientos
    GROUP BY estado
    ORDER BY grupo, etiqueta;
END$$

CREATE PROCEDURE sp_diri2_intentos_login(IN p_desde DATETIME(6), IN p_hasta DATETIME(6))
READS SQL DATA
SQL SECURITY INVOKER
BEGIN
    IF p_desde IS NULL OR p_hasta IS NULL OR p_desde >= p_hasta THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El período de consulta no es válido.';
    END IF;

    SELECT resultado AS etiqueta, COUNT(*) AS cantidad
    FROM intentos_acceso
    WHERE tipo = 'login' AND fecha >= p_desde AND fecha < p_hasta
    GROUP BY resultado
    ORDER BY resultado;
END$$

DELIMITER ;
