# CLAUDE.md — Atalaia e Alto Estanqueiro-Jardia

> **Lê primeiro o `c:\laragon\www\CLAUDE.md`** (há uma cópia neste repositório em `CLAUDE_GERAL.md`).
> Este ficheiro tem só o que é **específico desta freguesia**.

## Identidade

| | |
|---|---|
| **Freguesia** | União das Freguesias de Atalaia e Alto Estanqueiro-Jardia |
| **Concelho** | Montijo |
| **Distrito** | Setúbal |
| **BD local** | `atalaia` |
| **Site oficial (fonte)** | juf.aaej.pt (o antigo jfaaej.pt já não tem conteúdo) |
| **Prefixo de denúncias/pedidos** | `AAEJ-` (a sigla que a própria Junta usa) |
| **Cor principal** | `#312783` (azul-violeta — Manual de Normas Gráficas da Junta, dez. 2025) |
| **Cor secundária** | `#F9B233` (amarelo do mesmo manual) |
| **Iniciais do logótipo** | AAEJ |
| **Logótipo** | `assets/img/logo-aaej.png` (símbolo) e `uploads/heraldica/logo-aaej-oficial.png` (completo) |

## Como foi criado (30/09/2026, sessão cloud)

1. Código copiado do **`caia`** (o site mais recente) com `git archive` e **todo o conteúdo do
   Caia apagado** (fotos, documentos, uploads, deploy). Sweep: "Caia, São Pedro e Alcáçova" →
   "Atalaia e Alto Estanqueiro-Jardia", `CSPA` → `AAEJ`, "concelho de Elvas" → "concelho do
   Montijo", "Portalegre" → "Setúbal". Textos de fallback em `freguesia.php`, `admin/freguesia.php`
   e `admin/homepage.php` reescritos com conteúdo real. `grep` final: zero ocorrências de
   Caia/Elvas/Alcáçova/CSPA.
2. BD `atalaia` = dump do Caia (esquema + migrações 001–032) + `deploy/atalaia_conteudo.sql`, que
   apaga o conteúdo do Caia e semeia o da Atalaia. **Lê esse ficheiro: tem as fontes em comentário.**
3. `assets/geo/freguesia.geojson`: relação OSM **6444914** (admin_level 8, `border_type=freguesia`,
   população 5379 — bate com os Censos 2021), 221 pontos.

## Marca

- **Não há brasão da união**: a ordenação heráldica ainda não foi publicada em Diário da República
  (confirmado na página da CM Montijo). A Junta adotou em **dezembro de 2025 um logótipo** com
  manual de normas gráficas (PDF em juf.aaej.pt › Manual Logotipo). O símbolo estiliza o Cruzeiro
  Mor. Recortado do PDF vetorial a 400 dpi, bordas verificadas (alfa 0).
- Cores do manual: `#312783` (principal) e `#F9B233` (secundária). O manual tem mais cores
  (`#BE1622`, `#1D71B8`, `#006633`, `#008D36`, `#F39200`, `#7993CB`, `#00A659`) — não usadas.
- **Heráldica**: imagem principal = logótipo oficial; elementos = brasões e bandeiras das antigas
  freguesias (texto oficial da CM Montijo, "Descrição Heráldica"). A página de Heráldica só mostra
  ícones nos elementos (não imagens) — as imagens das bandeiras antigas existem na CM Montijo
  (`Atalaia_1_2500_2500.png`, `Estanqueiro_1_2500_2500.png`, 199×237) mas não foram usadas.
- ⚠️ **heraldicacivica.pt está comprometido**: em 30/09/2026 devolvia uma página de casinos online.
  Não usar como fonte nem como link — e **o site do Caia tem esse link** em
  `heraldica_pagina.fonte_url` (a corrigir lá).

## Conteúdo — fontes

- **Executivo (3/3, com foto)** e **Assembleia (9/9, 8 com foto)**: juf.aaej.pt › Órgãos, mandato
  2025–2029 (CHEGA preside à Junta e à Assembleia). Nomes completos do executivo: mun-montijo.pt.
  Inga Oliveira (MVC) não tem foto na fonte (só um marcador branco).
- **Mensagem do presidente**: texto real de juf.aaej.pt, ligada (`mostrar_mensagem_presidente=1`).
- **História**: juf.aaej.pt (Igreja e Cruzeiros) + CM Montijo (resenhas da Atalaia e do Alto
  Estanqueiro-Jardia). Datas da cronologia todas das duas fontes.
