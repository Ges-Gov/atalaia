-- Eventos, 02/12/2026: o formulário do backoffice como o da Intranet (pedido do Filipe).
--  * eventos.inscricoes_abre: data a partir da qual as inscrições abrem (antes só havia «inscrições até»);
--  * eventos_inscricoes.visto_em / visto_por: a Junta marca as inscrições que já viu (as novas aparecem destacadas);
--  * eventos_inscricoes_comentarios: notas internas da Junta sobre cada inscrição (nunca vão para o inscrito).
SET @existe := (SELECT COUNT(*) FROM information_schema.columns
                WHERE table_schema = DATABASE() AND table_name = 'eventos' AND column_name = 'inscricoes_abre');
SET @sql := IF(@existe = 0, 'ALTER TABLE eventos ADD COLUMN inscricoes_abre DATETIME NULL DEFAULT NULL', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @existe := (SELECT COUNT(*) FROM information_schema.columns
                WHERE table_schema = DATABASE() AND table_name = 'eventos_inscricoes' AND column_name = 'visto_em');
SET @sql := IF(@existe = 0, 'ALTER TABLE eventos_inscricoes ADD COLUMN visto_em DATETIME NULL DEFAULT NULL', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @existe := (SELECT COUNT(*) FROM information_schema.columns
                WHERE table_schema = DATABASE() AND table_name = 'eventos_inscricoes' AND column_name = 'visto_por');
SET @sql := IF(@existe = 0, 'ALTER TABLE eventos_inscricoes ADD COLUMN visto_por VARCHAR(150) NULL DEFAULT NULL', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- As inscrições que já existiam contam como vistas (senão todas apareciam como novas no primeiro dia).
UPDATE eventos_inscricoes SET visto_em = criado_em WHERE visto_em IS NULL AND criado_em < NOW() - INTERVAL 1 DAY;

CREATE TABLE IF NOT EXISTS eventos_inscricoes_comentarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    inscricao_id INT NOT NULL,
    autor_nome VARCHAR(150) NULL,
    texto TEXT NOT NULL,
    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_inscricao (inscricao_id)
);
