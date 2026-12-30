<?php
/**
 * Cancelar a inscrição na newsletter (CORE, 29/12/2026) — a ligação que vai no fundo de cada newsletter.
 * Abrir a página não cancela (alguns programas de email abrem sozinhos as ligações); só o botão ou o «cancelar» do
 * próprio programa de email (List-Unsubscribe, que envia um POST para o mesmo endereço).
 * A inscrição é apagada, não fica só desativada: assim ninguém a volta a ligar sem a pessoa pedir.
 */
require_once __DIR__ . "/includes/header.php";
require_once __DIR__ . "/includes/newsletter.php";

$nlId = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
$nlMarca = (string)($_POST['m'] ?? $_GET['m'] ?? '');
$st = $pdo->prepare("SELECT email FROM newsletter_subscribers WHERE id = ?");
$st->execute([$nlId]);
$nlEmail = (string)$st->fetchColumn();
if ($nlEmail === '' || !hash_equals(newsletterMarca($nlId, $nlEmail, 'cancelar'), $nlMarca)) {
    $nlEstado = 'invalida';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pdo->prepare("DELETE FROM newsletter_subscribers WHERE id = ?")->execute([$nlId]);
    $nlEstado = 'cancelada';
} else {
    $nlEstado = 'cancelar';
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
<?php if ($nlEstado === 'cancelar'): ?>
    <h1>Cancelar a inscrição</h1>
    <p>Carregue no botão para deixar de receber a newsletter em <strong><?= htmlspecialchars($nlEmail) ?></strong>.</p>
    <form method="POST" action="/newsletter-cancelar.php">
        <input type="hidden" name="id" value="<?= $nlId ?>">
        <input type="hidden" name="m" value="<?= htmlspecialchars($nlMarca) ?>">
        <button class="nlc-btn" type="submit">Cancelar inscrição</button>
    </form>
<?php elseif ($nlEstado === 'cancelada'): ?>
    <h1>Inscrição cancelada</h1>
    <p role="status">Não volta a receber a newsletter em <strong><?= htmlspecialchars($nlEmail) ?></strong>. O seu email foi apagado da lista.</p>
    <a class="nlc-btn" href="/">Ir para a página inicial</a>
<?php else: ?>
    <h1>Não encontrámos esta inscrição</h1>
    <p>Pode já ter sido cancelada. Se continuar a receber a newsletter, contacte a Junta para o retirarmos da lista.</p>
    <a class="nlc-btn" href="/contactos.php">Contactar a Junta</a>
<?php endif; ?>
</div></div></div>
<?php require_once __DIR__ . "/includes/footer.php"; ?>