- **Pontos de interesse (8)**: Igreja de N.ª Sr.ª da Atalaia, Cruzeiro Mor, Cruzeiro de Alcochete,
  Cruzeiro das Esmolas, Museu Agrícola da Atalaia, Flor da Liberdade (homenagem à
  floricultura, Tony Cassanelli, inaugurada a 25/04/2024), Monumento a Álvaro Tavares Mora e Cruzeiro de Granito (estes dois da "Rota da Atalaia" e da
  "Arte Pública" da CM Montijo). Coordenadas: nós OSM dentro do polígono (o Cruzeiro de Granito
  não tem nó — sem coordenadas). Fotos: Wikimedia Commons (CC BY-SA — "Igreja da Nossa Senhora
  da Atalaia.jpg", "EUROPA - PORTUGAL - SETUBAL - MONTIJO - ATALAIA 01.jpg", "Cruzeiro da Atalaia
  - Portugal (50929638332).jpg", autor Vitor Oliveira) e CM Montijo (restantes, incl. 7 fotos
  extra nos álbuns da galeria). Cruzeiro das Esmolas: foto Commons com a placa «Cruzeiro da
  Estrada ou das Esmolas»; Cruzeiro de Alcochete: o terceiro cruzeiro da categoria Commons dos três
  cruzeiros (por eliminação — sem GPS na foto). Flor da Liberdade: foto da inauguração, Diário do
  Distrito. **Todos os 8 pontos têm foto.**
  ⚠️ **A Fonte da Senhora fica no concelho de Alcochete** (nota da própria CM Montijo) — não
  incluída. As "Chaminés" da Rota da Atalaia ficam na estrada velha para o Montijo — freguesia não
  confirmada, não incluídas.
- **Associações (8)**: as 6 da lista oficial + Centro Social e Paroquial de N.ª Sr.ª da Atalaia
  (IPSS, Escadaria do Adro da Igreja) + Cáritas Paroquial. Coordenadas: SRA = nó OSM; Rancho,
  Águias Negras, Jardiense e Academia = ponto da rua (aproximado). Imagens: SRA, Academia,
  Jardiense (Facebook) e Águias Negras (imagem oficial do 62.º aniversário, da notícia da Junta).
