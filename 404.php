<?php
/**
 * Página «não encontrada» (CORE, 29/12/2026) — chamada pelo ErrorDocument do .htaccess e pelo index.php, nos
 * servidores que entregam ao index.php qualquer endereço que não existe. Responde sempre 404.
 * Os pedidos de ficheiros (imagens, scripts…) e os robôs recebem só uma linha: não vale a pena montar a página.
 */
http_response_code(404);
$pedido404 = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
$ext404 = strtolower(pathinfo($pedido404, PATHINFO_EXTENSION));
if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'POST'], true)
    || ($ext404 !== '' && !in_array($ext404, ['php', 'html', 'htm'], true))
    || preg_match('~/\.|/wp-|/(vendor|cgi-bin|phpmyadmin)(/|$)~i', $pedido404)
    || preg_match('~bot|crawl|spider|curl|wget|python|scan~i', (string)($_SERVER['HTTP_USER_AGENT'] ?? 'bot'))) {
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Página não encontrada.');
}
define('SEM_CONTAR_VISITA', true);
$meta_titulo = 'Página não encontrada';
$seoSemEndereco = true;   // sem endereço principal nem dados de partilha: esta página não é para o Google
require_once __DIR__ . '/includes/header.php';
$tel404 = trim((string)siteConfig('telefone', ''));
?>
<style>
.nao-ha{ padding: clamp(130px, 18vh, 200px) 0 90px; }
.nao-ha__caixa{ max-width: 760px; }
.nao-ha h1{ margin: 0 0 14px; font-size: clamp(2rem, 1.5rem + 2vw, 3rem); line-height: 1.12; color: #11151b; }
.nao-ha p{ margin: 0 0 26px; font-size: 18px; line-height: 1.6; color: #475569; }
.nao-ha__procurar{ display: inline-flex; align-items: center; justify-content: center; gap: 10px; min-height: 52px; padding: 0 26px; border: 0; border-radius: 999px; background: var(--cor-principal); color: #fff; font: 600 17px var(--fonte, inherit); cursor: pointer; }
.nao-ha ul{ list-style: none; margin: 30px 0 0; padding: 0; display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 12px; }
.nao-ha li a{ display: flex; align-items: center; gap: 12px; min-height: 60px; padding: 10px 18px; border-radius: 16px; border: 1px solid #e2e8f0; background: #fff; color: #1e293b; font-weight: 600; text-decoration: none; }
.nao-ha li a:hover{ border-color: var(--cor-principal); }
.nao-ha li .bi{ color: var(--cor-principal); font-size: 20px; }
:root[data-tema="escuro"] body .nao-ha h1{ color: var(--escuro-texto); }
:root[data-tema="escuro"] body .nao-ha p{ color: var(--escuro-texto-2); }
:root[data-tema="escuro"] body .nao-ha li a{ background: var(--escuro-superficie); border-color: var(--escuro-borda); color: var(--escuro-texto); }
:root[data-tema="escuro"] body .nao-ha li .bi{ color: var(--ouro-vivo, #f0d36b); }
</style>
<section class="nao-ha">
    <div class="container nao-ha__caixa">
        <h1>Não encontrámos esta página</h1>
        <p>O endereço pode ter mudado ou estar mal escrito. Procure o que precisa ou escolha uma destas páginas.</p>
        <button type="button" class="nao-ha__procurar js-spotlight" aria-haspopup="dialog" aria-expanded="false"><i class="bi bi-search" aria-hidden="true"></i> Procurar no site</button>
        <ul>
            <li><a href="/"><i class="bi bi-house-door" aria-hidden="true"></i> Página inicial</a></li>
            <li><a href="/noticias.php"><i class="bi bi-newspaper" aria-hidden="true"></i> Notícias</a></li>
            <li><a href="/freguesia-documentos.php"><i class="bi bi-file-earmark-text" aria-hidden="true"></i> Documentos</a></li>
            <li><a href="/contactos.php"><i class="bi bi-telephone" aria-hidden="true"></i> Contactos</a></li>
        </ul>
        <?php if ($tel404 !== ''): ?><p style="margin:26px 0 0">Se preferir, ligue para a Junta: <strong><?= htmlspecialchars($tel404) ?></strong>.</p><?php endif; ?>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
