<?php
require_once __DIR__ . "/includes/seguranca.php";   // limites por IP (09/12/2026)
/**
 * Endpoint do formulário de subscrição no rodapé (aparece em todas as
 * páginas) — fica num ficheiro à parte porque o footer.php já vai a meio
 * do output quando é incluído, e não pode fazer header() de redirect.
 * Volta sempre para a página onde o formulário foi submetido.
 */

if (session_status() === PHP_SESSION_NONE) {
    require_once __DIR__ . '/includes/protecao_sessao.php'; cookieDeSessao();   // 29/12/2026
    session_start();
}

require_once __DIR__ . "/includes/config.php";

$destino = '/';
if (!empty($_SERVER['HTTP_REFERER'])) {
    // parse_url(..., PHP_URL_HOST) nunca inclui a porta — comparar direto
    // com HTTP_HOST (que inclui a porta quando não é a 80/443 por omissão)
    // falha sempre em ambientes com porta não-padrão, como o servidor
    // local de desenvolvimento (localhost:8391).
    $refererHost = parse_url($_SERVER['HTTP_REFERER'], PHP_URL_HOST);
    $hostAtual = parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST);
    if ($refererHost !== null && $refererHost === $hostAtual) {
        $destino = parse_url($_SERVER['HTTP_REFERER'], PHP_URL_PATH) ?: '/';
    }
}

$resultado = 'ok';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    limitarEnvioPublico($pdo, 'newsletter', 10, 300);   // limite por IP guardado na BD (09/12/2026)
    travarRobos($pdo, 'newsletter');   // robôs: campo-isco e tempo mínimo (17/12/2026)
    $email = trim($_POST['email'] ?? '');
    $honeypot = trim($_POST['website'] ?? '');

    require_once __DIR__ . '/includes/validacao.php';
    // Só fica inscrito depois de confirmar no email que recebe (29/12/2026). Quem já estava inscrito vê a mesma
    // mensagem, para ninguém descobrir por aqui que emails estão na lista.
    if ($honeypot === '') {
        require_once __DIR__ . '/includes/newsletter.php';
        if (!emailValido($email)) $resultado = 'email';
        elseif (newsletterInscrever($pdo, $email, '', 'site', false) === 'falhou') $resultado = 'falhou';
    }
}

header("Location: " . $destino . "?newsletter=" . $resultado . "#rodape-newsletter");
exit;