- **Comércio local (16)**: o site oficial não tem lista. Nós OSM dentro do polígono (confirmados
  pelo Nominatim) + restaurantes de pesquisa web com código postal da freguesia e rua
  geocodificada (O Carlos, O Tacho d'Mãe, Sinfonia dos Sabores, O Pardal — coordenadas da rua).
  Sem coordenadas: Sabores do Mar, Apeadeiro Café. Imagens: O Ninho, Adega do Mocho, O Carlos,
  O Tacho d'Mãe.
- **Notícias (7)**: juf.aaej.pt, 2026, texto integral. Todas com imagem; a de "Montijo, 41 anos
  de cidade" usa o cartaz oficial da CM Montijo das comemorações. Datas pelo texto; a da "Ajuda solidária a
  Alcácer do Sal" é aproximada (recolha até 10/02/2026).
- **Documentos**: nenhum — o site oficial não publica documentos.
- **Contactos úteis**: sede, dependência, posto CTT (na sede) e 4 escolas (nós OSM).

## Por fazer / por confirmar

- Documentos oficiais (orçamento, atas) — pedir à Junta.
- Eventos (Festas de N.ª Sr.ª da Atalaia, agosto; Festas do Alto Estanqueiro) — o "Programa de
  Festas" do site oficial é um iframe; não preenchido.
- Fotos: 12 comércios e 4 associações sem imagem.
- Sem deploy — site só local.

## Deploy

Pacote de primeira instalação em `deploy/` (30/09/2026): `atalaia_deploy.zip` (site completo,
sem credenciais nem `debug-config.php`), `atalaia_migracoes.sql` (BD completa para uma BD vazia) e
`LEIA-ME.md` com os passos. Testado a partir do próprio ZIP numa pasta e BD limpas (34 páginas e
ficheiros, 0 falhas). Ainda **sem deploy feito** — site só local.

## Produção (instalado a 01/10/2026)

## ⚠️ Desde 15/10/2026 o site de produção está no SERVIDOR DA JUNTA

| | |
|---|---|
| **Endereço** | https://new.aaej.pt (provisório; o informático vai mudar o nome da pasta para `juf.aaej.pt` quando a Junta aprovar) |
| **Servidor** | alojamento cPanel da Junta, `185.12.116.247` (`cpanel903.dnscpanel.com`, DNS gerida pela Flesk). O email da Junta (`geral@juf.aaej.pt`) está no mesmo servidor. |
| **Acesso** | só FTP: `gesgov@juf.aaej.pt` em `ftp.jfaaej.pt:21` (conta recriada pelo informático a 27/10/2026; antes era `gesgov@new.aaej.pt`), FTP explícito sobre TLS. O certificado não é para esse nome, por isso tem de se aceitar. A password fica com o utilizador e não é guardada aqui. |
| **PHP / BD** | PHP 8.4 (ea-php84), MariaDB 10.6. BD `jfatalai_atalaia`, utilizador `jfatalai_GesGov`. Porta 3306 fechada ao exterior. |
| **Atualizar** | **O `pull_sites2.sh` não chega lá.** Fazer push para `Ges-Gov/atalaia` e depois enviar por FTP só os ficheiros alterados desde o último envio (`git diff --name-only <último>..HEAD`; último enviado: `47d6390`, a 16/12/2026 — «Usar foto existente» com miniaturas de 360 px na janela em vez dos originais (admin/imagens_existentes.php com ?mini=, admin/assets/escolher-imagem.js, admin/includes/header.php ?v=20261216b; sem migrações; tamanhos confirmados; login 200, imagens_existentes.php 302 para o login, JS novo no ar); antes `a212a02`, a 16/12/2026 — procedimentos concursais: categoria só quando é diferente da carreira e «Candidaturas a partir de»/«até» quando falta uma das datas (procedimentos-concursais.php e admin/procedimentos-concursais.php; sem migrações; tamanhos confirmados; página 200 sem erros, admin 302 para o login); antes `c0be05e`, a 16/12/2026 — galeria: ordem do site igual à do backoffice (migração 101 enviada e corrida ANTES do código com `atalaia_ftp_ficheiros.py --migrar`, script temporário apagado — 404), envio a largar com progresso, ocultar fotografias, painel «Na página inicial» e «Usar foto existente» nos campos de imagem (11 ficheiros, 6 novos: admin/assets/escolher-imagem.css|.js, galeria-album.js, ordenar-grelha.js, admin/imagens_existentes.php e a 101; tamanhos confirmados; página inicial e galeria 200, admin/galeria-album.php e imagens_existentes.php 302 para o login); antes `f511f08`, a 16/12/2026 — Sistema › Tabelas (tipos dos documentos da Freguesia e da Assembleia e categorias, assuntos, ações, entidades e etiquetas das ocorrências geridos pela Junta; ocorrencias_config.php só para a GesGov) e atalhos «Documentos da Freguesia» e «Documentos da Assembleia» (migrações 099 e 100 enviadas e corridas ANTES do código com `atalaia_ftp_ficheiros.py --migrar`, script temporário apagado — 404; 14 ficheiros, 2 novos: admin/tabelas.php, includes/documentos_tipos.php; tamanhos confirmados; página inicial com os dois atalhos novos e ?v=20261216t, documentos da Freguesia e da Assembleia e login 200 sem erros, admin/tabelas.php 302 para o login); antes `9be8411`, a 16/12/2026 — pedidos de proteção de dados no backoffice (admin/pedidos-rgpd.php novo, aviso por email à Junta e ao EPD), marcações pelo horário de atendimento com feriados e assuntos editáveis (includes/marcacoes_agenda.php novo), contacto do EPD e interruptores do Canal de Denúncias/Transparência nas Configurações gerais, horarioJunta() com «09:00h» (10 ficheiros: admin/configuracoes.php, admin/includes/menu.php, admin/marcacoes.php, admin/pedidos-rgpd.php, includes/header.php, includes/hoje.php, includes/marcacoes_agenda.php, marcacoes.php, politica-privacidade.php, protecao-dados.php; sem migrações; tamanhos confirmados; 6 páginas públicas 200 sem erros, as duas do backoffice 302 para o login); antes `5c95bee`, a 16/12/2026 — menu do backoffice pela ordem do site (A Freguesia, Junta Virtual, Assembleia; Mensagens de contacto junto de Contactos; as Candidaturas (comércio) ficam a seguir à Economia Local) (admin/includes/menu.php por FTP, tamanho confirmado; login 200, dashboard 302 para o login); antes `07dd0e0`, a 15/12/2026 — botões do cabeçalho iguais no telemóvel (círculos de 40 px) e sino das notificações redondo no computador (assets/css/style.css, includes/header.php por FTP, tamanhos confirmados; ?v=20261215b no ar, página inicial 200); antes `d1be18f`, a 15/12/2026 — clique nos eventos do calendário mostra-os no painel e Documentos da Assembleia iguais aos da freguesia (eventos.php, assembleia-documentos.php, freguesia-documentos.php por FTP, tamanhos confirmados; eventos e documentos 200 sem erros, pastas por ano da Assembleia a funcionar; a ferramenta passou a ligar a cpanel903.dnscpanel.com com o TLS verificado); antes `91eaa0e`, a 15/12/2026 — página da ocorrência simplificada (barra de estado + 4 cartões; admin/ver_pedido.php por FTP, tamanho confirmado, a página responde 302 para o login); antes `e3a4600`, a 15/12/2026 — slides do topo com «Slide temporário» e «Mostrar até» (migração 098 enviada e corrida ANTES do código com `atalaia_ftp_ficheiros.py --migrar`, script temporário apagado — 404; 7 ficheiros: admin/slides.php, adicionar_slide.php, editar_slide.php, admin/includes/slides_ordem.php, includes/separadores.php, includes/footer.php, index.php; tamanhos confirmados; página inicial e notícias 200 sem erros, admin/slides.php 302 para o login); antes `6d0a126`, a 14/12/2026 — menu: Recursos Humanos (Mapa de Pessoal, Procedimentos Concursais) passa da Junta Virtual para A Freguesia (includes/header.php por FTP, tamanho confirmado; no ar confirmado); antes `c20f040`, a 14/12/2026 — auditoria dos créditos: includes/creditos.php (título também nas ligações do Commons com «File%3A») por FTP, tamanho confirmado; crédito completo da foto da Memória #20 (memoria/santuario-azulejos.jpg, Pedro S Bello, CC BY-SA 4.0, ficheiro EUROPA - PORTUGAL - SETUBAL - MONTIJO - ATALAIA 04) inserido em creditos_imagens por script temporário (apagado — 404); antes `5fbd6bc`, a 14/12/2026 — reclamação da 79 Pixels (fotos de Vitor Oliveira): creditos.php e includes/creditos.php (título, ligação para a licença e alterações das imagens CC) por FTP, tamanhos confirmados; a foto dele (freguesia_memoria #11, memoria/atalaia-rua.jpg) retirada por script temporário com o deploy/retirar_fotos_autor.php adaptado (simulação e depois aplicação; cópia da linha guardada fora do servidor; script apagado — 404; foto 404). O deploy/ não vai. O includes/texto_rico.php de 66cd7a2 já lá estava igual (enviado a 11/12, não apontado); antes `c4b9587`, a 09/12/2026 — SEGURANÇA: includes/seguranca.php com ipCliente() que usa o X-Real-IP quando o pedido chega do próprio servidor (para os limites contarem o IP real); tamanho confirmado, página inicial e login 200; antes `7bf679b`, a 09/12/2026 — SEGURANÇA: anexos dos cidadãos privados (Cartão de Cidadão, requerimentos, fotografias das ocorrências e anexos das denúncias com nome aleatório, verificados pelo conteúdo e só abertos pelo backoffice: admin/ficheiro_requerimento|pedido|denuncia.php e denuncias-admin/ficheiro.php; assets/docs/requerimentos/.htaccess e uploads/denuncias/.htaccess novos e regra «^pedido_» no assets/.htaccess), limite de tentativas nos 4 logins e limites por IP nos formulários públicos (includes/seguranca.php; tabela seguranca_limites criada sozinha, sem migração) — 30 ficheiros, tamanhos confirmados; 15 páginas públicas 200; pastas e pedido_* dão 403; os scripts novos dão 302 para o login; login errado responde normalmente. O nginx do alojamento devolve o seu próprio 429 a rajadas de pedidos seguidos (não é do site); antes `ceb72b5`, a 09/12/2026 — SEGURANÇA: assets/.htaccess, uploads/.htaccess e cache/.htaccess (novos) com FilesMatch php/phtml/phar/pht -> Require all denied, porque a Atalaia não passa pelo nginx do nosso servidor (confirmado: .php nessas pastas dá 403; site, CSS, login e imagens 200); antes `16bba6a`, a 09/12/2026 — SEGURANÇA: cron/newsletter_enviar_mensal.php só pela linha de comandos (web 404); antes `531c90e`, a 09/12/2026 — SEGURANÇA: admin/configuracoes.php gravava as configurações e o logótipo SEM LOGIN (logótipo .php = execução de código); agora auth.php antes do formulário e logótipo verificado pelo conteúdo (sem login dá 302 para o login, confirmado); antes `8e989ac`, a 09/12/2026 — pontos de interesse: imagem principal pelo conteúdo (antes aceitava .php); antes, a 09/12/2026, verificação por FTP só de leitura: nenhum .php/.htaccess em assets/, uploads/ e cache/ (448 ficheiros) e todos os .php do servidor estão no git (fora vendor/dompdf), além dos 3 de configuração; antes `867c506`, a 09/12/2026 — imagens do backoffice reconhecidas pelo conteúdo (o «.jfif» do Facebook grava-se como .jpg; HEIC e ficheiros que não são imagem dão aviso no topo) em notícias, eventos, associações, Economia Local e galeria da Freguesia (10 ficheiros de admin/ + includes/imagem_upload.php novo; sem migrações; tamanhos confirmados; login 200, adicionar_noticia.php 302 para o login, sem erros); antes `1cf46a8`, a 09/12/2026 — eventos de dia inteiro sem «00:00» nas listas (eventos.php, evento.php; sem migrações; tamanhos confirmados; eventos.php e evento.php?id=4 200 sem erros); antes `ec5a5ba`, a 03/12/2026 — página inicial: imagem do destaque das notícias à medida e arredondada (no telemóvel a fotografia larga enche o topo do cartão) e ano das datas dos eventos numa linha própria (index.php, style.css, header.php; tamanhos confirmados; página inicial 200 sem erros, ?v=20261203); antes `2c81817`, a 02/12/2026 — inscrições dos eventos com procura própria (admin/evento_inscricoes.php; tamanho confirmado, login 200); antes `619afb7`, a 02/12/2026 — eventos: formulário do backoffice arrumado como o da Intranet (secções, etiquetas, descrição com formatação, «Abrem em»), inscrições com «vista», notas internas e lista em PDF (migração 096 corrida ANTES do código com `atalaia_ftp_ficheiros.py --migrar`, script temporário apagado — 404; 13 ficheiros + 096, 2 novos; tamanhos confirmados; página inicial, eventos, mapa, login, evento.php?id=4 200 sem erros, .ics 200 text/calendar); antes `fc405a3`, a 02/12/2026 — mapas das Ocorrências com versões fixas da Leaflet (1.9.4) e do markercluster (1.5.3), que voltam a mostrar os pins (admin/pedidos.php, ocorrencias-mapa.php; sem migrações; tamanhos confirmados; ocorrencias-mapa.php 200 sem erros e com as versões fixas no HTML; a palavra-passe do FTP fica em ~/.gesgov/atalaia_ftp.txt, lida por _ferramentas/atalaia_ftp_ficheiros.py); antes `d8da049`, a 30/11/2026 — telemóvel 320–360 px (palavras e emails compridos partem, «Obrigatório» do mapa das Ocorrências e cartões das Competências cabem no ecrã, listas «Título|Descrição» com o título a negrito) e acessibilidade (texto do topo deixava de ficar tapado no telemóvel; índice «Nesta página» na Freguesia e na História) — 5 ficheiros (freguesia.php, historia.php, assembleia-competencias.php, includes/footer.php, includes/indice.php novo), sem migrações; tamanhos confirmados; 7 páginas 200 sem erros; sem transbordo horizontal a 320 e 360 px; antes `e968546`, a 20/11/2026 — documentos: o mesmo formulário e a mesma lista na Freguesia e na Assembleia, palavras-chave nas duas (migração 095 corrida ANTES do código, por script temporário já apagado — 404; 7 ficheiros, tamanhos confirmados; freguesia-documentos.php com pesquisa, assembleia-documentos.php e login 200 sem erros); antes `618d1c9`, a 20/11/2026 — Assembleia: pontos da ordem de trabalhos, resultados, convocatória/edital em PDF e pontos no site (7 ficheiros + migração 094 corrida por script temporário, já apagado — 404; tamanhos confirmados; assembleia-sessoes.php e login 200 sem erros); antes `23afdf4`, a 20/11/2026 — ocorrências: percurso (encaminhar, registar o que foi feito com fotografias, quem fez cada passo) e «Assistente operacional»; quadro dos perfis em Utilizadores (8 ficheiros + migração 093 corrida por script temporário, já apagado — 404; o .gitignore não vai; tamanhos confirmados; login 200 sem erros); antes `895a041`, a 20/11/2026 — permissões do backoffice verificadas no servidor (admin/includes/auth.php: cada página só abre a quem a tem no menu; operador só as suas ocorrências em ver_pedido/arquivar_pedido/pedidos; login sem redirecionamento para fora; comercio-candidaturas.php e comercio_candidatura_imagem.php seguem a Economia Local; 5 ficheiros, tamanhos confirmados, login 200 sem erros); antes `488b830`, a 20/11/2026 — backoffice: Requerimentos e Votações fora do menu e do painel (interruptores tema_config balcao_virtual_ativo / assembleia_votacoes_ativo, por omissão 0), páginas a ocupar a largura toda e botões com o texto ao centro (10 ficheiros de admin/; tamanhos confirmados; login 200 sem erros; admin.css ?v=20261120d, banner-editor.css ?v=20261120e); antes `cb3d206`, a 20/11/2026 — barra do topo mais baixa nos portáteis (style.css, header.php; ?v=20261120c no site); antes `90fb933`, a 20/11/2026 — menu compacto até 1180 px (style.css, tema-escuro.css, app.js, header.php, footer.php; ?v=20261120b no site); antes `62bba89`, a 20/11/2026 — rodapé: emails longos dentro do cartão «Contactos» (style.css, footer.php, header.php; tamanhos confirmados; ?v=20261120a no site); antes `d098374`, a 20/11/2026 — relatório da avaliação automática (assets/acessibilidade/relatorio-automatico.html; tamanho confirmado, 200 no site); antes `85abb39`, a 19/11/2026 — acessibilidade, 5.ª ronda, checklist «Conteúdo» do Selo e declaração no formato do gerador da AMA (40 ficheiros + migrações 091 e 092 corridas por script temporário, já apagado; o CLAUDE.md não vai; tamanhos confirmados; style.css e app.js ?v=20261119c na página inicial, glossário e folhas de evidências 200, comercio.php com um só <main>, 25 páginas sem erros; a declaração diz «avaliação em curso» até haver avaliação registada); antes `2f3f2c5`, a 19/11/2026 — acessibilidade, 4.ª ronda e vidro translúcido outra vez (26 ficheiros; faq.php e requerimentos.php já iguais; sem migrações; tamanhos confirmados; style.css e app.js ?v=20261119a confirmados na página inicial, 19 páginas sem erros); antes `3576fff`, a 19/11/2026 — acessibilidade: declaração no modelo da AMA, api/acessibilidade.php, correções do AccessMonitor e formulários do nível Prata (53 ficheiros + migração 090 corrida por script temporário, já apagado; tamanhos confirmados, 21 páginas sem erros); antes `5ddbcad`, a 13/11/2026 — galeria/eventos/pontos com miniaturas (800 px nas grelhas, 2000 px na janela grande) em vez dos originais (galeria.php, evento.php, ponto.php, index.php; tamanhos confirmados); antes `0fd49d1`, a 13/11/2026 — notícias: qualquer imagem do destaque inteira ao lado (todas as abas) e a abrir em grande (index.php, style.css, header.php; tamanhos confirmados); antes `e2d2f22`, a 13/11/2026 — notícias da página inicial com o cartaz inteiro ao lado no destaque, CSS arrumado, tema-escuro.css só para quem usa o modo escuro e cookie jf-tema na política de cookies (index.php, style.css, header.php, politica-cookies.php; tamanhos confirmados); antes `4cafa29`, a 13/11/2026 — página inicial: «Evento da Semana» com vidro (index.php, style.css, header.php; md5 confirmado); antes `ac6fd3d`, a 13/11/2026 — Eventos: «Próximo evento» com vidro sobre o cartaz (eventos.php; md5 confirmado); antes `433ebe9`, a 13/11/2026 — revisão visual: botões do topo das páginas interiores, Executivo, calendário de Eventos, formulário de Ocorrências, backoffice no telemóvel (tabelas em cartões) e títulos do backoffice (style.css, eventos.php, admin-ui.css/js, admin/freguesia|historia|homepage_destaque.php, os dois header.php; md5 confirmado); antes `c2d2a5c`, a 12/11/2026 — botões do topo «ideia 3» (pílula branca + ligação sublinhada; style.css, index.php, header.php; md5 confirmado); antes `d266a90`, a 12/11/2026 — caixa da dependência da Rua dos Russos no rodapé (includes/footer.php, só neste site; tema_config rodape_contacto_extra=46 e _titulo, por script); dados por script: dependência com 963 959 661 e geral@, Posto CTT também na dependência (id 52, 9h00–12h30). horário da dependência = o da sede (confirmado pelo presidente, posto por script em contactos_uteis id 46) (md5 confirmado); antes `100c66c`, a 12/11/2026 — «Um fim de semana» só com alojamento + restaurante na Economia Local + 3 pontos (aqui não aparece: não há alojamento e a Economia Local está em candidaturas), vitrine dos pontos só com fotografia, legenda da galeria sem nomes do Facebook, nota no backoffice (index.php, admin/homepage.php, style.css, header.php; md5 confirmado); antes `7025c64`, a 11/11/2026 — associações com logótipos inteiros e exemplo do código de denúncia com o prefixo do site (associacoes.php, acompanhar-denuncia.php; md5 confirmado); antes `20ae804`, a 11/11/2026 — janela de 7 pontinhos no quadro rotativo dos pontos e só fotos >= 900 px no quadro grande (index.php, app.js, style.css, header.php, footer.php; md5 confirmado); antes `db37ce2`, a 11/11/2026 — documentos: as pastas por ano passam a depender de tema_config documentos_pastas (aqui ligado a 1 por script ANTES do FTP; nos outros sites fica desligado, a pedido do Pedro Prates; md5 confirmado); antes `1d59d92`, a 09/11/2026 — recuperação pede o email de envio + botão centrado; antes `9d90267`, a 09/11/2026 — aviso da recuperação sem os emails; antes `451ef3a`, a 09/11/2026 — «Esqueci-me da palavra-passe» no login (admin/login.php, admin/includes/recuperar_acesso.php; md5 confirmado); antes `6f662ce`, a 09/11/2026 — api/publicar_noticia.php com os outros tipos (evento, documento, documento_assembleia; md5 bb15df5c confirmado no servidor por FTP); antes `a199c8d`, a 09/11/2026 — api/publicar_noticia.php (a Intranet publica notícias com chave; sem chave dá 401); antes `38c0706`, a 09/11/2026 — contador de visitas (includes/visitas.php + seo.php) e api/noticias.php v2 (documentos e visitas); migração 089 corrida; antes `be3e5f0`, a 09/11/2026 — api/noticias.php (CORE, para o Acompanhamento das Juntas da Intranet; pasta api/ nova; o endereço certo é juf.aaej.pt, não new.aaej.pt); antes `58bc38f`, a 06/11/2026 — Heráldica: brasões da Atalaia e do Alto Estanqueiro-Jardia e as duas bandeiras (uploads/heraldica/bandeira-atalaia.jpg e bandeira-alto-estanqueiro-jardia.jpg, enviadas pelo presidente) nos 4 cartões; descrições das bandeiras curtas («Azul/Vermelha, com o brasão da freguesia ao centro.») (imagens em uploads/heraldica/, Wikimedia Commons, Sérgio Horta, CC BY-SA 3.0, com crédito em creditos_imagens; o logótipo e o favicon não mudaram); antes `6278167`, a 06/11/2026 — página das candidaturas simplificada; antes `845ee05`, a 06/11/2026 — Economia Local em modo de candidaturas (só na Atalaia; migração 088 corrida; tema_config comercio_candidaturas=1 ligado por script; os 16 estabelecimentos ficam na BD mas escondidos em todo o site); antes `f219926`, a 06/11/2026 — sem emojis no site (marcacoes.php, heraldica.php, admin/marcacoes.php, pontos.php, assets/css/style.css); antes `eb3290b`, a 06/11/2026 — «Limpar conversa» só para a GesGov (admin/ver_pedido.php, admin/limpar_chat_pedido.php); «Arquivar»/«Eliminar» seguro levados a todos os sites — estes ficheiros voltam a ser iguais ao CORE; antes `bb15e57`, a 06/11/2026 — «Marcações e requisições» no menu Junta Virtual (includes/header.php, todos os sites); antes `0dd8cb5`, a 06/11/2026 — «Arquivar» nas ocorrências e «Eliminar» seguro com aviso (admin/pedidos.php, arquivar_pedido.php, eliminar_pedido.php); antes `e8e34ab`, a 06/11/2026 — editor também no «Responder» das Sugestões/Mensagens de contacto (admin/includes/responder.php); antes `bbf61e8`, a 06/11/2026 — aviso à Junta «Nova ocorrência» (ligação ao backoffice, mapa, responder ao freguês; testado: chegou a geral@juf.aaej.pt) e editor com formatação nas respostas às ocorrências (includes/texto_rico.php), levados no mesmo dia aos outros 31 sites — estes ficheiros voltam a ser iguais ao CORE; antes `461175e`, a 06/11/2026 — mail_helper.php: Sender fixado depois do setFrom; antes `1401c72`, a 06/11/2026 — mail_helper.php com envio pelo /usr/sbin/sendmail direto (teste enviado: true, de geral@juf.aaej.pt); antes `6872724`, a 06/11/2026 — mail_helper.php e responder.php: «Responder» em nome da Junta só quando o SPF autoriza e o remetente técnico do servidor alinha (aqui o sendmail_path não tem «-f», por isso continua geral@juf.aaej.pt — confirmado por script); antes `87c14c4`, a 05/11/2026 — email do site pelo servidor local do alojamento (o cPanel da Junta BLOQUEIA SMTP para fora: mail.gesgov.pt:465/587 e Gmail recusados; 127.0.0.1:25/465/587 abertos) e «Responder» em nome de geral@juf.aaej.pt com cópia oculta; data de 1985 da freguesia de Atalaia acrescentada à linha do tempo da História (BD); antes `2613276`, a 05/11/2026 — documentos em pastas por ano e resposta às sugestões/mensagens no backoffice (migração 087 corrida); antes `124c4f8`, a 05/11/2026 — composição sem linha/textos da maioria e cartões das competências editáveis (só neste site); dados por script: cartão 5 «Património» em textos_site e PCP-PEV retirado de assembleia_eleicao_listas (linha antiga: id 10, eleicao_id 2, CDU — Coligação Democrática Unitária, 6.34 %, 0 mandatos, #C62828, ordem 5); antes `268df22`, créditos sem miniaturas; antes `6b8b2d1`, fundos dos separadores por omissão; antes `fb00301`, página «Créditos das imagens» com a migração 086; antes `f749d5c`, campos extra dos eventos, com a migração 085 corrida pelo executor temporário; o `deploy/atalho_editais_20261102.json` não foi, porque os dados já tinham ido por SQL; antes `50e1711`). **Nunca enviar a `.htaccess` da raiz**, porque a deles tem diretivas do cPanel. Migrações: script temporário que dá sessão de admin e faz `require migrations/run.php`, chamado uma vez e apagado logo a seguir. |
| **Cuidados** | O alojamento limita pedidos seguidos (erro 429 e bloqueio temporário do IP no FTP): espaçar os pedidos. Antes de substituir ficheiros, confirmar que ninguém os alterou lá. |
| **Credenciais nossas lá** | `mail_config.php` (conta `newsletter@gesgov.pt`) e o hash do `admin` oculto, comum ao portefólio. Proposto: SMTP próprio e password única do `admin` no Atalaia. Chave Gemini própria do site, posta pelo utilizador. |
| **Cron** | A pedir ao informático, no cPanel → Cron Jobs: diário às 8h, `/usr/local/bin/php /home/jfatalai/<pasta final>/cron/newsletter_enviar_mensal.php` |

A cópia `atalaia.185.205.244.198.nip.io` no nosso VPS (abaixo) ficou **desatualizada e não deve ser usada**: o
backoffice real é `new.aaej.pt/admin`. Em 15/10/2026 o código foi também atualizado para o modelo antigo atual
(ciborro `81efc4f`), porque vinha do Caia, de antes de várias correções. O commit é `8c062bb`, com a migração 033.

### Instalação anterior no nosso VPS (já não é a produção)

| | |
|---|---|
| **Endereço** | https://atalaia.185.205.244.198.nip.io (**provisório** — `nip.io` até haver domínio próprio) |
| **Servidor** | VPS `185.205.244.198`, FastPanel. Dono `atalaia_185__usr`, pasta `/var/www/atalaia_185__usr/data/www/atalaia.185.205.244.198.nip.io` — clone git (`git@github.com:Ges-Gov/atalaia.git`, ramo `main`) |
| **BD produção** | `atalaia_185_` (utilizador `atalaia_185_`) |
| **SSL** | Let's Encrypt só para o domínio principal (sem `www.`) |
| **Credenciais** (só no servidor) | `includes/db_config.php`; `includes/mail_config.php` e `includes/ia_config.php` copiados do `jf-granho.pt` (conta `newsletter@gesgov.pt` e chave Gemini partilhadas) |
| **Cron** | `0 8 * * *` no crontab de `atalaia_185__usr` → `cron/newsletter_enviar_mensal.php` (log em `cron/newsletter.log`) |

- **Atualizar:** `git -c safe.directory=$PWD pull --ff-only origin main` na pasta do site.
- `deploy/*.zip` apagado no servidor (o nginx servia-o diretamente); o `.sql` dá 403.
- **Newsletter automática desligada de propósito** e `configuracoes_site.dominio` vazio: os links e
  imagens dos emails ficariam presos ao `nip.io`. Quando houver domínio definitivo: alias + SSL no
  FastPanel, `UPDATE configuracoes_site SET dominio='https://…'` e ligar a newsletter no backoffice.
- Por fazer: mudar a password do `admin` (herdada dos outros sites).

## Modelo novo (26/10/2026) — à espera do FTP

- Código passado para o modelo novo (o do Sousel) no ramo `redesign`/`main`; conteúdo em `deploy/atalaia_redesign.json`
  (gerado por `gera_atal_redesign.py` no scratchpad da sessão). **Só acrescenta**: a Junta publica notícias no backoffice (32 em
  26/10, contra 7 na BD local) — o carregador não toca em notícias, eventos, pontos, associações nem comércio; as atualizações de
  pessoas usam `so_se_existir`.
- Corrige o que a Junta reportou: fotos repetidas no carrossel das fichas (`fotosSemRepetidas()` em `includes/galeria.php`),
  formulário de requerimentos em duas colunas apertadas no telemóvel, e a mensagem do Presidente (aparece no Executivo e na página inicial).
- Resultados de 2025 (MAI `organId=6`, territoryId 2563): CH 3 · PS 2 · MVC 2 · PPD/PSD.IL 2 · CDU 0. As listas oficiais
  (edital) não foram encontradas online — os membros batem com as notícias da tomada de posse e dos pelouros.
- ⚠️ Envio: a conta FTP `gesgov@new.aaej.pt` dá «421 Home directory not available» desde que a pasta passou a `juf.aaej.pt`
  — o informático tem de a apontar para a pasta nova. Depois: ficheiros alterados desde `5362908` (nunca a `.htaccess` da raiz),
  migrações e carregador por script temporário (o servidor não tem SSH).

## Modelo novo — ENVIADO a 27/10/2026

- Cópia da BD antes do envio (feita por script temporário, que devolve o SQL sem o gravar no servidor):
  `atal_bd_antes_20261027.sql` no scratchpad da sessão. Foi testada a reposição: 82 tabelas e 32 notícias.
- Ordem do envio:
  1. As 16 migrações primeiro, com o executor temporário. O código antigo funciona com as tabelas novas.
  2. Depois os 219 ficheiros do código, nunca a `.htaccess` da raiz.
  3. Por fim `deploy/atalaia_redesign.json`, com o carregador temporário (simular → real).
  4. Os scripts temporários e o JSON foram apagados logo a seguir.
- `freguesia.php` e `admin/freguesia.php` apareciam como «mexidos no servidor». Só diferiam nas terminações de linha (CRLF), por isso foram substituídos.
- Inventário antes e depois (`atal_inventario_antes/depois_20261027.json`): 32 notícias com os mesmos títulos, 1 evento, 6 pontos, as mesmas associações e o mesmo comércio.
- Ferramenta: `atalaia_fase.py backup|migracoes|conteudo` no scratchpad, com a password em FTP_PASS.

## Limite de envio de ficheiros (11/11/2026)

O alojamento (cPanel) tinha `upload_max_filesize = 2M` e `post_max_size = 8M`: nenhum documento acima de 2 MB entrava (o presidente não conseguiu enviar a prestação de contas, 8,6 MB). Acrescentado `upload_max_filesize = 64M` e `post_max_size = 64M` ao `php.ini` e ao `.user.ini` da raiz do site (por FTP, no formato do MultiPHP INI Editor do cPanel; os originais só tinham o `error_log`). Se alguém usar o MultiPHP INI Editor, confirmar que estes dois valores ficam.
