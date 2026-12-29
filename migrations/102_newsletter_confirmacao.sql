-- =====================================================================
-- 102_newsletter_confirmacao — CORE. Idempotente.
-- =====================================================================
-- Newsletter (29/12/2026): quem se inscreve no site, ou é inscrito pela Junta, só passa a receber depois
-- de confirmar por email. Quem é inscrito pela GesGov fica logo ativo.
--   pendente_desde: hora do último pedido de confirmação; NULL = não há nada por confirmar.
--   confirmado_em:  quando a pessoa confirmou (prova do consentimento, RGPD).
-- Quem já estava inscrito fica como está (as duas colunas a NULL). Não apaga nada.
-- =====================================================================

SET @falta := (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'newsletter_subscribers' AND COLUMN_NAME = 'pendente_desde');
SET @sql := IF(@falta, 'ALTER TABLE newsletter_subscribers ADD COLUMN pendente_desde DATETIME NULL DEFAULT NULL, ADD COLUMN confirmado_em DATETIME NULL DEFAULT NULL', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
