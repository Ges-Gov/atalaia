-- =====================================================================
-- 100_atalhos_documentos — CORE. Idempotente.
-- =====================================================================
-- Página inicial (16/12/2026, pedido do Filipe): nos atalhos do topo, «Editais e Documentos» passa a
-- «Documentos da Freguesia» (abre os documentos da Freguesia) e «Executivo e Assembleia» dá lugar a
-- «Documentos da Assembleia» (abre os documentos da Assembleia).
-- Só muda os cartões que ainda têm o título de origem: um cartão que a Junta já mudou no backoffice
-- (Página Inicial › Cartões e atalhos) fica como está.
-- =====================================================================

UPDATE cartoes_site
SET titulo = 'Documentos da Freguesia', link = '/freguesia-documentos.php'
WHERE grupo = 'atalhos' AND titulo = 'Editais e Documentos';

UPDATE cartoes_site
SET titulo = 'Documentos da Assembleia', texto = 'Convocatórias, atas e deliberações',
    icone = 'bi-folder2-open', link = '/assembleia-documentos.php'
WHERE grupo = 'atalhos' AND titulo = 'Executivo e Assembleia';
