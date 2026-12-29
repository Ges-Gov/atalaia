<?php
$adminPageTitle = "Subscritores da Newsletter";
$adminActive = "newsletter_subscritores";
require_once "includes/header.php";
require_once __DIR__ . "/../includes/newsletter.php";
require_once __DIR__ . "/../includes/validacao.php";

$erro = '';
$mensagem = '';

// 29/12/2026: inscrita pela GesGov fica logo ativa; inscrita pela Junta, a pessoa recebe um email e só fica ativa quando confirmar.
$frasePedido = function (string $r, string $email) use (&$mensagem, &$erro): void {
    if ($r === 'ativo') $mensagem = "Subscritor adicionado. Já está ativo.";
    elseif ($r === 'enviado') $mensagem = "Enviámos um email para $email. Fica ativo quando a pessoa confirmar.";
    elseif ($r === 'recente') $erro = "Já foi enviado um pedido de confirmação para $email há menos de uma hora. Espere pela resposta antes de repetir.";
    elseif ($r === 'ja') $erro = "Já existe um subscritor ativo com este email.";
    else $erro = "O email de confirmação para $email não foi enviado. Tente outra vez com «Reenviar pedido».";
};

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reenviar'])) {
    $st = $pdo->prepare("SELECT email FROM newsletter_subscribers WHERE id = ? AND pendente_desde IS NOT NULL");
    $st->execute([(int)$_POST['reenviar']]);
    $email = (string)$st->fetchColumn();
    if ($email !== '') $frasePedido(newsletterInscrever($pdo, $email, '', 'manual', false), $email);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['adicionar'])) {
    $email = trim($_POST['email'] ?? '');
    $nome = trim($_POST['nome'] ?? '');

    if (!emailValido($email)) {
        $erro = "Esse email não é válido ou o domínio não existe. Confirme se está bem escrito.";
    } else {
        $frasePedido(newsletterInscrever($pdo, $email, $nome, 'manual', isGesGov()), $email);
    }
}

if (isset($_GET['toggle'])) {
    // quem ainda não confirmou só a GesGov pode ativar
    $pdo->prepare("UPDATE newsletter_subscribers SET ativo = IF(ativo=1,0,1), pendente_desde = NULL WHERE id = ?" . (isGesGov() ? "" : " AND pendente_desde IS NULL"))->execute([(int) $_GET['toggle']]);
    header("Location: newsletter-subscritores.php");
    exit;
}

if (isset($_GET['apagar'])) {
    $pdo->prepare("DELETE FROM newsletter_subscribers WHERE id = ?")->execute([(int) $_GET['apagar']]);
    header("Location: newsletter-subscritores.php");
    exit;
}

$subscritores = $pdo->query("SELECT * FROM newsletter_subscribers ORDER BY criado_em DESC")->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="news-grid-sub" style="display:grid;grid-template-columns:minmax(0,1fr);gap:20px;align-items:start;">

    <div class="content-box" style="max-width:560px;">
        <h3>Adicionar subscritor</h3>
        <?php if ($mensagem): ?><div class="news-alert-sub ok"><?= htmlspecialchars($mensagem) ?></div><?php endif; ?>
        <?php if ($erro): ?><div class="news-alert-sub err"><?= htmlspecialchars($erro) ?></div><?php endif; ?>
        <form method="POST">
            <label>Nome (opcional)</label>
            <input type="text" name="nome">
            <label>Email *</label>
            <input type="email" name="email" required>
            <p class="news-nota-sub"><?= isGesGov() ? 'Com a conta da GesGov fica logo ativo, sem email de confirmação.' : 'A pessoa recebe um email para confirmar. Só depois começa a receber a newsletter.' ?></p>
            <button class="btn" type="submit" name="adicionar" value="1">Adicionar</button>
        </form>
    </div>

    <div class="table-box">
        <table>
            <tr>
                <th>Email</th>
                <th>Nome</th>
                <th>Origem</th>
                <th>Estado</th>
                <th>Desde</th>
                <th>Ações</th>
            </tr>
            <?php foreach ($subscritores as $s): ?>
                <tr>
                    <td><?= htmlspecialchars($s['email']) ?></td>
                    <td><?= htmlspecialchars($s['nome'] ?: '-') ?></td>
                    <td><?= $s['origem'] === 'site' ? 'Site' : 'Manual' ?></td>
                    <td>
                        <span class="estado-badge <?= $s['ativo'] ? 'estado-resolvido' : 'estado-arquivado' ?>">
                            <?= $s['ativo'] ? 'Ativo' : (!empty($s['pendente_desde']) ? 'Por confirmar' : 'Inativo') ?>
                        </span>
                    </td>
                    <td><?= date('d/m/Y', strtotime($s['criado_em'])) ?></td>
                    <td class="news-acoes-sub">
                        <?php if (!$s['ativo'] && !empty($s['pendente_desde'])): ?>
                            <form method="POST" class="news-form-sub"><button class="btn secondary" type="submit" name="reenviar" value="<?= (int) $s['id'] ?>">Reenviar pedido</button></form>
                        <?php endif; ?>
                        <?php if ($s['ativo'] || empty($s['pendente_desde']) || isGesGov()): ?>
                        <a class="btn secondary" href="?toggle=<?= (int) $s['id'] ?>"><?= $s['ativo'] ? 'Desativar' : 'Ativar' ?></a>
                        <?php endif; ?>
                        <a class="btn danger" href="?apagar=<?= (int) $s['id'] ?>" onclick="return confirm('Apagar este subscritor?')">Apagar</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($subscritores)): ?>
                <tr><td colspan="6">Ainda não há subscritores.</td></tr>
            <?php endif; ?>
        </table>
    </div>

</div>

<style>
.news-alert-sub{padding:12px 14px;border-radius:12px;margin-bottom:14px;font-weight:800;font-size:13px;}
.news-alert-sub.ok{background:#dcfce7;color:#166534;}
.news-alert-sub.err{background:#fee2e2;color:#991b1b;}
.news-nota-sub{margin:10px 0 14px;color:#64748b;font-size:13px;line-height:1.5;}
.table-box .news-form-sub{display:inline-block;margin:0;padding:0;border:0;background:none;box-shadow:none;}
.news-acoes-sub .btn{margin:3px 4px 3px 0;}
@media(max-width:1000px){.news-grid-sub{grid-template-columns:1fr!important;}}
</style>

<?php require_once "includes/footer.php"; ?>
