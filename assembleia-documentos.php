<?php require_once "includes/header.php"; ?>

<?php
// 15/12/2026 (Grândola): igual aos documentos da freguesia — agrupados por categoria, a mesma pesquisa (escolher na lista filtra
// logo, data-ajax-alvo) e o mesmo cartão; o ícone é amarelo (o da freguesia é vermelho). Antes: grelha paginada com botões
// «Filtrar»/«Limpar» de tamanhos diferentes e contadores no topo.
$pesquisa  = trim($_GET['pesquisa'] ?? '');
$catFiltro = trim($_GET['categoria'] ?? '');
$anoFiltro = trim($_GET['ano'] ?? '');

$where = ["ativo = 1"];
$params = [];
if ($pesquisa !== '') {
    $where[] = "(titulo LIKE ? OR descricao LIKE ? OR tags LIKE ?)";
    $params[] = "%$pesquisa%";
    $params[] = "%$pesquisa%";
    $params[] = "%$pesquisa%";
}
if ($catFiltro !== '') {
    $where[] = "categoria = ?";
    $params[] = $catFiltro;
}
if ($anoFiltro === 'sem') {
    $where[] = "(ano IS NULL OR ano = '')";
} elseif ($anoFiltro !== '') {
    $where[] = "ano = ?";
    $params[] = $anoFiltro;
}

// Pastas por ano (só com tema_config documentos_pastas = 1)
require_once __DIR__ . "/includes/documentos_pastas.php";
$pastasLigadas = temaConfig('documentos_pastas', '0') === '1';
$vistaPastas = $pastasLigadas && $pesquisa === '' && $catFiltro === '' && $anoFiltro === '';
$pastas = $vistaPastas ? $pdo->query("SELECT * FROM (SELECT NULLIF(ano, '') AS ano, COUNT(*) AS n FROM assembleia_documentos WHERE ativo = 1 GROUP BY NULLIF(ano, '')) t ORDER BY (ano IS NULL), ano DESC")->fetchAll(PDO::FETCH_ASSOC) : [];

$whereSql = implode(" AND ", $where);
$stmt = $pdo->prepare("SELECT * FROM assembleia_documentos WHERE $whereSql ORDER BY categoria ASC, destaque DESC, data_documento DESC, criado_em DESC");
$stmt->execute($params);
$documentos = $stmt->fetchAll(PDO::FETCH_ASSOC);
$totalDocumentos = count($documentos);

$grupos = [];
foreach ($documentos as $d) {
    $cat = trim($d['categoria'] ?? '');
    if ($cat === '') $cat = 'Outros';
    $grupos[$cat][] = $d;
}
// 16/12/2026: grupos pela ordem definida pela Junta em Sistema › Tabelas (antes: alfabética)
require_once __DIR__ . "/includes/documentos_tipos.php";
$grupos = ordenarGruposPorTipo($pdo, 'assembleia', $grupos);

$categoriasLista = $pdo->query("SELECT DISTINCT categoria FROM assembleia_documentos WHERE ativo = 1 AND categoria IS NOT NULL AND categoria <> '' ORDER BY categoria ASC")->fetchAll(PDO::FETCH_COLUMN);
$categoriasLista = ordenarNomesPorTipo($pdo, 'assembleia', $categoriasLista);
$anosLista = $pdo->query("SELECT DISTINCT ano FROM assembleia_documentos WHERE ativo = 1 AND ano IS NOT NULL AND ano <> '' ORDER BY ano DESC")->fetchAll(PDO::FETCH_COLUMN);
?>

