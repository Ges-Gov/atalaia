<?php
/**
 * Pedidos de proteção de dados (RGPD) — 16/12/2026, CORE.
 *
 * Os pedidos feitos na página pública «Proteção de Dados» (tabela dpo_pedidos) só se viam na área à parte
 * /dpo-admin/, com outro login, e a Junta não recebia aviso. Agora chegam por email à Junta e ao EPD
 * (protecao-dados.php) e tratam-se aqui, com a permissão da Junta Virtual: estado, notas internas e
 * mensagens ao requerente. As mensagens ficam em dpo_mensagens (o requerente vê-as em consultar-dpo.php
 * com o código) e seguem também por email. O RGPD dá um mês para responder (art. 12.º, n.º 3).
 * A /dpo-admin/ continua a funcionar e usa as mesmas tabelas.
 */
$adminPageTitle = "Pedidos de proteção de dados";
$adminActive = "pedidos_rgpd";
require_once "includes/header.php";
require_once __DIR__ . "/../includes/mail_helper.php";

if (!podeAceder('virtual')) {
    echo '<p>Sem permissão para ver os pedidos de proteção de dados.</p>';
    require_once "includes/footer.php";
    exit;
}

const RGPD_ESTADOS = ['recebido' => 'Recebido', 'em_analise' => 'Em análise', 'respondido' => 'Respondido', 'arquivado' => 'Arquivado'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'guardar') {
    $id = (int)($_POST['id'] ?? 0);
    $st = $pdo->prepare("SELECT * FROM dpo_pedidos WHERE id = ?");
    $st->execute([$id]);
    $p = $st->fetch(PDO::FETCH_ASSOC);
    if ($p) {
        $estadoNovo = array_key_exists($_POST['estado'] ?? '', RGPD_ESTADOS) ? $_POST['estado'] : $p['estado'];
        $notas = mb_substr(trim(str_replace("\r\n", "\n", (string)($_POST['observacoes_admin'] ?? ''))), 0, 5000);
        $mensagem = mb_substr(trim(str_replace("\r\n", "\n", (string)($_POST['mensagem'] ?? ''))), 0, 5000);
        $aviso = ['ok', 'Pedido ' . $p['codigo'] . ' guardado.'];
        if ($mensagem !== '') {
            $pdo->prepare("INSERT INTO dpo_mensagens (pedido_id, origem, mensagem) VALUES (?, 'dpo', ?)")->execute([$id, $mensagem]);
            if ($estadoNovo === 'recebido') $estadoNovo = 'em_analise';
            // por email ao requerente, com a ligação para ver o pedido no site
            $dom = (string)siteConfig('dominio', '');
            $base = preg_match('#^https?://#i', $dom) ? rtrim($dom, '/') : 'https://' . ($_SERVER['HTTP_HOST'] ?? '');
            $ligacao = $base . '/consultar-dpo.php?codigo=' . rawurlencode($p['codigo']);
            $nomeJunta = siteConfig('nome_site', 'Junta de Freguesia');
            $html = '<p>' . nl2br(htmlspecialchars($mensagem)) . '</p>'
                  . '<p>' . htmlspecialchars($nomeJunta) . '</p>'
                  . '<hr style="border:0;border-top:1px solid #e5e7eb;margin:24px 0">'
                  . '<p style="color:#64748b;font-size:13px">Pedido de proteção de dados ' . htmlspecialchars($p['codigo']) . ', de ' . date('d/m/Y', strtotime($p['criado_em']))
                  . '. Pode ver todas as mensagens do pedido em <a href="' . htmlspecialchars($ligacao) . '">' . htmlspecialchars($ligacao) . '</a>.</p>';
            $emailJunta = (string)siteConfig('email');
            $enviado = filter_var((string)$p['email'], FILTER_VALIDATE_EMAIL)
                && enviarEmailSistema($p['email'], 'Pedido de proteção de dados ' . $p['codigo'], $html, $emailJunta, remetenteJunta(), $emailJunta);
            $aviso = $enviado ? ['ok', 'Mensagem enviada por email a ' . $p['email'] . ' e guardada no pedido.']
                              : ['erro', 'A mensagem ficou guardada no pedido (o requerente vê-a no site com o código), mas o email não foi enviado: o envio de email do site não está a funcionar. Contacte o requerente por outro meio.'];
        }
        $pdo->prepare("UPDATE dpo_pedidos SET estado = ?, observacoes_admin = ? WHERE id = ?")->execute([$estadoNovo, $notas, $id]);
        $_SESSION['rgpd_aviso'] = $aviso;
    }
    header('Location: pedidos-rgpd.php' . (isset($_GET['todos']) ? '?todos=1' : '') . '#rgpd-' . $id);
    exit;
}

