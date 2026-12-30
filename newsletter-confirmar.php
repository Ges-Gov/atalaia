<?php
/**
 * Confirmar a inscrição na newsletter (CORE, 29/12/2026) — a ligação que vai no email de confirmação.
 * Abrir a página não confirma: alguns programas de email abrem sozinhos as ligações para as verificar.
 * Só o botão (POST) confirma.
 */
require_once __DIR__ . "/includes/header.php";
require_once __DIR__ . "/includes/newsletter.php";

$nlId = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
$nlMarca = (string)($_POST['m'] ?? $_GET['m'] ?? '');
$nlPessoa = newsletterPedidoValido($pdo, $nlId, $nlMarca);
if (!$nlPessoa) {
    $nlEstado = 'invalida';
} elseif ((int)$nlPessoa['ativo'] === 1) {
    $nlEstado = 'ativa';
} elseif ($nlPessoa['pendente_desde'] === null) {
    $nlEstado = 'invalida';   // desativada depois de confirmada: a ligação antiga não a volta a ligar
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pdo->prepare("UPDATE newsletter_subscribers SET ativo = 1, pendente_desde = NULL, confirmado_em = NOW() WHERE id = ?")->execute([$nlId]);
    $nlEstado = 'ativa';
} else {
    $nlEstado = 'confirmar';
}
?>
<style>
.nlc-page{padding:80px 0}
.nlc-card{max-width:680px;margin:auto;background:#fff;border:1px solid #e5e7eb;border-radius:26px;box-shadow:0 18px 50px rgba(15,23,42,.08);padding:36px}
.nlc-card h1{color:#11151B;font-size:clamp(28px,4vw,40px);line-height:1.15;margin:0 0 14px}
.nlc-card p{color:#334155;font-size:17px;line-height:1.7;margin:0 0 22px;overflow-wrap:anywhere}
.nlc-btn{display:inline-flex;align-items:center;justify-content:center;min-height:52px;padding:0 24px;border:0;border-radius:16px;background:var(--cor-secundaria);color:var(--cor-secundaria-texto,#11151B);font:inherit;font-weight:900;text-decoration:none;cursor:pointer}
@media(max-width:600px){.nlc-page{padding:40px 0}.nlc-card{padding:26px 22px}.nlc-btn{width:100%}}
</style>
<div class="nlc-page"><div class="container"><div class="nlc-card">
<?php if ($nlEstado === 'confirmar'): ?>
    <h1>Confirmar a inscrição</h1>
    <p>Carregue no botão para começar a receber a newsletter em <strong><?= htmlspecialchars($nlPessoa['email']) ?></strong>.</p>
    <form method="POST" action="/newsletter-confirmar.php">
        <input type="hidden" name="id" value="<?= $nlId ?>">
        <input type="hidden" name="m" value="<?= htmlspecialchars($nlMarca) ?>">
        <button class="nlc-btn" type="submit">Confirmar</button>
    </form>
<?php elseif ($nlEstado === 'ativa'): ?>
    <h1>Inscrição confirmada</h1>
    <p role="status">Vai passar a receber a newsletter em <strong><?= htmlspecialchars($nlPessoa['email']) ?></strong>.</p>
    <a class="nlc-btn" href="/">Ir para a página inicial</a>
<?php else: ?>
    <h1>Esta ligação já não serve</h1>
    <p>As ligações de confirmação duram 30 dias. Para se inscrever, escreva outra vez o seu email no fundo de qualquer página do site.</p>
    <a class="nlc-btn" href="/">Ir para a página inicial</a>
<?php endif; ?>
</div></div></div>
<?php require_once __DIR__ . "/includes/footer.php"; ?>