<style>
.docs-page-premium{
    background:
        radial-gradient(circle at top left, rgba(36,42,50,.08), transparent 33%),
        linear-gradient(180deg,#f8fafc 0%,#ffffff 54%,#f7f4ef 100%);
    padding-bottom:70px;
}

.docs-hero-premium{
    background:
        radial-gradient(circle at right top, rgba(255,255,255,.12), transparent 33%),
        linear-gradient(135deg,#242A30,#11151B);
    color:white;
    padding:70px 0 120px;
    position:relative;
    overflow:hidden;
}

.docs-hero-premium::before{
    content:"";
    position:absolute;
    right:7%;
    bottom:-8px;
    width:240px;
    height:170px;
    background:rgba(255,255,255,.08);
    border-radius:26px 26px 0 0;
    transform:rotate(-4deg);
}

.docs-hero-premium::after{
    content:"";
    position:absolute;
    inset:auto 0 0 0;
    height:90px;
    background:linear-gradient(0deg,#f8fafc,transparent);
}

.docs-hero-inner{
    display:flex;
    align-items:center;
    gap:26px;
    position:relative;
    z-index:2;
}

.docs-hero-icon{
    width:88px;
    height:88px;
    border-radius:28px;
    background:rgba(255,255,255,.12);
    border:1px solid rgba(255,255,255,.18);
    display:grid;
    place-items:center;
    font-size:42px;
    flex-shrink:0;
    backdrop-filter:blur(12px);
}

.docs-hero-premium h1{
    font-size:clamp(38px,5vw,58px);
    margin:0 0 12px;
    letter-spacing:-1.5px;
}

.docs-hero-premium p{
    margin:0;
    color:#dbeafe;
    font-size:18px;
    line-height:1.7;
    max-width:850px;
}

.docs-filter-floating{
    margin-top:-58px;
    position:relative;
    z-index:5;
}

.docs-filter-card{
    background:white;
    border-radius:28px;
    padding:24px;
    box-shadow:0 22px 55px rgba(0,0,0,.11);
    border:1px solid #eef2f7;
}

.docs-filter-form{
    display:grid;
    grid-template-columns:1.7fr 1fr 1fr auto auto;
    gap:14px;
    align-items:center;
}

.docs-input-wrap,
.docs-select-wrap{
    position:relative;
}

.docs-input-wrap span,
.docs-select-wrap span{
    position:absolute;
    left:17px;
    top:50%;
    transform:translateY(-50%);
    color:#242A30;
    font-size:18px;
    z-index:2;
}

.docs-filter-form input,
.docs-filter-form select{
    width:100%;
    height:58px;
    border:1px solid #dbe3ea;
    background:#f8fafc;
    border-radius:16px;
    padding:0 18px 0 48px;
    box-sizing:border-box;
    font-size:15px;
    color:#11151B;
}

.docs-filter-form input:focus,
.docs-filter-form select:focus{
    outline:none;
    background:white;
    border-color:#242A30;
    box-shadow:0 0 0 4px rgba(36,42,50,.10);
}

.docs-filter-btn,
.docs-clear-btn{
    height:58px;
    box-sizing:border-box; /* 15/12/2026: o contorno do «Limpar» deixava-o 2 px mais alto que o «Filtrar» */
    border-radius:16px;
    border:0;
    padding:0 24px;
    font-weight:900;
    cursor:pointer;
    text-decoration:none;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:9px;
    transition:.25s;
    white-space:nowrap;
}

.docs-filter-btn{
    background:#242A30;
    color:white;
    box-shadow:0 14px 30px rgba(36,42,50,.20);
}

.docs-clear-btn{
    background:white;
    color:#11151B;
    border:1px solid #e5e7eb;
}

.docs-filter-btn:hover,
.docs-clear-btn:hover{
    transform:translateY(-3px);
}

.docs-content-wrap{
    padding-top:46px;
}

.docs-title-row{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:18px;
    margin-bottom:24px;
}

.docs-title-row h2{
    display:flex;
    align-items:center;
    gap:12px;
    margin:0;
    color:#11151B;
    font-size:28px;
}

.docs-title-row h2 span{
    width:40px;
    height:40px;
    border-radius:14px;
    background:#eff6ff;
    display:grid;
    place-items:center;
    color:#242A30;
}

.docs-count-pill{
    background:#eff6ff;
    color:#242A30;
    border-radius:999px;
    padding:12px 18px;
    font-weight:900;
    box-shadow:0 10px 25px rgba(36,42,50,.08);
}

.docs-grid-premium{
    display:grid;
    grid-template-columns:repeat(4,minmax(0,1fr));
    gap:22px;
}

.doc-card-premium{
    background:white;
    border:1px solid #e7edf4;
    border-radius:24px;
    overflow:hidden;
    min-height:260px;
    display:flex;
    flex-direction:column;
    box-shadow:0 16px 38px rgba(0,0,0,.07);
    transition:.3s ease;
    position:relative;
}

.doc-card-premium:hover{
    transform:translateY(-7px);
    box-shadow:0 26px 60px rgba(0,0,0,.13);
}

.doc-card-bookmark{
    position:absolute;
    right:18px;
    top:18px;
    color:#8aa0b9;
    font-size:20px;
}

.doc-card-body{
    padding:28px 26px 22px;
    display:grid;
    grid-template-columns:76px 1fr;
    gap:18px;
    flex:1;
}

.doc-pdf-icon{
    width:64px;
    height:76px;
    border-radius:14px;
    background:linear-gradient(135deg,#dc2626,#b91c1c);   /* o vermelho claro do início não tinha contraste com o branco (19/11/2026) */
    color:white;
    display:grid;
    place-items:center;
    font-weight:900;
    font-size:18px;
    box-shadow:0 14px 28px rgba(220,38,38,.26);
    position:relative;
}

.doc-pdf-icon::after{
    content:"";
    position:absolute;
    top:0;
    right:0;
    border-top:18px solid rgba(255,255,255,.55);
    border-left:18px solid transparent;
}

.doc-card-content{
    min-width:0;
}

.doc-category{
    display:inline-flex;
    align-items:center;
    background:#dbeafe;
    color:#242A30;
    padding:7px 11px;
    border-radius:999px;
    font-size:11px;
    font-weight:900;
    text-transform:uppercase;
    margin-bottom:12px;
}

.doc-card-content h3{
    margin:0 0 12px;
    color:#11151B;
    font-size:20px;
    line-height:1.3;
}

.doc-card-content p{
    margin:0;
    color:#52606d;
    font-size:14px;
    line-height:1.7;
    /* no máximo 3 linhas: cartões da mesma linha ficam com a mesma altura */
    display:-webkit-box;
    -webkit-line-clamp:3;
    -webkit-box-orient:vertical;
    overflow:hidden;
}
.doc-card-content p.doc-sem-desc{ color:#64748b; font-style:italic; }

.doc-card-footer{
    border-top:1px solid #eef2f7;
    background:#fbfdff;
    padding:14px 18px;
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:10px;
    flex-wrap:wrap;
}

.doc-meta-mini{
    display:flex;
    align-items:center;
    gap:14px;
    color:#52606d;
    font-size:13px;
    font-weight:800;
}

.doc-download-link{
    display:inline-flex;
    align-items:center;
    gap:8px;
    color:#242A30;
    text-decoration:none;
    font-size:13px;
    font-weight:900;
    transition:.25s;
}

.doc-download-link:hover{
    color:var(--ouro, #C8A02E);
}

.docs-empty{
    background:white;
    border-radius:24px;
    padding:38px;
    text-align:center;
    color:#52606d;
    font-weight:800;
    box-shadow:0 18px 45px rgba(0,0,0,.08);
}

.docs-pagination{
    display:flex;
    justify-content:center;
    align-items:center;
    gap:10px;
    margin-top:38px;
    flex-wrap:wrap;
}

.docs-pagination a,
.docs-pagination span{
    min-width:48px;
    height:48px;
    padding:0 14px;
    border-radius:14px;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    background:white;
    border:1px solid #e5e7eb;
    color:#11151B;
    text-decoration:none;
    font-weight:900;
    box-shadow:0 10px 24px rgba(0,0,0,.06);
}

.docs-pagination a.active,
.docs-pagination a:hover{
    background:#242A30;
    color:white;
    transform:translateY(-3px);
}

.docs-showing{
    text-align:center;
    margin-top:16px;
    color:#64748b;
    font-weight:800;
}

@media(max-width:1200px){
    .docs-grid-premium{
        grid-template-columns:repeat(2,minmax(0,1fr));
    }

    .docs-filter-form{
        grid-template-columns:1fr 1fr;
    }
}

@media(max-width:760px){
    .docs-hero-inner{
        align-items:flex-start;
        flex-direction:column;
    }

    .docs-filter-form{
        grid-template-columns:1fr;
    }

    .docs-grid-premium{
        grid-template-columns:1fr;
    }

    .docs-title-row{
        align-items:flex-start;
        flex-direction:column;
    }

    .doc-card-body{
        grid-template-columns:64px 1fr;
        padding:22px;
    }
}
/* Assembleia: ícone amarelo (letra escura — o branco sobre o dourado não tem contraste) */
.doc-pdf-icon--assembleia{background:linear-gradient(135deg,color-mix(in srgb,var(--cor-secundaria,#C9A227) 80%,#fff),var(--cor-secundaria,#C9A227));color:#2b2205;box-shadow:0 14px 28px color-mix(in srgb,var(--cor-secundaria,#C9A227) 35%,transparent)}
</style>

<div class="docs-page-premium">

    <section class="docs-hero-premium">
        <div class="container">
            <div class="docs-hero-inner">
                <div class="docs-hero-icon"><i class="bi bi-file-earmark-text-fill"></i></div>

                <div>
                    <h1><?= te('assembleia_documentos.hero.titulo') ?></h1>
                    <p>
                        <?= te('assembleia_documentos.hero.texto') ?>

                    </p>
                </div>
            </div>
        </div>
    </section>

    <section class="docs-filter-floating">
        <div class="container">
            <div class="docs-filter-card">
                <form method="GET" class="docs-filter-form" data-ajax-alvo="documentos" role="search" aria-label="Filtrar documentos da Assembleia">
                    <label for="docsPesquisa" class="filtro-rotulo">Pesquisar documentos</label>
                    <div class="docs-input-wrap">
                        <span aria-hidden="true"><i class="bi bi-search"></i></span>
                        <input type="text" id="docsPesquisa" name="pesquisa" placeholder="Pesquisar por título, descrição ou palavras-chave..." value="<?= htmlspecialchars($pesquisa) ?>">
                    </div>

                    <div class="docs-select-wrap">
                        <span><i class="bi bi-folder2"></i></span>
                        <select name="categoria">
                            <option value=""><?= te('assembleia_documentos.filtros.categorias') ?></option>
                            <?php foreach ($categoriasLista as $cat): ?>
                                <option value="<?= htmlspecialchars($cat) ?>" <?= $catFiltro === $cat ? 'selected' : '' ?>><?= htmlspecialchars($cat) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="docs-select-wrap">
                        <span><i class="bi bi-calendar-event-fill"></i></span>
                        <select name="ano">
                            <option value=""><?= te('assembleia_documentos.filtros.anos') ?></option>
                            <?php foreach ($anosLista as $a): ?>
                                <option value="<?= htmlspecialchars($a) ?>" <?= $anoFiltro == $a ? 'selected' : '' ?>><?= htmlspecialchars($a) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <button class="docs-filter-btn" type="submit"><i class="bi bi-funnel-fill"></i> <?= te('assembleia_documentos.filtros.botao') ?></button>
                    <a class="docs-clear-btn" href="assembleia-documentos.php"><i class="bi bi-arrow-counterclockwise"></i> <?= te('assembleia_documentos.filtros.limpar') ?></a>
                </form>
            </div>
        </div>
    </section>

    <section class="docs-content-wrap" data-zona-ajax="documentos">
        <div class="container">

            <?php if ($vistaPastas && $pastas): ?>

                <?php documentosPastas($pastas, 'assembleia-documentos.php'); ?>

            <?php elseif (!empty($grupos)): ?>

                <?php if ($pastasLigadas && $anoFiltro !== '' && $pesquisa === '' && $catFiltro === '') documentosVoltarPastas('assembleia-documentos.php'); ?>

                <?php foreach ($grupos as $cat => $docs): ?>

                    <div class="docs-title-row">
                        <h2><span><i class="bi bi-folder2-open"></i></span> <?= htmlspecialchars($cat) ?></h2>
                        <div class="docs-count-pill">
                            <?= count($docs) ?> <?= te('assembleia_documentos.lista.contagem') ?>
                        </div>
                    </div>

                    <div class="docs-grid-premium" style="margin-bottom:52px;">

                        <?php foreach ($docs as $d): ?>
                            <article class="doc-card-premium">
                                <div class="doc-card-bookmark"></div>

                                <div class="doc-card-body">
                                    <?php $ext = strtoupper(pathinfo($d['ficheiro'], PATHINFO_EXTENSION)) ?: 'DOC'; ?>
                                    <div class="doc-pdf-icon doc-pdf-icon--assembleia"><?= htmlspecialchars($ext) ?></div>

                                    <div class="doc-card-content">
                                        <h3><?= htmlspecialchars($d['titulo']) ?></h3>

                                        <?php if (!empty($d['descricao'])): ?>
                                            <p><?= htmlspecialchars(mb_substr(strip_tags($d['descricao']), 0, 115)) ?><?= mb_strlen(strip_tags($d['descricao'])) > 115 ? '...' : '' ?></p>
                                        <?php else: /* sem descrição: frase neutra, para o cartão não ficar vazio */ ?>
                                            <p class="doc-sem-desc"><?= te('freguesia_documentos.lista.sem_desc_inicio') ?> Assembleia de Freguesia<?= te('freguesia_documentos.lista.sem_desc_fim') ?></p>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="doc-card-footer">
                                    <div class="doc-meta-mini">
                                        <?php if (!empty($d['data_documento'])): ?>
                                            <span><i class="bi bi-calendar-event-fill"></i> <?= date('d/m/Y', strtotime($d['data_documento'])) ?></span>
                                        <?php endif; ?>

                                        <span><?= htmlspecialchars($ext) ?></span>
                                    </div>

                                    <a
                                        class="doc-download-link"
                                        href="/uploads/assembleia/<?= htmlspecialchars($d['ficheiro']) ?>"
                                        target="_blank"
                                    >
                                        <i class="bi bi-download"></i> <?= te('freguesia_documentos.lista.botao') ?>
                                    </a>
                                </div>
                            </article>
                        <?php endforeach; ?>

                    </div>

                <?php endforeach; ?>

            <?php else: ?>
                <div class="docs-empty">
                    <?php if ($pesquisa !== '' || $catFiltro !== '' || $anoFiltro !== ''): ?>
                        <?= te('freguesia_documentos.vazio.pesquisa') ?> <a href="assembleia-documentos.php"><?= te('freguesia_documentos.vazio.limpar') ?></a>.
                    <?php else: ?>
                        <?= te('assembleia_documentos.lista.vazio') ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

        </div>
    </section>

</div>

<?php require_once "includes/footer.php"; ?>