$todos = isset($_GET['todos']);
try {
    $pedidos = $pdo->query("SELECT * FROM dpo_pedidos " . ($todos ? "" : "WHERE estado IN ('recebido','em_analise') ") . "ORDER BY criado_em DESC LIMIT 300")->fetchAll(PDO::FETCH_ASSOC);
    $porTratar = (int)$pdo->query("SELECT COUNT(*) FROM dpo_pedidos WHERE estado IN ('recebido','em_analise')")->fetchColumn();
    $mensagens = [];
    if ($pedidos) {
        $ids = implode(',', array_map(fn($p) => (int)$p['id'], $pedidos));
        foreach ($pdo->query("SELECT * FROM dpo_mensagens WHERE pedido_id IN ($ids) ORDER BY criado_em ASC")->fetchAll(PDO::FETCH_ASSOC) as $m) $mensagens[$m['pedido_id']][] = $m;
    }
} catch (Throwable $e) {
    echo '<p>As tabelas dos pedidos de proteção de dados não existem neste site.</p>';
    require_once "includes/footer.php";
    exit;
}
$hoje = new DateTimeImmutable('today');
?>
<style>
.admin-main .table-box.rgpd-pedido,.table-box.rgpd-pedido{padding:18px 20px;margin-bottom:14px}
.rgpd-pedido.aberto{border-left:4px solid var(--cor-principal, #355F3A)}
.rgpd-topo{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:flex-start}
.rgpd-topo strong{font-size:16px}
.rgpd-quem{color:#475569;font-size:14px;margin-top:4px}
.rgpd-quando{text-align:right}
@media(max-width:600px){.rgpd-quando{text-align:left}}
.rgpd-pill{display:inline-block;margin-left:8px;font-size:12px;padding:2px 9px;border-radius:999px;background:#e2e8f0;color:#1e293b;font-weight:700}
.rgpd-pill.recebido{background:#dcfce7;color:#166534}.rgpd-pill.em_analise{background:#dbeafe;color:#1e3a8a}
.rgpd-prazo{font-size:13px;font-weight:700;color:#475569}
.rgpd-prazo.perto{color:#92400e}.rgpd-prazo.passou{color:#991b1b}
.rgpd-texto{white-space:pre-wrap;margin:12px 0;line-height:1.6}
.rgpd-msgs{display:grid;gap:8px;margin:0 0 12px}
.rgpd-msg{background:#f8fafc;border:1px solid #e5e7eb;border-radius:12px;padding:10px 14px}
.rgpd-msg small{color:#64748b}
.rgpd-notas{background:#fffbeb;border:1px solid #fde68a;border-radius:12px;padding:10px 14px;margin:0 0 12px;white-space:pre-wrap}
.rgpd-tratar > summary{list-style:none;display:inline-flex;align-items:center;gap:6px;cursor:pointer}
.rgpd-tratar > summary::-webkit-details-marker{display:none}
.admin-main .rgpd-form{margin:12px 0 0;padding:16px;background:#f8fafc;border:1px solid #e5e7eb;border-radius:14px;box-shadow:none;display:grid;gap:8px}
.rgpd-form textarea{min-height:110px}
.rgpd-form p{margin:0;color:#475569;font-size:14px}
.rgpd-aviso{padding:12px 16px;border-radius:12px;margin:12px 0;font-weight:700}
.rgpd-aviso.ok{background:#dcfce7;color:#166534}.rgpd-aviso.erro{background:#fee2e2;color:#991b1b}
</style>
<?php if (!empty($_SESSION['rgpd_aviso'])): [$tipoAviso, $textoAviso] = $_SESSION['rgpd_aviso']; unset($_SESSION['rgpd_aviso']); ?>
    <div class="rgpd-aviso <?= $tipoAviso === 'ok' ? 'ok' : 'erro' ?>" role="<?= $tipoAviso === 'ok' ? 'status' : 'alert' ?>"><?= htmlspecialchars($textoAviso) ?></div>
<?php endif; ?>

<p style="color:#475569;max-width:780px;">
    Pedidos feitos na página <a href="/protecao-dados.php" target="_blank" rel="noopener">Proteção de Dados</a> do site (acesso, retificação ou apagamento de dados pessoais).
    Cada pedido novo chega também por email à Junta<?= temaConfig('epd_email', '') !== '' ? ' e ao Encarregado de Proteção de Dados' : '' ?>.
    O RGPD dá <strong>um mês</strong> para responder. As mensagens que escrever aqui seguem por email para o requerente e ficam visíveis no site com o código do pedido.
</p>

<div class="admin-actions">
    <a class="btn <?= $todos ? 'secondary' : '' ?>" href="pedidos-rgpd.php">Por tratar (<?= $porTratar ?>)</a>
    <a class="btn <?= $todos ? '' : 'secondary' ?>" href="pedidos-rgpd.php?todos=1">Todos</a>
</div>

<?php if (!$pedidos): ?>
    <div class="table-box"><p style="padding:18px;margin:0;"><?= $todos ? 'Ainda não há pedidos de proteção de dados.' : 'Não há pedidos por tratar.' ?></p></div>
<?php endif; ?>

<?php foreach ($pedidos as $p):
    $aberto = in_array($p['estado'], ['recebido', 'em_analise'], true);
    $prazo = (new DateTimeImmutable(date('Y-m-d', strtotime($p['criado_em']))))->modify('+1 month');
    $dias = (int)$hoje->diff($prazo)->format('%r%a');
    $classePrazo = $dias < 0 ? 'passou' : ($dias <= 7 ? 'perto' : '');
    $idForm = 'rgpd' . (int)$p['id']; ?>
    <div class="table-box rgpd-pedido<?= $aberto ? ' aberto' : '' ?>" id="rgpd-<?= (int)$p['id'] ?>">
        <div class="rgpd-topo">
            <div>
                <strong><?= htmlspecialchars($p['codigo']) ?></strong>
                <span class="rgpd-pill <?= htmlspecialchars($p['estado']) ?>"><?= htmlspecialchars(RGPD_ESTADOS[$p['estado']] ?? $p['estado']) ?></span>
                <div class="rgpd-quem"><?= htmlspecialchars($p['nome']) ?> · <a href="mailto:<?= htmlspecialchars($p['email']) ?>"><?= htmlspecialchars($p['email']) ?></a></div>
            </div>
            <div class="rgpd-quando">
                <small style="color:#64748b;">Recebido a <?= date('d/m/Y H:i', strtotime($p['criado_em'])) ?></small><br>
                <?php if ($aberto): ?>
                    <span class="rgpd-prazo <?= $classePrazo ?>">Responder até <?= $prazo->format('d/m/Y') ?><?= $dias < 0 ? ' (prazo ultrapassado)' : ($dias === 0 ? ' (hoje)' : ' (' . $dias . ' dia' . ($dias === 1 ? '' : 's') . ')') ?></span>
                <?php endif; ?>
            </div>
        </div>
        <p class="rgpd-texto"><?= htmlspecialchars($p['mensagem']) ?></p>
        <?php if (!empty($mensagens[$p['id']])): ?>
            <div class="rgpd-msgs">
                <?php foreach ($mensagens[$p['id']] as $m): ?>
                    <div class="rgpd-msg"><strong><?= $m['origem'] === 'dpo' ? 'Resposta da Junta' : 'Requerente' ?></strong> <small><?= date('d/m/Y H:i', strtotime($m['criado_em'])) ?></small>
                        <div style="white-space:pre-wrap;margin-top:4px;"><?= htmlspecialchars($m['mensagem']) ?></div></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php if (trim((string)$p['observacoes_admin']) !== ''): ?>
            <div class="rgpd-notas"><strong>Notas internas:</strong> <?= htmlspecialchars($p['observacoes_admin']) ?></div>
        <?php endif; ?>
        <details class="rgpd-tratar">
            <summary class="btn"><i class="bi bi-pencil-square" aria-hidden="true"></i> Tratar o pedido</summary>
            <form method="post" class="rgpd-form" action="pedidos-rgpd.php<?= $todos ? '?todos=1' : '' ?>">
                <input type="hidden" name="acao" value="guardar">
                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                <label for="<?= $idForm ?>estado">Estado</label>
                <select id="<?= $idForm ?>estado" name="estado">
                    <?php foreach (RGPD_ESTADOS as $k => $rot): ?><option value="<?= $k ?>" <?= $p['estado'] === $k ? 'selected' : '' ?>><?= $rot ?></option><?php endforeach; ?>
                </select>
                <label for="<?= $idForm ?>msg">Mensagem para o requerente (opcional)</label>
                <p id="<?= $idForm ?>msgDica">Segue por email para <?= htmlspecialchars($p['email']) ?> e fica no pedido, no site. Vazio = não envia nada.</p>
                <textarea id="<?= $idForm ?>msg" name="mensagem" aria-describedby="<?= $idForm ?>msgDica"></textarea>
                <label for="<?= $idForm ?>notas">Notas internas (só no backoffice)</label>
                <textarea id="<?= $idForm ?>notas" name="observacoes_admin"><?= htmlspecialchars((string)$p['observacoes_admin']) ?></textarea>
                <div><button class="btn" type="submit"><i class="bi bi-check2" aria-hidden="true"></i> Guardar</button></div>
            </form>
        </details>
    </div>
<?php endforeach; ?>

<?php require_once "includes/footer.php"; ?>
