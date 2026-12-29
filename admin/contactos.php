<?php
$adminPageTitle = "Contactos";
$adminActive = "contactos";
require_once "includes/header.php";

$erro = '';
$sucesso = '';

function getContactosConfig($pdo) {
    $stmt = $pdo->query("SELECT * FROM contactos_pagina_config ORDER BY id ASC LIMIT 1");
    $config = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$config) {
        $pdo->query("INSERT INTO contactos_pagina_config (hero_titulo, hero_subtitulo, bloco_titulo, bloco_texto) VALUES ('Contactos', 'Informações úteis e contactos importantes.', 'Junta de Freguesia', 'Texto introdutório.')");
        $stmt = $pdo->query("SELECT * FROM contactos_pagina_config ORDER BY id ASC LIMIT 1");
        $config = $stmt->fetch(PDO::FETCH_ASSOC);
    }
    return $config;
}

// dias em que a Junta está fechada (29/12/2026): feriado municipal, tolerância de ponto, férias — includes/dias_fechados.php
require_once __DIR__ . '/../includes/dias_fechados.php';
$errosFechados = [];
$linhasFechados = null;   // o que foi escrito, quando há um erro

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = $_POST['acao'] ?? '';

    if ($acao === 'dias_fechados') {
        $campo = fn(string $k): array => is_array($_POST[$k] ?? null) ? $_POST[$k] : [];
        [$certas, $errosFechados] = diasFechadosDoFormulario($campo('fe_de'), $campo('fe_ate'), $campo('fe_motivo'), $campo('fe_repete'));
        if ($errosFechados) {
            $linhasFechados = [];
            foreach (array_keys($campo('fe_de')) as $i) {
                $l = ['de' => (string)$campo('fe_de')[$i], 'ate' => (string)($campo('fe_ate')[$i] ?? ''), 'motivo' => (string)($campo('fe_motivo')[$i] ?? ''), 'anual' => ['data' => true, 'pascoa' => 'pascoa'][(string)($campo('fe_repete')[$i] ?? '')] ?? false];
                if ($l['de'] . $l['ate'] . $l['motivo'] !== '') $linhasFechados[] = $l;
            }
        } else {
            if ($certas) {
                $pdo->prepare("INSERT INTO textos_site (chave, valor, atualizado_por) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor), atualizado_por = VALUES(atualizado_por)")
                    ->execute([DIAS_FECHADOS_CHAVE, json_encode($certas, JSON_UNESCAPED_UNICODE), $_SESSION['admin_id'] ?? null]);
            } else {
                $pdo->prepare("DELETE FROM textos_site WHERE chave = ?")->execute([DIAS_FECHADOS_CHAVE]);
            }
            $_SESSION['aviso_admin'] = 'Dias fechados guardados. O site já conta com eles.';
            header('Location: contactos.php#dias-fechados');
            exit;
        }
    }

    if ($acao === 'config') {
        $id = (int)($_POST['id'] ?? 0);
        $hero_kicker = trim($_POST['hero_kicker'] ?? '');
        $hero_titulo = trim($_POST['hero_titulo'] ?? '');
        $hero_subtitulo = trim($_POST['hero_subtitulo'] ?? '');
        $bloco_titulo = trim($_POST['bloco_titulo'] ?? '');
        $bloco_texto = trim($_POST['bloco_texto'] ?? '');
        $mapa_embed = trim($_POST['mapa_embed'] ?? '');
        $horario_titulo = trim($_POST['horario_titulo'] ?? '');
        // horário da Junta em campos (dias, manhã, tarde, nota) → texto que o site lê (02/11/2026)
        $minutos = fn(string $v): ?int => preg_match('/^(\d{1,2}):(\d{2})$/', trim($v), $m) ? (int)$m[1] * 60 + (int)$m[2] : null;
        $horas = fn(int $min): string => sprintf('%02dh%02d', intdiv($min, 60), $min % 60);
        $diasRotulo = ['1-5' => 'Segunda a sexta-feira', '1-6' => 'Segunda a sábado', '1-7' => 'Todos os dias'][$_POST['hor_dias'] ?? ''] ?? 'Segunda a sexta-feira';
        [$mi, $mf, $ti, $tf] = array_map(fn($k) => $minutos((string)($_POST[$k] ?? '')), ['hor_m_ini', 'hor_m_fim', 'hor_t_ini', 'hor_t_fim']);
        $nota = trim(preg_replace('/\s+/', ' ', (string)($_POST['hor_nota'] ?? '')), " .;");
        $erroHorario = '';
        if ($mi === null && $mf === null && $ti === null && $tf === null) {
            $horario_junta = $nota;   // sem horas: só a nota (o indicador «Aberto/Fechado» não aparece)
        } elseif ($mi === null || $mf === null || $mi >= $mf) {
            $erroHorario = 'Indique a hora de abertura e de fecho da manhã (a de fecho depois da de abertura).';
        } elseif (($ti === null) !== ($tf === null) || ($ti !== null && ($ti < $mf || $ti >= $tf))) {
            $erroHorario = 'A tarde precisa das duas horas, depois do fecho da manhã (ou deixe as duas vazias para horário contínuo).';
        } else {
            $horario_junta = $diasRotulo . ': ' . $horas($mi) . '-' . $horas($mf) . ($ti !== null ? ' e ' . $horas($ti) . '-' . $horas($tf) : '') . ($nota !== '' ? '. ' . $nota : '');
        }
        $horario_texto = $horario_junta ?? '';   // 02/11/2026: um só horário (configuracoes_site.horario); este fica igual por compatibilidade

        if (!$hero_titulo) {
            $erro = "O título principal é obrigatório.";
        } elseif ($erroHorario) {
            $erro = "Horário de atendimento: " . $erroHorario;
        } else {
            $stmt = $pdo->prepare("UPDATE contactos_pagina_config SET hero_kicker=?, hero_titulo=?, hero_subtitulo=?, bloco_titulo=?, bloco_texto=?, mapa_embed=?, horario_titulo=?, horario_texto=?, atualizado_em=NOW() WHERE id=?");
            $stmt->execute([$hero_kicker,$hero_titulo,$hero_subtitulo,$bloco_titulo,$bloco_texto,$mapa_embed,$horario_titulo,$horario_texto,$id]);
            $pdo->prepare("UPDATE configuracoes_site SET horario = ?")->execute([$horario_junta]);
            $sucesso = "Conteúdo principal atualizado.";
        }
    }

    if ($acao === 'contacto') {
        $id = (int)($_POST['id'] ?? 0);
        $nome = trim($_POST['nome'] ?? '');
        $categoria = trim($_POST['categoria'] ?? '');
        $telefone = trim($_POST['telefone'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $morada = trim($_POST['morada'] ?? '');
        $horario = trim($_POST['horario'] ?? '');
        $descricao = trim($_POST['descricao'] ?? '');
        $icone = trim($_POST['icone'] ?? '');
        $ordem = (int)($_POST['ordem'] ?? 0);
        $destaque = isset($_POST['destaque']) ? 1 : 0;
        $ativo = isset($_POST['ativo']) ? 1 : 0;

        if (!$nome) {
            $erro = "O nome do contacto é obrigatório.";
        } else {
            if ($id > 0) {
                $stmt = $pdo->prepare("UPDATE contactos_uteis SET nome=?, categoria=?, telefone=?, email=?, morada=?, horario=?, descricao=?, icone=?, ordem=?, destaque=?, ativo=?, atualizado_em=NOW() WHERE id=?");
                $stmt->execute([$nome,$categoria,$telefone,$email,$morada,$horario,$descricao,$icone,$ordem,$destaque,$ativo,$id]);
                $sucesso = "Contacto atualizado.";
            } else {
                $stmt = $pdo->prepare("INSERT INTO contactos_uteis (nome, categoria, telefone, email, morada, horario, descricao, icone, ordem, destaque, ativo) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$nome,$categoria,$telefone,$email,$morada,$horario,$descricao,$icone,$ordem,$destaque,$ativo]);
                $sucesso = "Contacto criado.";
            }
        }
    }
}

if (isset($_GET['apagar'])) {
    $stmt = $pdo->prepare("DELETE FROM contactos_uteis WHERE id=?");
    $stmt->execute([(int)$_GET['apagar']]);
    header("Location: contactos.php");
    exit;
}

if (isset($_GET['toggle'])) {
    $stmt = $pdo->prepare("UPDATE contactos_uteis SET ativo=IF(ativo=1,0,1), atualizado_em=NOW() WHERE id=?");
    $stmt->execute([(int)$_GET['toggle']]);
    header("Location: contactos.php");
    exit;
}

$config = getContactosConfig($pdo);

// horário da Junta: um só, em configuracoes_site.horario (02/11/2026) — e o que o site percebe dele
$horarioJunta = (string)($pdo->query("SELECT horario FROM configuracoes_site LIMIT 1")->fetchColumn() ?: '');
require_once __DIR__ . '/../includes/hoje.php';
// os campos do formulário a partir do texto guardado (dias, manhã, tarde e o resto como nota)
$hj = horarioJunta($horarioJunta);
$hhmm = fn(?int $min): string => $min === null ? '' : sprintf('%02d:%02d', intdiv($min, 60), $min % 60);
$horCampos = ['dias' => '1-5', 'm_ini' => '', 'm_fim' => '', 't_ini' => '', 't_fim' => '', 'nota' => $horarioJunta];
if ($hj !== null) {
    $horCampos['dias'] = count($hj['dias']) === 7 ? '1-7' : (count($hj['dias']) === 6 ? '1-6' : '1-5');
    [$horCampos['m_ini'], $horCampos['m_fim']] = [$hhmm($hj['intervalos'][0][0]), $hhmm($hj['intervalos'][0][1])];
    if (isset($hj['intervalos'][1])) [$horCampos['t_ini'], $horCampos['t_fim']] = [$hhmm($hj['intervalos'][1][0]), $hhmm($hj['intervalos'][1][1])];
    preg_match_all('/\d{1,2}\s*[h:]\s*\d{0,2}/u', $horarioJunta, $mm, PREG_OFFSET_CAPTURE);
    $ultimo = end($mm[0]);
    $resto = trim(substr($horarioJunta, $ultimo[1] + strlen($ultimo[0])), " .;,)(-–—");
    $horCampos['nota'] = preg_match('/^(para (o )?almo[cç]o)?$/iu', $resto) ? '' : $resto;
}

$editar = null;
if (isset($_GET['editar'])) {
    $stmt = $pdo->prepare("SELECT * FROM contactos_uteis WHERE id=?");
    $stmt->execute([(int)$_GET['editar']]);
    $editar = $stmt->fetch(PDO::FETCH_ASSOC);
}

$contactos = $pdo->query("SELECT * FROM contactos_uteis ORDER BY destaque DESC, ordem ASC, nome ASC")->fetchAll(PDO::FETCH_ASSOC);

$total = count($contactos);
$ativos = 0;
$destaques = 0;
$categorias = [];
foreach ($contactos as $c) {
    if ($c['ativo']) $ativos++;
    if ($c['destaque']) $destaques++;
    $cat = trim($c['categoria'] ?? '');
    if ($cat !== '') $categorias[$cat] = true;
}
?>

<style>
.contactadmin-hero{background:linear-gradient(135deg,#242A30,#11151B);color:white;border-radius:30px;padding:30px;margin-bottom:24px;box-shadow:0 22px 60px rgba(15,23,42,.18);display:grid;grid-template-columns:1fr auto;gap:20px;align-items:center}
.contactadmin-hero h2{margin:8px 0;font-size:34px}.contactadmin-hero p{margin:0;color:#dbeafe}
.contact-kicker{display:inline-flex;background:rgb(var(--ouro-rgb, 240 180 41) / .16);border:1px solid rgb(var(--ouro-rgb, 240 180 41) / .35);color:var(--ouro-claro, #f8d77a);padding:8px 13px;border-radius:999px;font-size:12px;font-weight:900;text-transform:uppercase}
.contact-kpis{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-bottom:24px}
.contact-kpi,.contact-card-admin{background:white;border:1px solid #e5e7eb;border-radius:24px;padding:20px;box-shadow:0 14px 34px rgba(15,23,42,.06)}
.contact-kpi strong{font-size:32px;color:#11151B;display:block}.contact-kpi span{color:#64748b;font-weight:900}
.contact-grid-admin{display:grid;grid-template-columns:1fr 1fr;gap:24px;align-items:start}
.contact-card-admin h3{margin:0 0 16px;color:#11151B;font-size:24px}
.contact-form{display:grid;gap:14px;background:none;padding:0;box-shadow:none;border-radius:0}.contact-form label{font-weight:900;color:#11151B;font-size:13px}
.contact-form input,.contact-form textarea{width:100%;box-sizing:border-box;border:1px solid #dbe4ee;background:#f8fafc;color:#11151B;border-radius:15px;min-height:48px;padding:0 14px;font-weight:800}
.contact-form textarea{min-height:110px;padding:14px;line-height:1.6}
.contact-form-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.contact-checks,.contact-actions{display:flex;gap:8px;flex-wrap:wrap}
.contact-checks label{display:flex;align-items:center;gap:8px;background:#f8fafc;border:1px solid #e5e7eb;padding:10px 12px;border-radius:14px}.contact-checks input{width:auto;min-height:auto}
.contact-alert{padding:14px 16px;border-radius:16px;margin-bottom:16px;font-weight:900}.contact-alert.ok{background:#dcfce7;color:#166534}.contact-alert.err{background:#fee2e2;color:#991b1b}
.contact-row{background:#f8fafc;border:1px solid #e5e7eb;border-radius:18px;padding:14px;display:grid;grid-template-columns:54px 1fr auto;gap:14px;align-items:center;margin-bottom:12px}
.contact-icon-admin{width:54px;height:54px;border-radius:16px;background:#242A30;color:white;display:grid;place-items:center;font-size:24px}
.contact-row h4{margin:0 0 5px;color:#11151B}.contact-row p{margin:0;color:#64748b;font-weight:800;font-size:13px}
.badge{display:inline-flex;padding:5px 8px;border-radius:999px;background:#eef2ff;color:#242A30;font-size:11px;font-weight:900;margin-right:5px}.badge.off{background:#fee2e2;color:#991b1b}.badge.gold{background:var(--ouro-fundo, #fef3c7);color:var(--ouro-texto, #92400e)}
@media(max-width:1100px){.contact-grid-admin,.contactadmin-hero{grid-template-columns:1fr}.contact-kpis{grid-template-columns:1fr 1fr}.contact-row{grid-template-columns:1fr}}
@media(max-width:700px){.contact-kpis,.contact-form-grid{grid-template-columns:1fr}}
.horario-junta{border:1px solid #e2e8f0;border-radius:14px;padding:14px 16px;margin:12px 0;display:grid;gap:10px}
.horario-junta legend{font-weight:700;padding:0 6px}
.horario-junta__linha{display:flex;flex-wrap:wrap;align-items:center;gap:8px 16px}
.horario-junta__linha > span{min-width:60px;font-weight:600}
.horario-junta__linha label{display:inline-flex;align-items:center;gap:6px;margin:0;font-weight:400}
.horario-junta__linha input[type=time]{width:auto;min-width:110px}
.horario-junta__linha small{color:#64748b}
.dias-fechados__linha{display:grid;grid-template-columns:160px 160px minmax(150px,1fr) 250px auto;gap:10px 12px;align-items:end;padding:12px 0;border-bottom:1px solid #e5e7eb}
.dias-fechados__linha :is(input,select){width:100%;box-sizing:border-box;height:48px;margin:0}
.dias-fechados__linha select{padding-right:34px;text-overflow:ellipsis}
.dias-fechados__linha[hidden]{display:none}
.dias-fechados__linha label{display:block;margin:0 0 5px}
.dias-fechados__limpar{display:inline-flex;align-items:center;justify-content:center;gap:6px;min-height:48px;padding:0 14px;border:1px solid #dbe4ee;border-radius:15px;background:#fff;color:#991b1b;font:inherit;font-weight:700;cursor:pointer}
.dias-fechados__limpar:hover{background:#fef2f2}
.dias-fechados__proximos{margin:0;color:#475569}
.dias-fechados__form{grid-template-columns:minmax(0,1fr)}
@media(max-width:1250px){.dias-fechados__linha{grid-template-columns:repeat(2,minmax(0,1fr))}.dias-fechados__motivo{grid-column:1/-1}}
@media(max-width:560px){.dias-fechados__linha{grid-template-columns:minmax(0,1fr)}}
</style>

<div class="contactadmin-hero">
    <div><span class="contact-kicker">Centro de Contactos</span><h2>Contactos</h2><p>Gerir página pública, contactos úteis, categorias, mapa e horários.</p></div>
    <a class="btn" href="../contactos.php" target="_blank">Ver página pública</a>
</div>

<div class="contact-kpis">
    <div class="contact-kpi"><strong><?= (int)$total ?></strong><span>Total contactos</span></div>
    <div class="contact-kpi"><strong><?= (int)$ativos ?></strong><span>Ativos</span></div>
    <div class="contact-kpi"><strong><?= (int)$destaques ?></strong><span>Destaques</span></div>
    <div class="contact-kpi"><strong><?= (int)count($categorias) ?></strong><span>Categorias</span></div>
</div>

<?php if ($sucesso): ?><div class="contact-alert ok"><?= htmlspecialchars($sucesso) ?></div><?php endif; ?>
<?php if ($erro): ?><div class="contact-alert err"><?= htmlspecialchars($erro) ?></div><?php endif; ?>

<div class="contact-card-admin" style="margin-bottom:24px;">
    <h3>Conteúdo principal da página</h3>
    <form method="POST" class="contact-form">
        <input type="hidden" name="acao" value="config">
        <input type="hidden" name="id" value="<?= (int)$config['id'] ?>">
        <div class="contact-form-grid">
            <div><label>Kicker</label><input type="text" name="hero_kicker" value="<?= htmlspecialchars($config['hero_kicker'] ?? '') ?>"></div>
            <div><label>Título principal *</label><input type="text" name="hero_titulo" value="<?= htmlspecialchars($config['hero_titulo'] ?? '') ?>" required></div>
        </div>
        <div><label>Subtítulo do hero</label><textarea name="hero_subtitulo"><?= htmlspecialchars($config['hero_subtitulo'] ?? '') ?></textarea></div>
        <div class="contact-form-grid">
            <div><label>Título bloco institucional</label><input type="text" name="bloco_titulo" value="<?= htmlspecialchars($config['bloco_titulo'] ?? '') ?>"></div>
            <div><label>Texto bloco institucional</label><textarea name="bloco_texto"><?= htmlspecialchars($config['bloco_texto'] ?? '') ?></textarea></div>
        </div>
        <div class="contact-form-grid">
            <div><label>Título horário</label><input type="text" name="horario_titulo" value="<?= htmlspecialchars($config['horario_titulo'] ?? '') ?>"></div>
            <div><label for="horDias">Dias de atendimento</label>
                <select id="horDias" name="hor_dias">
                    <?php foreach (['1-5' => 'Segunda a sexta-feira', '1-6' => 'Segunda a sábado', '1-7' => 'Todos os dias'] as $v => $r): ?>
                        <option value="<?= $v ?>"<?= $horCampos['dias'] === $v ? ' selected' : '' ?>><?= $r ?></option>
                    <?php endforeach; ?>
                </select></div>
        </div>
        <fieldset class="horario-junta" id="horario-junta">
            <legend>Horário de atendimento da Junta</legend>
            <div class="horario-junta__linha"><span>Manhã</span>
                <label>abre às <input type="time" name="hor_m_ini" value="<?= $horCampos['m_ini'] ?>"></label>
                <label>fecha às <input type="time" name="hor_m_fim" value="<?= $horCampos['m_fim'] ?>"></label></div>
            <div class="horario-junta__linha"><span>Tarde</span>
                <label>abre às <input type="time" name="hor_t_ini" value="<?= $horCampos['t_ini'] ?>"></label>
                <label>fecha às <input type="time" name="hor_t_fim" value="<?= $horCampos['t_fim'] ?>"></label>
                <small>vazio = horário contínuo</small></div>
            <div><label for="horNota">Nota (opcional, sem horas)</label><input id="horNota" type="text" name="hor_nota" maxlength="160" placeholder="Ex.: Encerra aos feriados" value="<?= htmlspecialchars($horCampos['nota']) ?>"></div>
            <small class="contact-ajuda">É o <strong>único sítio</strong> onde se muda o horário: vale para o rodapé, a página inicial, a página de Contactos e o indicador «Aberto/Fechado».
                <?php if ($horarioJunta !== ''): ?><br>No site aparece: <strong><?= htmlspecialchars($horarioJunta) ?></strong><?php endif; ?></small>
        </fieldset>
        <div><label>Google Maps iframe/embed</label><textarea name="mapa_embed" placeholder="<iframe ...></iframe>"><?= htmlspecialchars($config['mapa_embed'] ?? '') ?></textarea></div>
        <div class="contact-actions"><button class="btn" type="submit">Guardar conteúdo principal</button></div>
    </form>
</div>

<?php
$linhasFe = $linhasFechados ?? diasFechadosDaJunta();
$linhasFe[] = ['de' => '', 'ate' => '', 'motivo' => '', 'anual' => false];   // há sempre uma linha livre
$proximosFe = diasFechadosProximos(60);
?>
<div class="contact-card-admin" id="dias-fechados" style="margin-bottom:24px;">
    <h3>Dias em que a Junta está fechada</h3>
    <p>Feriado municipal, tolerância de ponto, férias. Os feriados nacionais já estão incluídos. Nestes dias o site diz «Fechado», não aceita marcações de atendimento e avisa na página de Contactos.</p>
    <?php foreach ($errosFechados as $e): ?><div class="contact-alert err" role="alert"><?= htmlspecialchars($e) ?></div><?php endforeach; ?>
    <form method="POST" action="contactos.php#dias-fechados" class="contact-form dias-fechados__form">
        <input type="hidden" name="acao" value="dias_fechados">
        <div id="feLinhas">
            <?php foreach (array_values($linhasFe) as $i => $l): ?>
            <div class="dias-fechados__linha">
                <div><label for="feDe<?= $i ?>">Primeiro dia</label><input id="feDe<?= $i ?>" type="date" name="fe_de[<?= $i ?>]" value="<?= htmlspecialchars($l['de']) ?>"></div>
                <div><label for="feAte<?= $i ?>">Último dia</label><input id="feAte<?= $i ?>" type="date" name="fe_ate[<?= $i ?>]" value="<?= $l['ate'] !== $l['de'] ? htmlspecialchars($l['ate']) : '' ?>"></div>
                <div class="dias-fechados__motivo"><label for="feMotivo<?= $i ?>">Motivo (aparece no site)</label><input id="feMotivo<?= $i ?>" type="text" name="fe_motivo[<?= $i ?>]" placeholder="Ex.: Feriado municipal" value="<?= htmlspecialchars($l['motivo']) ?>"></div>
                <div><label for="feRepete<?= $i ?>">Repete-se</label><select id="feRepete<?= $i ?>" name="fe_repete[<?= $i ?>]">
                    <?php foreach (['' => 'Só desta vez', 'data' => 'Todos os anos, neste dia', 'pascoa' => 'Conforme a Páscoa'] as $v => $r): ?>
                    <option value="<?= $v ?>"<?= $v === ($l['anual'] === 'pascoa' ? 'pascoa' : ($l['anual'] ? 'data' : '')) ? ' selected' : '' ?>><?= $r ?></option>
                    <?php endforeach; ?>
                </select></div>
                <button type="button" class="dias-fechados__limpar" data-fe-limpar><i class="bi bi-x-lg" aria-hidden="true"></i> Retirar</button>
            </div>
            <?php endforeach; ?>
        </div>
        <small class="contact-ajuda">Se for só um dia, deixe o último dia vazio. «Conforme a Páscoa» serve para a segunda-feira de Páscoa, a Quinta-feira da Ascensão ou o Carnaval: escreva a data de um ano e o site calcula as dos seguintes. Depois de retirar ou acrescentar, carregue em «Guardar dias fechados».</small>
        <p class="dias-fechados__proximos"><strong>Nos próximos dois meses:</strong> <?= $proximosFe ? htmlspecialchars(diasFechadosTexto($proximosFe)) : 'nenhum dia fechado' ?>.</p>
        <div class="contact-actions"><button class="btn" type="submit">Guardar dias fechados</button><button class="btn secondary" type="button" id="feMais"><i class="bi bi-plus-lg" aria-hidden="true"></i> Acrescentar linha</button></div>
    </form>
</div>
<script>
(function () {
    var caixa = document.getElementById('feLinhas'), n = caixa.children.length;
    caixa.addEventListener('click', function (e) {
        var b = e.target.closest('[data-fe-limpar]');
        if (!b) return;
        var linha = b.closest('.dias-fechados__linha');
        linha.querySelectorAll('input, select').forEach(function (i) { i.value = ''; });
        // a linha vazia não é guardada; esconde-se, menos quando é a última à vista
        if (caixa.querySelectorAll('.dias-fechados__linha:not([hidden])').length > 1) { linha.hidden = true; document.getElementById('feMais').focus(); }
        else linha.querySelector('input').focus();
        caixa.dispatchEvent(new Event('input', { bubbles: true }));   // o aviso «Tem alterações por guardar»
    });
    document.getElementById('feMais').addEventListener('click', function () {
        var nova = caixa.lastElementChild.cloneNode(true), k = n++;
        nova.hidden = false;
        nova.querySelectorAll('input, select').forEach(function (i) {
            i.name = i.name.replace(/\[\d+\]/, '[' + k + ']');
            if (i.id) i.id = i.id.replace(/\d+$/, k);
            i.value = '';
        });
        nova.querySelectorAll('label[for]').forEach(function (l) { l.htmlFor = l.htmlFor.replace(/\d+$/, k); });
        caixa.appendChild(nova);
        nova.querySelector('input').focus();
    });
})();
</script>

<div class="contact-grid-admin">
    <div class="contact-card-admin">
        <h3><?= $editar ? 'Editar contacto' : 'Novo contacto' ?></h3>
        <form method="POST" class="contact-form" enctype="multipart/form-data">
            <input type="hidden" name="acao" value="contacto">
            <input type="hidden" name="id" value="<?= htmlspecialchars($editar['id'] ?? 0) ?>">
            <div><label>Nome *</label><input type="text" name="nome" value="<?= htmlspecialchars($editar['nome'] ?? '') ?>" required></div>
            <div class="contact-form-grid">
                <div><label>Categoria</label><input type="text" name="categoria" placeholder="Ex: Saúde, Segurança, Institucional" value="<?= htmlspecialchars($editar['categoria'] ?? '') ?>"></div>
                <div><label>Ícone (classe Bootstrap)</label><input type="text" name="icone" placeholder="Ex: bi-telephone" value="<?= htmlspecialchars($editar['icone'] ?? '') ?>"></div>
            </div>
            <div class="contact-form-grid">
                <div><label>Telefone</label><input type="text" name="telefone" value="<?= htmlspecialchars($editar['telefone'] ?? '') ?>"></div>
                <div><label>Email</label><input type="email" name="email" value="<?= htmlspecialchars($editar['email'] ?? '') ?>"></div>
            </div>
            <div><label>Morada</label><textarea name="morada"><?= htmlspecialchars($editar['morada'] ?? '') ?></textarea></div>
            <div><label>Horário</label><textarea name="horario"><?= htmlspecialchars($editar['horario'] ?? '') ?></textarea></div>
            <div><label>Descrição</label><textarea name="descricao"><?= htmlspecialchars($editar['descricao'] ?? '') ?></textarea></div>
            <div>
                <label>Fotografia de capa do cartão <small style="font-weight:400;color:#64748b;">(opcional — de preferência uma foto real do local; horizontal, pelo menos 1200 px)</small></label>
                <?php if (!empty($editar['imagem'])): ?>
                    <p style="display:flex;gap:12px;align-items:center;margin:4px 0 8px;"><img src="/assets/img/<?= htmlspecialchars($editar['imagem']) ?>" alt="" style="width:160px;height:90px;object-fit:cover;border-radius:10px;border:1px solid #e2e8f0;">
                    <label style="display:flex;gap:6px;align-items:center;font-weight:500;"><input type="checkbox" name="remover_imagem" value="1" style="width:auto;margin:0;"> Retirar a fotografia</label></p>
                <?php endif; ?>
                <input type="file" name="imagem" accept="image/jpeg,image/png,image/webp">
            </div>
            <div><label>Ordem</label><input type="number" name="ordem" value="<?= htmlspecialchars($editar['ordem'] ?? 0) ?>"></div>
            <div class="contact-checks">
                <label><input type="checkbox" name="destaque" <?= !empty($editar['destaque']) ? 'checked' : '' ?>> Destaque</label>
                <label><input type="checkbox" name="ativo" <?= !isset($editar['ativo']) || !empty($editar['ativo']) ? 'checked' : '' ?>> Ativo</label>
            </div>
            <div class="contact-actions">
                <button class="btn" type="submit"><?= $editar ? 'Guardar contacto' : 'Criar contacto' ?></button>
                <?php if ($editar): ?><a class="btn secondary" href="contactos.php">Cancelar</a><?php endif; ?>
            </div>
        </form>
    </div>

    <div class="contact-card-admin">
        <h3>Contactos existentes</h3>
        <?php foreach($contactos as $c): ?>
            <div class="contact-row">
                <div class="contact-icon-admin"><i class="bi <?= htmlspecialchars(!empty($c['icone']) ? $c['icone'] : 'bi-telephone') ?>"></i></div>
                <div>
                    <h4><?= htmlspecialchars($c['nome']) ?></h4>
                    <p>
                        <?php if(!empty($c['categoria'])): ?><span class="badge"><?= htmlspecialchars($c['categoria']) ?></span><?php endif; ?>
                        <?php if(!empty($c['telefone'])): ?><span class="badge"><?= htmlspecialchars($c['telefone']) ?></span><?php endif; ?>
                        <?php if(!empty($c['email'])): ?><span class="badge"><?= htmlspecialchars($c['email']) ?></span><?php endif; ?>
                        <?php if(!$c['ativo']): ?><span class="badge off">Inativo</span><?php endif; ?>
                        <?php if($c['destaque']): ?><span class="badge gold">Destaque</span><?php endif; ?>
                    </p>
                </div>
                <div class="contact-actions">
                    <a class="btn secondary" href="contactos.php?editar=<?= (int)$c['id'] ?>">Editar</a>
                    <a class="btn secondary" href="contactos.php?toggle=<?= (int)$c['id'] ?>"><?= $c['ativo'] ? 'Ocultar' : 'Mostrar' ?></a>
                    <a class="btn danger" href="contactos.php?apagar=<?= (int)$c['id'] ?>" onclick="return confirm('Apagar este contacto?')">Apagar</a>
                </div>
            </div>
        <?php endforeach; ?>
        <?php if(empty($contactos)): ?><p>Ainda não existem contactos.</p><?php endif; ?>
    </div>
</div>

<?php require_once "includes/footer.php"; ?>
