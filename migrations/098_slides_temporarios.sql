-- =====================================================================
-- 098_slides_temporarios — Slides do topo com data de fim (15/12/2026)
-- =====================================================================
-- CORE: idêntico em todos os sites. Idempotente: só acrescenta a coluna se faltar.
--
-- Um slide de época (Natal, festas, um evento) marca-se como «Slide temporário» no backoffice com o dia
-- «Mostrar até»: aparece no site até ao fim desse dia e no dia seguinte sai sozinho (fica guardado, oculto).
-- NULL = slide permanente (todos os que já existem).
-- (A 097 é a do Balcão Virtual com pagamentos, que por agora só está no gesgov-demo.)
-- =====================================================================

SET @existe := (SELECT COUNT(*) FROM information_schema.columns
                WHERE table_schema = DATABASE() AND table_name = 'slides_homepage' AND column_name = 'visivel_ate');
SET @sql := IF(@existe = 0, 'ALTER TABLE slides_homepage ADD COLUMN visivel_ate DATE NULL DEFAULT NULL', 'SELECT 1');
PREPARE st FROM @sql;
EXECUTE st;
DEALLOCATE PREPARE st;
