-- 29/12/2026: o cartão de destaque da agenda passa a chamar-se «Próximo evento» (antes «Evento da Semana», que
-- quase nunca era dessa semana). O texto de origem mudou no código; aqui só se retira a cópia antiga, igual à de
-- origem, se alguma Junta a tiver gravado. Um texto que a Junta tenha escrito fica como está.
DELETE FROM textos_site WHERE chave = 'inicio.agenda.destaque' AND LOWER(TRIM(valor)) = 'evento da semana';
