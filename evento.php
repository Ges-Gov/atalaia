<?php
require_once __DIR__ . "/includes/seguranca.php";   // limites por IP (09/12/2026)
require_once "includes/db.php";
require_once "includes/galeria.php";
require_once "includes/config.php";
require_once "includes/mail_helper.php";
require_once "includes/eventos_campos.php";

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$stmt = $pdo->prepare("SELECT * FROM eventos WHERE id = ?");
$stmt->execute([$id]);
$evento = $stmt->fetch(PDO::FETCH_ASSOC);

// Inscrição no evento (ex.: excursão) — tratada ANTES do header.php para poder
// redirecionar com header("Location: ...") depois de gravar com sucesso.
$inscricaoErro = '';
$errosCampo = [];   // erros junto a cada campo da inscrição (acessibilidade, 18/11/2026)

$camposExtraEvento = [];
if ($evento && !empty($evento['inscricoes_ativas'])) {
    $stmtCampos = $pdo->prepare("SELECT * FROM eventos_campos_extra WHERE evento_id = ? ORDER BY ordem ASC, id ASC");
    $stmtCampos->execute([$id]);
    $camposExtraEvento = $stmtCampos->fetchAll(PDO::FETCH_ASSOC);
}

if ($evento && !empty($evento['inscricoes_ativas']) && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['inscrever_evento'])) {
    limitarEnvioPublico($pdo, 'inscricao', 30, 1000);   // limite por IP guardado na BD (09/12/2026)
    travarRobos($pdo, 'inscricao');   // robôs: campo-isco e tempo mínimo (17/12/2026)
    $nomeInsc = trim($_POST['nome'] ?? '');
    $emailInsc = trim($_POST['email'] ?? '');
    $telefoneInsc = trim($_POST['telefone'] ?? '');
    $numPessoasInsc = max(1, (int)($_POST['num_pessoas'] ?? 1));
    $observacoesInsc = trim($_POST['observacoes'] ?? '');

    $prazoInscricao = $evento['inscricoes_ate'] ?: $evento['data_evento'];

    // Contacto: email OU telefone chega, um dos dois é obrigatório (não os dois).
    // Cada erro fica junto ao seu campo e diz o que fazer (checklist «Transação» da AMA, 18/11/2026)
    if (!$nomeInsc) $errosCampo['nome'] = 'Indique o seu nome.';
    if (!$emailInsc && !$telefoneInsc) $errosCampo['email'] = 'Indique um email ou um telefone (basta um dos dois), para ser possível contactá-lo(a).';
    elseif ($emailInsc && !emailValido($emailInsc)) $errosCampo['email'] = 'Indique um email válido e que exista (ex.: nome@exemplo.pt), ou deixe-o vazio e indique o telefone.';
    if ($telefoneInsc && !telefoneValido($telefoneInsc)) $errosCampo['telefone'] = 'Indique um número de telefone válido (ex.: 912 345 678, ou com o indicativo do país se for estrangeiro).';

    if ($errosCampo) {
        $inscricaoErro = 'campos';   // os erros estão em $errosCampo, junto a cada campo
    } elseif (!empty($evento['inscricoes_abre']) && strtotime($evento['inscricoes_abre']) > time()) {
        $inscricaoErro = "As inscrições para este evento ainda não abriram.";
    } elseif ($prazoInscricao && strtotime($prazoInscricao) < time()) {
        $inscricaoErro = "As inscrições para este evento já encerraram.";
    } elseif (!empty($evento['inscricoes_vagas'])) {
        $stmtVagas = $pdo->prepare("SELECT COALESCE(SUM(num_pessoas),0) FROM eventos_inscricoes WHERE evento_id = ?");
        $stmtVagas->execute([$id]);
        $restantes = (int)$evento['inscricoes_vagas'] - (int)$stmtVagas->fetchColumn();

        if ($restantes <= 0) {
            $inscricaoErro = "Lamentamos, as vagas para este evento já se esgotaram.";
        } elseif ($numPessoasInsc > $restantes) {
            $errosCampo['num_pessoas'] = "Só restam {$restantes} vaga(s). Reduza o número de pessoas ou contacte a Junta.";
            $inscricaoErro = 'campos';
        }
    }

    // Campos extra deste evento (definidos no backoffice; tipos em includes/eventos_campos.php)
    $respostasExtra = [];
    $htmlCamposExtra = '';
    if (!$inscricaoErro) {
        [$respostasExtra, $inscricaoErro] = eventoCamposRespostas($camposExtraEvento);
        foreach ($camposExtraEvento as $campo) {
            if (!array_key_exists($campo['id'], $respostasExtra)) continue;
            $valor = $respostasExtra[$campo['id']];
            $htmlCamposExtra .= "<p><strong>" . htmlspecialchars($campo['label']) . ":</strong> " . htmlspecialchars(eventoRespostaTexto($valor))
                . (is_array($valor) ? " <em>(ficheiro enviado — ver na lista de inscrições, no backoffice)</em>" : "") . "</p>";
        }
    }

    if (!$inscricaoErro) {
        $ins = $pdo->prepare("INSERT INTO eventos_inscricoes (evento_id, nome, email, telefone, num_pessoas, observacoes, campos_extra) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $ins->execute([$id, $nomeInsc, $emailInsc, $telefoneInsc, $numPessoasInsc, $observacoesInsc, !empty($respostasExtra) ? json_encode($respostasExtra, JSON_UNESCAPED_UNICODE) : null]);

        $emailJunta = siteConfig('email_notificacoes', siteConfig('email'));
        if (!empty($emailJunta)) {
            $htmlJunta = "<h2>Nova inscrição em evento</h2>"
                . "<p><strong>Evento:</strong> " . htmlspecialchars($evento['titulo']) . "</p>"
                . "<p><strong>Nome:</strong> " . htmlspecialchars($nomeInsc) . "</p>"
                . ($emailInsc ? "<p><strong>Email:</strong> " . htmlspecialchars($emailInsc) . "</p>" : "")
                . ($telefoneInsc ? "<p><strong>Telefone:</strong> " . htmlspecialchars($telefoneInsc) . "</p>" : "")
                . "<p><strong>Nº de pessoas:</strong> {$numPessoasInsc}</p>"
                . $htmlCamposExtra
                . "<p><strong>Observações:</strong><br>" . nl2br(htmlspecialchars($observacoesInsc)) . "</p>";
            enviarEmailSistema($emailJunta, "Nova inscrição: " . $evento['titulo'], $htmlJunta);
        }

        if ($emailInsc) {
            $htmlCidadao = "<h2>Inscrição confirmada</h2>"
                . "<p>Olá " . htmlspecialchars($nomeInsc) . ",</p>"
                . "<p>A sua inscrição no evento <strong>" . htmlspecialchars($evento['titulo']) . "</strong> foi registada com sucesso.</p>"
                . "<p><strong>Data do evento:</strong> " . date('d/m/Y H:i', strtotime($evento['data_evento'])) . "</p>"
                . "<p><strong>Nº de pessoas:</strong> {$numPessoasInsc}</p>"
                . "<br><p><strong>" . siteConfig('nome_site') . "</strong></p>";
            enviarEmailSistema($emailInsc, "Inscrição confirmada: " . $evento['titulo'], $htmlCidadao);
        }

        header("Location: /evento.php?id=" . $id . "&inscrito=1");
        exit;
    }
}

// Meta tags Open Graph para partilhas (têm de ser calculadas ANTES do header.php,
// com o $evento já carregado — mesmo padrão usado em noticia.php)
$siteBaseUrl = ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');

$meta_titulo = $evento['titulo'] ?? 'Evento';

require_once __DIR__ . '/includes/texto.php';
$meta_descricao = mb_substr(textoSimples($evento['descricao'] ?? ''), 0, 160);

$meta_url = $siteBaseUrl . "/evento.php?id=" . $id;

$meta_imagem = !empty($evento['imagem'])
    ? $siteBaseUrl . "/assets/img/" . $evento['imagem']
    : $siteBaseUrl . "/assets/img/" . (siteConfig('logo') ?: 'freguesia-1.jpg');

require_once "includes/header.php";
?>

<?php
if (!$evento) {
    echo '<section class="section"><div class="container content-box"><h1>Evento não encontrado</h1><p>O evento solicitado não existe.</p><a href="/eventos.php" class="btn">Voltar aos eventos</a></div></section>';
    require_once "includes/footer.php";
    exit;
}
require_once __DIR__ . "/includes/calendario.php";
seoEvento($evento);

$outros = $pdo->prepare("
    SELECT * FROM eventos
    WHERE id <> ?
    ORDER BY data_evento DESC, id DESC
    LIMIT 3
");
$outros->execute([$id]);
$outrosEventos = $outros->fetchAll(PDO::FETCH_ASSOC);

$imagem = !empty($evento['imagem']) ? "/assets/img/" . htmlspecialchars($evento['imagem']) : "";

$fotosGaleriaEvento = fotosSemRepetidas(imagensDaOrigem($pdo, 'evento', $id), $imagem);

$todasImagensEvento = [];
if ($imagem) $todasImagensEvento[] = $imagem;
foreach ($fotosGaleriaEvento as $g) $todasImagensEvento[] = miniaturaImagem(imagemGaleriaUrl($g['ficheiro']), 2000);   // 13/11/2026: não o original
$coverOffsetEvento = $imagem ? 1 : 0;

$protocolo = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
$urlAtualEvento = $protocolo . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
$tituloPartilhaEvento = $evento['titulo'] ?? 'Evento';
$facebookShareEvento = 'https://www.facebook.com/sharer/sharer.php?u=' . urlencode($urlAtualEvento);
$whatsappShareEvento = 'https://wa.me/?text=' . urlencode($tituloPartilhaEvento . ' - ' . $urlAtualEvento);
$emailShareEvento = 'mailto:?subject=' . rawurlencode($tituloPartilhaEvento) . '&body=' . rawurlencode($tituloPartilhaEvento . "\n\n" . $urlAtualEvento);
?>

<style>
.evento-detalhe-hero{
    background:linear-gradient(135deg,#242A30,#11151B);
    color:white;
    padding:80px 0;
}
.evento-detalhe-hero span{
    color:var(--ouro, #C8A02E);
    font-weight:900;
    text-transform:uppercase;
    letter-spacing:.8px;
    font-size:13px;
}
.evento-detalhe-hero h1{
    font-size:clamp(34px,5vw,54px);
    margin:12px 0 14px;
    letter-spacing:-1px;
}
.evento-detalhe-hero .evento-detalhe-data{
    display:inline-flex;
    align-items:center;
    gap:9px;
    background:rgba(255,255,255,.16);
    border:1px solid rgba(255,255,255,.3);
    padding:10px 16px;
    border-radius:999px;
    font-weight:800;
    color:#ffffff;
}
.evento-detalhe-card{
    background:white;
    border-radius:30px;
    padding:28px;
    box-shadow:0 20px 60px rgba(0,0,0,.10);
    margin-top:-45px;
    position:relative;
    z-index:3;
}
/* Aparece inteira, sem cortes — mesmo critério do noticia.php/ponto.php:
   a caixa ajusta-se à imagem em vez de a obrigar a preencher e cortar. */
.evento-detalhe-img{
    display:block;
    width:auto;
    max-width:100%;
    max-height:480px;
    margin:0 auto 25px;
    border-radius:24px;
    cursor:zoom-in;
    transition:.25s;
}
.evento-detalhe-img:hover{opacity:.92;}
/* LIGHTBOX */
/* Galeria de fotos do evento */
.evento-galeria{margin:30px 0 6px;}
.evento-galeria :is(h3, h2.titulo-h3){color:#11151B;margin:0 0 16px;}
.evento-galeria-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:14px;}
.evento-galeria-item{display:block;width:100%;padding:0;border:0;background:none;font:inherit;border-radius:16px;overflow:hidden;box-shadow:0 10px 26px rgba(0,0,0,.10);transition:.25s;cursor:zoom-in;}
.evento-galeria-item:hover{transform:translateY(-4px);box-shadow:0 18px 40px rgba(0,0,0,.16);opacity:.9;}
.evento-galeria-item img{width:100%;height:170px;object-fit:cover;display:block;}
/* Partilhar evento */
.evento-share-box{margin:28px 0 8px;padding:22px;border-radius:22px;background:linear-gradient(135deg,#f8fafc,#ffffff);border:1px solid #e5e7eb;box-shadow:0 14px 34px rgba(0,0,0,.06);}
.evento-share-head{display:flex;justify-content:space-between;align-items:center;gap:16px;margin-bottom:16px;}
.evento-share-head strong{color:#11151B;font-size:18px;}
.evento-share-head span{color:#64748b;font-size:13px;font-weight:800;}
.evento-share-buttons{display:flex;gap:12px;flex-wrap:wrap;}
.share-btn{border:0;min-height:46px;padding:0 16px;border-radius:15px;display:inline-flex;align-items:center;gap:9px;text-decoration:none;color:white;font-weight:900;cursor:pointer;transition:.25s ease;box-shadow:0 12px 28px rgba(0,0,0,.12);font-family:inherit;font-size:14px;}
.share-btn:hover{transform:translateY(-4px);box-shadow:0 18px 40px rgba(0,0,0,.18);filter:brightness(1.04);}
/* gradientes com as duas pontas a pelo menos 4,5:1 com o branco (acessibilidade, 19/11/2026) */
.share-facebook{background:linear-gradient(135deg,#1565d8,#0d47a1);}
.share-whatsapp{background:linear-gradient(135deg,#0f7f72,#075e54);}
.share-copy{background:linear-gradient(135deg,#242A30,#11151B);}
.share-email{background:linear-gradient(135deg,#64748b,#334155);}
.share-toast{display:none;margin-top:12px;background:#dcfce7;color:#166534;padding:10px 12px;border-radius:12px;font-weight:900;font-size:13px;}
.share-toast.show{display:block;}
.evento-detalhe-texto{
    color:#52606d;
    line-height:1.9;
    font-size:17px;
}
.evento-detalhe-texto p{margin:0 0 1.9em;}
.evento-detalhe-texto p:last-child{margin-bottom:0;}
.evento-inscricao-box{margin:28px 0;padding:24px;border-radius:22px;background:linear-gradient(135deg,#f8fafc,#ffffff);border:1px solid #e5e7eb;box-shadow:0 14px 34px rgba(0,0,0,.06);}
.evento-inscricao-head{display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap;margin-bottom:14px;}
.evento-inscricao-head strong{color:#11151B;font-size:19px;display:flex;align-items:center;gap:8px;}
.evento-inscricao-head span{background:#dcfce7;color:#166534;font-weight:900;font-size:13px;padding:6px 12px;border-radius:999px;}
.evento-inscricao-form{display:flex;flex-direction:column;gap:14px;}
.evento-inscricao-nota{margin:0;color:#64748b;font-weight:700;font-size:13px;}
.evento-inscricao-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px;}
.evento-campo{display:flex;flex-direction:column;gap:6px;}
.evento-campo label{font-weight:800;color:#11151B;font-size:13px;}
.evento-campo-checkbox{justify-content:flex-end;}
.evento-campo-checkbox label{display:flex;align-items:center;gap:8px;font-weight:800;color:#11151B;font-size:15px;}
.evento-campo-checkbox input[type=checkbox]{width:auto;flex-shrink:0;}
.evento-inscricao-form input,.evento-inscricao-form textarea,.evento-inscricao-form select{border:1px solid #dbe4ee;background:#f8fafc;border-radius:14px;padding:12px 14px;font-weight:700;font-family:inherit;font-size:15px;color:#11151B;box-sizing:border-box;width:100%;}
.evento-inscricao-form textarea{min-height:80px;resize:vertical;}
.evento-inscricao-form input[type=file]{padding:9px 12px;font-size:14px;}
.evento-campo-largo{grid-column:1/-1;}
.evento-campo-ajuda{color:#64748b;font-weight:700;font-size:12px;}
:root[data-tema="escuro"] .evento-inscricao-form select{border:1px solid var(--escuro-borda);background:var(--escuro-superficie);color:var(--escuro-texto)}
:root[data-tema="escuro"] .evento-campo-ajuda{color:var(--escuro-texto-2)}
.evento-inscricao-erro{background:#fee2e2;color:#991b1b;padding:12px 14px;border-radius:12px;font-weight:800;margin-bottom:4px;}
.evento-inscricao-sucesso{background:#dcfce7;color:#166534;padding:14px 16px;border-radius:14px;font-weight:800;display:flex;align-items:center;gap:9px;}
.evento-inscricao-fechado{background:#f1f5f9;color:#475569;padding:14px 16px;border-radius:14px;font-weight:800;margin:0;}
@media(max-width:650px){.evento-inscricao-grid{grid-template-columns:1fr;}}
.evento-detalhe-actions{
    margin-top:28px;
    display:flex;
    gap:12px;
    flex-wrap:wrap;
}
.evento-outros{
    margin-top:34px;
}
.evento-outros h3,
.evento-outros h2.titulo-h3{
    color:#11151B;
    margin-bottom:16px;
}
.evento-outros-item{
    display:block;
    background:white;
    border:1px solid #eef2f7;
    border-radius:16px;
    padding:14px 18px;
    margin-bottom:10px;
    text-decoration:none;
    color:#11151B;
    transition:.2s ease;
}
.evento-outros-item:hover{
    transform:translateX(4px);
    box-shadow:0 12px 28px rgba(0,0,0,.08);
}
.evento-outros-item strong{display:block;}
.evento-outros-item small{color:#64748b;font-weight:800;}
</style>

<section class="evento-detalhe-hero">
    <div class="container">
        <span><i class="bi bi-calendar-event-fill"></i> <?= te('evento.hero.kicker') ?><?= !empty($evento['categoria']) ? ' · ' . htmlspecialchars($evento['categoria']) : '' ?></span>
        <h1><?= htmlspecialchars($evento['titulo']) ?></h1>
        <?php if (!empty($evento['data_evento'])): require_once __DIR__ . "/includes/calendario.php"; ?>
            <?php $fmt = eventoDiaInteiro($evento) ? 'd/m/Y' : 'd/m/Y H:i'; /* sem hora: não mostrar "00:00" */ ?>
            <div class="evento-detalhe-data badge">
                <i class="bi bi-calendar-event-fill"></i>
                <?= date($fmt, strtotime($evento['data_evento'])) ?><?php if (!empty($evento['data_fim'])): ?> &ndash; <?= date($fmt, strtotime($evento['data_fim'])) ?><?php endif; ?>
                <?php if ($faltam = eventoFaltam($evento)): ?><span class="cal-faltam"><?= $faltam ?></span><?php endif; ?>
            </div>
            <?= botoesCalendario($evento) ?>
        <?php endif; ?>
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="evento-detalhe-card">

            <?php if ($imagem): ?>
                <button type="button" class="lb-trigger" onclick="lbAbrir(todasImagensEvento, 0)" title="Clique para ver em tamanho completo" data-carrossel data-fotos="<?= htmlspecialchars(json_encode($todasImagensEvento, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?>">
                    <img class="evento-detalhe-img" src="<?= $imagem ?>" alt="<?= htmlspecialchars($evento['titulo']) ?>" style="object-position:<?= (int)($evento['imagem_foco_x'] ?? 50) ?>% <?= (int)($evento['imagem_foco_y'] ?? 50) ?>%">
                </button>
            <?php endif; ?>

            <?php require_once __DIR__ . '/includes/texto.php'; ?>
            <div class="evento-detalhe-texto"><?= textoDescricaoHtml($evento['descricao'] ?? '', true) ?></div>

            <?php if (!empty($evento['inscricoes_ativas'])):
                $prazoInscricaoView = $evento['inscricoes_ate'] ?: $evento['data_evento'];
                $prazoPassou = $prazoInscricaoView && strtotime($prazoInscricaoView) < time();
                // 02/12/2026: inscrições com data de abertura (como na Intranet)
                $aindaNaoAbriu = !empty($evento['inscricoes_abre']) && strtotime($evento['inscricoes_abre']) > time();

                $restantesView = null;
                if (!empty($evento['inscricoes_vagas'])) {
                    $stmtVagasView = $pdo->prepare("SELECT COALESCE(SUM(num_pessoas),0) FROM eventos_inscricoes WHERE evento_id = ?");
                    $stmtVagasView->execute([$id]);
                    $restantesView = (int)$evento['inscricoes_vagas'] - (int)$stmtVagasView->fetchColumn();
                }
                $esgotado = $restantesView !== null && $restantesView <= 0;
            ?>
                <div class="evento-inscricao-box">
                    <div class="evento-inscricao-head">
                        <strong><i class="bi bi-clipboard2-check"></i> <?= te('evento.inscricoes.titulo') ?></strong>
                        <?php if ($restantesView !== null && !$esgotado): ?>
                            <span><?= $restantesView ?> <?= te('evento.inscricoes.vagas') ?></span>
                        <?php endif; ?>
                    </div>

                    <?php if (isset($_GET['inscrito'])): ?>
                        <div class="evento-inscricao-sucesso"><i class="bi bi-check-circle-fill"></i> <?= te('evento.inscricoes.sucesso') ?></div>
                    <?php elseif ($prazoPassou): ?>
                        <p class="evento-inscricao-fechado"><?= te('evento.inscricoes.encerradas') ?></p>
                    <?php elseif ($aindaNaoAbriu): ?>
                        <p class="evento-inscricao-fechado"><?= str_replace('{data}', date('d/m/Y', strtotime($evento['inscricoes_abre'])) . ', às ' . date('H:i', strtotime($evento['inscricoes_abre'])), htmlspecialchars((function_exists('tx') ? tx('evento.inscricoes.abrem') : '') ?: 'As inscrições abrem a {data}.')) ?></p>
                    <?php elseif ($esgotado): ?>
                        <p class="evento-inscricao-fechado"><?= te('evento.inscricoes.esgotadas') ?></p>
                    <?php else: ?>
                        <?php if ($inscricaoErro && $inscricaoErro !== 'campos'): ?>
                            <div class="evento-inscricao-erro" role="alert"><?= htmlspecialchars($inscricaoErro) ?></div>
                        <?php endif; ?>
                        <form method="POST" class="evento-inscricao-form" id="formInscricaoEvento"<?= eventoCamposTemFicheiro($camposExtraEvento) ? ' enctype="multipart/form-data"' : '' ?>><?= campoAntiRobo('inscricao') ?>
                            <input type="hidden" name="inscrever_evento" value="1">
                            <?php /* * no obrigatório e erros junto a cada campo (acessibilidade, 18/11/2026) */ ?>
                            <?= resumoErros($errosCampo, ['nome' => 'inscNome', 'email' => 'inscEmail', 'telefone' => 'inscTelefone', 'num_pessoas' => 'inscNumPessoas']) ?>
                            <p class="evento-inscricao-nota"><?= te('evento.inscricoes.nota') ?></p>
                            <?= notaObrigatorios() ?>
                            <div class="evento-inscricao-grid">
                                <div class="evento-campo">
                                    <label for="inscNome"><?= htmlspecialchars(rotuloTexto(tx('evento.inscricoes.campo_nome'))) ?> <?= marcaObrigatorio() ?></label>
                                    <input type="text" id="inscNome" name="nome" autocomplete="name" required value="<?= htmlspecialchars($_POST['nome'] ?? '') ?>"<?= erroAttrs($errosCampo, 'nome') ?>>
                                    <?= erroCampo($errosCampo, 'nome') ?>
                                </div>
                                <div class="evento-campo">
                                    <label for="inscEmail">Email <span class="campo-opc">(ou telefone)</span></label>
                                    <input type="email" id="inscEmail" name="email" autocomplete="email" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"<?= erroAttrs($errosCampo, 'email') ?>>
                                    <?= erroCampo($errosCampo, 'email') ?>
                                </div>
                                <div class="evento-campo">
                                    <label for="inscTelefone">Telefone <span class="campo-opc">(ou email)</span></label>
                                    <input type="tel" id="inscTelefone" name="telefone" autocomplete="tel" inputmode="tel" placeholder="Ex.: 912 345 678" value="<?= htmlspecialchars($_POST['telefone'] ?? '') ?>"<?= erroAttrs($errosCampo, 'telefone') ?>>
                                    <?= erroCampo($errosCampo, 'telefone') ?>
                                </div>
                                <div class="evento-campo">
                                    <label for="inscNumPessoas"><?= te('evento.inscricoes.campo_pessoas') ?></label>
                                    <input type="number" id="inscNumPessoas" name="num_pessoas" min="1" <?= $restantesView !== null ? 'max="' . $restantesView . '"' : '' ?> value="<?= htmlspecialchars($_POST['num_pessoas'] ?? '1') ?>"<?= erroAttrs($errosCampo, 'num_pessoas') ?>>
                                    <?= erroCampo($errosCampo, 'num_pessoas') ?>
                                </div>

                                <?php foreach ($camposExtraEvento as $campo) echo eventoCampoHtml($campo); ?>
                            </div>
                            <div class="evento-campo">
                                <label for="inscObservacoes"><?= te('evento.inscricoes.campo_obs') ?></label>
                                <textarea id="inscObservacoes" name="observacoes"><?= htmlspecialchars($_POST['observacoes'] ?? '') ?></textarea>
                            </div>
                            <button type="submit" class="hero-btn"><i class="bi bi-send-fill"></i> <?= te('evento.inscricoes.botao') ?></button>
                        </form>
                        <script>
                        // email OU telefone: avisa junto aos campos, em vez de uma janela de alerta (acessibilidade, 18/11/2026)
                        document.getElementById('formInscricaoEvento').addEventListener('submit', function (e) {
                            var campoEmail = document.getElementById('inscEmail');
                            var campoTelefone = document.getElementById('inscTelefone');
                            if (!campoEmail.value.trim() && !campoTelefone.value.trim()) {
                                e.preventDefault();
                                var msg = 'Indique um email ou um telefone (basta um dos dois), para ser possível contactá-lo(a).';
                                var erro = document.getElementById('erro-email');
                                if (!erro) {
                                    erro = document.createElement('div');
                                    erro.className = 'campo-erro';
                                    erro.id = 'erro-email';
                                    campoEmail.insertAdjacentElement('afterend', erro);
                                }
                                erro.textContent = msg;
                                campoEmail.setAttribute('aria-invalid', 'true');
                                campoEmail.setAttribute('aria-describedby', 'erro-email');
                                campoEmail.focus();
                            }
                        });
                        </script>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($fotosGaleriaEvento)): ?>
                <div class="evento-galeria" data-carrossel-substitui>
                    <h2 class="titulo-h3"><?= te('evento.galeria.titulo') ?></h2>
                    <div class="evento-galeria-grid">
                        <?php foreach ($fotosGaleriaEvento as $gIdx => $g): ?>
                            <button type="button" class="evento-galeria-item" onclick="lbAbrir(todasImagensEvento, <?= $coverOffsetEvento + $gIdx ?>)" aria-label="Ampliar a fotografia <?= $gIdx + 1 ?> de <?= count($fotosGaleriaEvento) ?>">
                                <img src="<?= htmlspecialchars(miniaturaImagem(imagemGaleriaUrl($g['ficheiro']), 800)) ?>" alt="" loading="lazy">
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="evento-share-box">
                <div class="evento-share-head">
                    <strong><?= te('evento.partilha.titulo') ?></strong>
                    <span><?= te('evento.partilha.texto') ?></span>
                </div>
                <div class="evento-share-buttons">
                    <a class="share-btn share-facebook" href="<?= htmlspecialchars($facebookShareEvento) ?>" target="_blank" rel="noopener">
                        <i class="bi bi-facebook"></i> Facebook
                    </a>
                    <a class="share-btn share-whatsapp" href="<?= htmlspecialchars($whatsappShareEvento) ?>" target="_blank" rel="noopener">
                        <i class="bi bi-whatsapp"></i> WhatsApp
                    </a>
                    <button type="button" class="share-btn share-copy" onclick="copiarLinkEvento()">
                        <i class="bi bi-link-45deg"></i> <?= te('evento.partilha.copiar') ?>
                    </button>
                    <a class="share-btn share-email" href="<?= htmlspecialchars($emailShareEvento) ?>">
                        <i class="bi bi-envelope-fill"></i> Email
                    </a>
                </div>
                <div class="share-toast" id="shareToastEvento"><?= te('evento.partilha.copiado') ?></div>
            </div>

            <div class="evento-detalhe-actions">
                <a class="hero-btn" href="/eventos.php"><i class="bi bi-arrow-left"></i> <?= te('evento.navegacao.voltar') ?></a>
            </div>

            <?php if (!empty($outrosEventos)): ?>
                <div class="evento-outros">
                    <h2 class="titulo-h3"><?= te('evento.sidebar.titulo') ?></h2>
                    <?php foreach ($outrosEventos as $ev): ?>
                        <a class="evento-outros-item" href="/evento.php?id=<?= (int)$ev['id'] ?>">
                            <strong><?= htmlspecialchars($ev['titulo']) ?></strong>
                            <small><?= date(eventoDiaInteiro($ev) ? 'd/m/Y' : 'd/m/Y H:i', strtotime($ev['data_evento'])) ?></small>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

        </div>
    </div>
</section>

<script>
var todasImagensEvento = <?= json_encode($todasImagensEvento, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_UNESCAPED_SLASHES) ?>;

function copiarLinkEvento() {
    var link = <?= json_encode($urlAtualEvento, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
    var toast = document.getElementById('shareToastEvento');
    if (navigator.clipboard) {
        navigator.clipboard.writeText(link).then(function() {
            toast.classList.add('show');
            setTimeout(function() { toast.classList.remove('show'); }, 2500);
        });
    }
}
</script>

<?php require_once "includes/footer.php"; ?>
