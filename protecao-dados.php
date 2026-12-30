<?php
require_once __DIR__ . "/includes/seguranca.php";   // limites por IP (09/12/2026)
ob_start();
require_once "includes/header.php";

$erro = '';
$errosCampo = [];   // erros junto a cada campo (acessibilidade, 18/11/2026)

function gerarCodigoDpo(){
    return "DPO-" . date("Y") . "-" . codigoAcompanhamento();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    limitarEnvioPublico($pdo, 'dpo', 10, 200);   // limite por IP guardado na BD (09/12/2026)
    travarRobos($pdo, 'dpo');   // robôs: campo-isco e tempo mínimo (17/12/2026)
    $nome = trim($_POST['nome'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $mensagem = trim($_POST['mensagem'] ?? '');
    $aceita = isset($_POST['aceita_politica']) ? 1 : 0;
    $autoriza = isset($_POST['autoriza_resposta']) ? 1 : 0;

    require_once __DIR__ . '/includes/validacao.php';
    // Cada erro fica junto ao seu campo e diz o que fazer (checklist «Transação» da AMA, 18/11/2026)
    if (!$nome) $errosCampo['nome'] = 'Indique o seu nome.';
    if (!$email) $errosCampo['email'] = 'Indique o seu email (ex.: nome@exemplo.pt), para lhe podermos responder.';
    elseif (!emailValido($email)) $errosCampo['email'] = 'Indique um email válido e que exista (ex.: nome@exemplo.pt).';
    if (!$mensagem) $errosCampo['mensagem'] = 'Escreva o seu pedido ou a sua questão sobre os seus dados pessoais.';
    if (!$aceita) $errosCampo['aceita_politica'] = 'Para enviar, confirme que conhece e aceita a Política de Privacidade.';
    if (!$autoriza) $errosCampo['autoriza_resposta'] = 'Para lhe podermos responder, autorize o envio dos dados ao Encarregado de Proteção de Dados.';
    if ($errosCampo) {
        // mostrados junto a cada campo e no resumo do topo do formulário
    } else {
        $codigo = gerarCodigoDpo();

        $stmt = $pdo->prepare("INSERT INTO dpo_pedidos (codigo,nome,email,mensagem,aceita_politica,autoriza_resposta,estado) VALUES (?,?,?,?,?,?,'recebido')");
        $stmt->execute([$codigo, $nome, $email, $mensagem, $aceita, $autoriza]);

        // 16/12/2026: aviso por email à Junta e ao Encarregado de Proteção de Dados (antes o pedido ficava só na BD).
        // A resposta é dada no backoffice, em Junta Virtual › Pedidos de proteção de dados.
        try {
            $destinos = array_unique(array_filter([siteConfig('email_notificacoes', '') ?: siteConfig('email', ''), temaConfig('epd_email', '')],
                fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL)));
            if ($destinos && is_file(__DIR__ . '/includes/mail_config.php')) {
                require_once __DIR__ . '/includes/mail_helper.php';
                $h = fn($t) => nl2br(htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8'));
                $prazo = (new DateTimeImmutable('now'))->modify('+1 month')->format('d/m/Y');
                $html = '<h2>Novo pedido de proteção de dados (RGPD)</h2>'
                      . '<p><strong>Código:</strong> ' . $h($codigo) . '<br><strong>Nome:</strong> ' . $h($nome) . '<br><strong>Email:</strong> ' . $h($email) . '</p>'
                      . '<p>' . $h($mensagem) . '</p>'
                      . '<p><strong>Prazo de resposta:</strong> até ' . $prazo . ' (um mês, artigo 12.º do RGPD).</p>'
                      . '<p>Para responder, entre no backoffice do site: Junta Virtual › Pedidos de proteção de dados.</p>';
                foreach ($destinos as $d) enviarEmailSistema($d, 'Pedido de proteção de dados ' . $codigo, $html, $email);
            }
        } catch (Throwable $e) {
            error_log('protecao-dados: aviso por email falhou: ' . $e->getMessage());
        }

        $_SESSION['dpo_codigo'] = [$codigo, time()];
        header("Location: dpo-sucesso.php");
        exit;
    }
}
?>
<style>
.dpo-page{background:linear-gradient(180deg,#f8fafc 0%,#fff 55%,#f7f4ef 100%)}
.dpo-hero{padding:92px 0 112px;background:linear-gradient(135deg,rgba(36,42,50,.98),rgba(17,21,28,.94)),url('/assets/img/freguesia-1.jpg') center/cover no-repeat;color:white}
.dpo-grid{display:grid;grid-template-columns:1.1fr .9fr;gap:40px;align-items:center}
.dpo-kicker{display:inline-flex;gap:8px;background:rgb(var(--ouro-rgb, 240 180 41) / .16);border:1px solid rgb(var(--ouro-rgb, 240 180 41) / .38);color:var(--ouro-claro, #f8d77a);border-radius:999px;padding:10px 15px;font-size:13px;font-weight:900;text-transform:uppercase}
.dpo-hero h1{font-size:clamp(40px,6vw,72px);line-height:1.02;margin:20px 0 18px}
.dpo-hero p{color:#dbeafe;font-size:20px;line-height:1.75;max-width:820px}
.dpo-card-hero{background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.22);backdrop-filter:blur(14px);border-radius:34px;padding:30px;box-shadow:0 32px 80px rgba(0,0,0,.25)}
.dpo-card-hero strong{display:block;font-size:60px;color:var(--cor-secundaria)}
.dpo-shell{margin-top:-58px;position:relative;z-index:5}
.dpo-box{background:white;border:1px solid #e5e7eb;border-radius:30px;padding:30px;box-shadow:0 22px 65px rgba(0,0,0,.12);margin-bottom:32px}
.dpo-form-grid{display:grid;grid-template-columns:.85fr 1.15fr;gap:28px}
.dpo-info h2,.dpo-form h2{color:#11151B;margin-top:0;font-size:30px}.dpo-info p{color:#64748b;line-height:1.75;font-weight:700}
.dpo-epd{margin:18px 0 0}.dpo-info p.dpo-epd{color:#11151B}:root[data-tema="escuro"] .dpo-info p.dpo-epd{color:inherit}
.dpo-mini{display:grid;gap:12px;margin-top:18px}.dpo-mini div{background:#f8fafc;border:1px solid #eef2f7;border-radius:18px;padding:16px;font-weight:800;color:#11151B}
.dpo-form{display:grid;gap:15px}.dpo-form label{font-weight:900;color:#11151B}
.dpo-form input,.dpo-form textarea{width:100%;box-sizing:border-box;border:1px solid #dbe4ee;background:#f8fafc;border-radius:16px;min-height:52px;padding:0 14px;font-weight:800;color:#11151B}
.dpo-form textarea{min-height:210px;padding:14px;line-height:1.65}
.dpo-check{display:flex;gap:10px;align-items:flex-start;color:#11151B;font-weight:800}.dpo-check input{width:auto;min-height:auto;margin-top:4px}
.dpo-btn{border:0;background:var(--cor-secundaria);color:var(--cor-secundaria-texto,#11151B);border-radius:16px;padding:16px 22px;font-weight:900;font-size:16px;cursor:pointer;box-shadow:0 14px 30px rgb(var(--ouro-rgb, 240 180 41) / .3);transition:.25s}.dpo-btn:hover{transform:translateY(-3px)}
.dpo-alert{background:#fee2e2;color:#991b1b;border-radius:16px;padding:14px;font-weight:900}
.dpo-rights{display:grid;grid-template-columns:repeat(3,1fr);gap:18px}.dpo-right{background:white;border:1px solid #eef2f7;border-radius:24px;padding:22px;box-shadow:0 14px 34px rgba(0,0,0,.06)}
.dpo-right h3{margin:0 0 8px;color:#11151B}.dpo-right p{margin:0;color:#64748b;line-height:1.65;font-weight:700}
@media(max-width:950px){.dpo-grid,.dpo-form-grid,.dpo-rights{grid-template-columns:1fr}.dpo-shell{margin-top:-42px}}
</style>
<div class="dpo-page">
<section class="dpo-hero"><div class="container dpo-grid"><div><span class="dpo-kicker"><i class="bi bi-shield-lock"></i> Proteção de Dados</span><h1>Encarregado de Proteção de Dados</h1><p><?= te('protecao_dados.hero.subtitulo') ?></p></div><div class="dpo-card-hero"><strong><i class="bi bi-shield"></i></strong><h2>RGPD</h2><p><?= te('protecao_dados.hero.caixa_texto') ?></p></div></div></section>
<section class="section dpo-shell"><div class="container">
<div class="dpo-box"><div class="dpo-form-grid"><div class="dpo-info"><h2><?= te('protecao_dados.intro.titulo') ?></h2><p><?= te('protecao_dados.intro.texto') ?></p><div class="dpo-mini"><div><i class="bi bi-check-circle-fill"></i> <?= te('protecao_dados.intro.item1') ?></div><div><i class="bi bi-check-circle-fill"></i> <?= te('protecao_dados.intro.item2') ?></div><div><i class="bi bi-check-circle-fill"></i> <?= te('protecao_dados.intro.item3') ?></div><div><i class="bi bi-check-circle-fill"></i> <?= te('protecao_dados.intro.item4') ?></div></div><?php $epdNome = temaConfig('epd_nome', ''); $epdEmail = temaConfig('epd_email', '');
if ($epdNome !== '' || $epdEmail !== ''): /* 16/12/2026: contacto do EPD, nas Configurações gerais */ ?><p class="dpo-epd"><i class="bi bi-person-badge" aria-hidden="true"></i> Encarregado de Proteção de Dados: <?php if ($epdNome !== ''): ?><strong><?= htmlspecialchars($epdNome) ?></strong><?php endif; ?><?php if ($epdNome !== '' && $epdEmail !== ''): ?> · <?php endif; ?><?php if ($epdEmail !== ''): ?><a href="mailto:<?= htmlspecialchars($epdEmail) ?>"><?= htmlspecialchars($epdEmail) ?></a><?php endif; ?></p><?php endif; ?></div>
<?php /* etiquetas ligadas aos campos, * nos obrigatórios com a nota, erros junto a cada campo e o que foi escrito
         mantido depois de um erro (acessibilidade, 18/11/2026) */
$vDpo = fn(string $k): string => htmlspecialchars(trim((string)($_POST[$k] ?? '')), ENT_QUOTES, 'UTF-8'); ?>
<form method="POST" class="dpo-form"><?= campoAntiRobo('dpo') ?><h2><?= te('protecao_dados.formulario.titulo') ?></h2><?php if($erro): ?><div class="dpo-alert" role="alert"><?= htmlspecialchars($erro) ?></div><?php endif; ?><?= resumoErros($errosCampo, ['nome' => 'dpoNome', 'email' => 'dpoEmail', 'mensagem' => 'dpoMensagem', 'aceita_politica' => 'dpoAceita', 'autoriza_resposta' => 'dpoAutoriza']) ?><?= notaObrigatorios() ?><div><label for="dpoNome"><?= htmlspecialchars(rotuloTexto(tx('protecao_dados.formulario.nome'))) ?> <?= marcaObrigatorio() ?></label><input type="text" id="dpoNome" name="nome" autocomplete="name" value="<?= $vDpo('nome') ?>" required<?= erroAttrs($errosCampo, 'nome') ?>><?= erroCampo($errosCampo, 'nome') ?></div><div><label for="dpoEmail"><?= htmlspecialchars(rotuloTexto(tx('protecao_dados.formulario.email'))) ?> <?= marcaObrigatorio() ?></label><input type="email" id="dpoEmail" name="email" autocomplete="email" value="<?= $vDpo('email') ?>" required<?= erroAttrs($errosCampo, 'email') ?>><?= erroCampo($errosCampo, 'email') ?></div><div><label for="dpoMensagem"><?= htmlspecialchars(rotuloTexto(tx('protecao_dados.formulario.mensagem'))) ?> <?= marcaObrigatorio() ?></label><textarea id="dpoMensagem" name="mensagem" required<?= erroAttrs($errosCampo, 'mensagem') ?>><?= $vDpo('mensagem') ?></textarea><?= erroCampo($errosCampo, 'mensagem') ?></div><label class="dpo-check"><input type="checkbox" id="dpoAceita" name="aceita_politica" required<?= !empty($_POST['aceita_politica']) ? ' checked' : '' ?><?= erroAttrs($errosCampo, 'aceita_politica') ?>><span><?= te('protecao_dados.formulario.aceita_politica') ?> <?= marcaObrigatorio() ?></span></label><?= erroCampo($errosCampo, 'aceita_politica') ?><label class="dpo-check"><input type="checkbox" id="dpoAutoriza" name="autoriza_resposta" required<?= !empty($_POST['autoriza_resposta']) ? ' checked' : '' ?><?= erroAttrs($errosCampo, 'autoriza_resposta') ?>><span><?= te('protecao_dados.formulario.autoriza') ?> <?= marcaObrigatorio() ?></span></label><?= erroCampo($errosCampo, 'autoriza_resposta') ?><button class="dpo-btn" type="submit"><?= te('protecao_dados.formulario.botao') ?></button></form></div></div>
<div class="dpo-rights"><article class="dpo-right"><h3><i class="bi bi-file-earmark-text"></i> <?= te('protecao_dados.direitos.acesso_titulo') ?></h3><p><?= te('protecao_dados.direitos.acesso_texto') ?></p></article><article class="dpo-right"><h3><i class="bi bi-pencil"></i> <?= te('protecao_dados.direitos.retificacao_titulo') ?></h3><p><?= te('protecao_dados.direitos.retificacao_texto') ?></p></article><article class="dpo-right"><h3><i class="bi bi-trash"></i> <?= te('protecao_dados.direitos.limitacao_titulo') ?></h3><p><?= te('protecao_dados.direitos.limitacao_texto') ?></p></article></div>
</div></section></div>
<?php require_once "includes/footer.php"; ob_end_flush(); ?>
