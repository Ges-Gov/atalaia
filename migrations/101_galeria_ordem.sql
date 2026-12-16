-- =====================================================================
-- 101_galeria_ordem — CORE. Idempotente.
-- =====================================================================
-- Galeria (16/12/2026): a ordem dos álbuns e das fotografias passa a ser única (1, 2, 3…).
-- Os álbuns automáticos (eventos e pontos de interesse) nasciam com ordem 0 e empatavam; no
-- backoffice o empate desempatava pelo mais antigo e no site pelo mais recente, por isso a
-- página inicial e a Galeria não mostravam a ordem que a Junta via no backoffice.
-- Renumera pela ordem que o backoffice mostra (ordem, id): nada muda de lugar para quem lá está.
-- Não apaga nada.
-- =====================================================================

UPDATE galeria_albuns a
JOIN (SELECT id, ROW_NUMBER() OVER (ORDER BY ordem ASC, id ASC) AS n FROM galeria_albuns) t ON t.id = a.id
SET a.ordem = t.n;

UPDATE galeria_imagens gi
JOIN (SELECT id, ROW_NUMBER() OVER (PARTITION BY album_id ORDER BY ordem ASC, id ASC) AS n FROM galeria_imagens) t ON t.id = gi.id
SET gi.ordem = t.n;
