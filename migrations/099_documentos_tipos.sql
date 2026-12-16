-- =====================================================================
-- 099_documentos_tipos — CORE. Idempotente (só cria e acrescenta).
-- =====================================================================
-- Sistema › Tabelas (16/12/2026, ideia do Pedro Prates): os tipos dos documentos da Freguesia e da
-- Assembleia deixam de estar escritos no código e passam a ser geridos por cada Junta
-- (admin/tabelas.php). Os documentos continuam a guardar o nome do tipo na coluna `categoria`.
--
-- Começa com os tipos que o código oferecia + os que cada site já usa nos documentos, para nenhum
-- documento ficar sem tipo. A ordem inicial é a alfabética, a mesma das páginas públicas até hoje
-- (o site não muda de aspeto ao correr a migração); a Junta reordena depois em Tabelas.
-- =====================================================================

CREATE TABLE IF NOT EXISTS documentos_tipos (
    id        INT AUTO_INCREMENT PRIMARY KEY,
    area      VARCHAR(20)  NOT NULL,
    nome      VARCHAR(120) NOT NULL,
    ordem     INT NOT NULL DEFAULT 0,
    ativo     TINYINT(1) NOT NULL DEFAULT 1,
    criado_em TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_documentos_tipos (area, nome)
) ENGINE=InnoDB;

-- Tipos que o código oferecia (só numa área ainda sem tipos nenhuns)
SET @vazia := (SELECT COUNT(*) = 0 FROM documentos_tipos WHERE area = 'freguesia');
INSERT IGNORE INTO documentos_tipos (area, nome)
SELECT 'freguesia', n FROM (
    SELECT 'Atas' AS n UNION ALL SELECT 'Editais' UNION ALL SELECT 'Convocatórias' UNION ALL SELECT 'Regulamentos'
    UNION ALL SELECT 'Planos e Orçamentos' UNION ALL SELECT 'Outros Documentos'
) t WHERE @vazia = 1;

SET @vazia := (SELECT COUNT(*) = 0 FROM documentos_tipos WHERE area = 'assembleia');
INSERT IGNORE INTO documentos_tipos (area, nome)
SELECT 'assembleia', n FROM (
    SELECT 'Atas' AS n UNION ALL SELECT 'Editais' UNION ALL SELECT 'Convocatórias' UNION ALL SELECT 'Deliberações'
    UNION ALL SELECT 'Orçamentos' UNION ALL SELECT 'Relatórios' UNION ALL SELECT 'Regulamentos' UNION ALL SELECT 'Outros'
) t WHERE @vazia = 1;

-- Tipos que já existem nos documentos (o UNIQUE não deixa repetir)
INSERT IGNORE INTO documentos_tipos (area, nome)
SELECT DISTINCT 'freguesia', TRIM(categoria) FROM documentos
WHERE area = 'freguesia' AND categoria IS NOT NULL AND TRIM(categoria) <> '';

INSERT IGNORE INTO documentos_tipos (area, nome)
SELECT DISTINCT 'assembleia', TRIM(categoria) FROM assembleia_documentos
WHERE categoria IS NOT NULL AND TRIM(categoria) <> '';

-- Ordem inicial alfabética (só nos tipos ainda sem ordem)
SET @n := (SELECT COALESCE(MAX(ordem), 0) FROM documentos_tipos WHERE area = 'freguesia');
UPDATE documentos_tipos SET ordem = (@n := @n + 1) WHERE area = 'freguesia' AND ordem = 0 ORDER BY nome;

SET @n := (SELECT COALESCE(MAX(ordem), 0) FROM documentos_tipos WHERE area = 'assembleia');
UPDATE documentos_tipos SET ordem = (@n := @n + 1) WHERE area = 'assembleia' AND ordem = 0 ORDER BY nome;
