<?php
/**
 * Proteção das áreas com sessão — backoffice, denúncias e proteção de dados (29/12/2026, CORE).
 *
 * 1. Só aceita alterações que comecem no próprio site. Um link num email ou uma página de fora podiam fazer o browser de um
 *    funcionário com sessão aberta apagar uma notícia ou criar um utilizador, sem ele dar por isso.
 *    Os browsers dizem de onde veio o pedido (Sec-Fetch-Site; nos mais antigos, Origin ou Referer) e uma página de fora não
 *    o consegue falsificar. Por isso não é preciso mudar os formulários nem as ligações.
 * 2. Não deixa abrir estas páginas dentro de uma moldura de outro site e não diz a outros sites que página se estava a ver.
 *
 * Uma ação nova por ligação (?apagar=, ?toggle=…) tem de usar um dos nomes de ACOES_POR_LIGACAO, ou entrar na lista.
 */

/** Parâmetros de endereço que mudam dados. */
const ACOES_POR_LIGACAO = ['apagar', 'eliminar', 'remover', 'toggle', 'capa', 'apagar_foto', 'apagar_anexo', 'remover_img', 'alternar', 'precos'];

/** O cookie da sessão não se lê por JavaScript nem segue em pedidos vindos de outros sites. Chamar antes de session_start(). */
function cookieDeSessao(): void
{
    if (session_status() !== PHP_SESSION_NONE || headers_sent()) return;
    $https = strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https' || !in_array(strtolower((string)($_SERVER['HTTPS'] ?? '')), ['', 'off'], true);
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    ini_set('session.use_strict_mode', '1');
    if ($https) ini_set('session.cookie_secure', '1');
}

/** Cabeçalhos de segurança; chamar antes de haver conteúdo. */
function cabecalhosDeSessao(): void
{
    if (headers_sent()) return;
    header('X-Frame-Options: SAMEORIGIN');
    header("Content-Security-Policy: frame-ancestors 'self'");
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
}

/** O pedido começou numa página deste site? Sem nenhuma indicação, responde que não. */
function pedidoDoProprioSite(): bool
{
    $sitio = strtolower((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''));
    if ($sitio !== '') return $sitio === 'same-origin';

    $host = static fn(string $h): string => strtolower((string)preg_replace('/:\d+$/', '', $h));
    $meu = $host((string)($_SERVER['HTTP_HOST'] ?? ''));
    foreach (['HTTP_ORIGIN', 'HTTP_REFERER'] as $c) {
        $v = (string)($_SERVER[$c] ?? '');
        if ($v !== '') return $meu !== '' && $host((string)parse_url($v, PHP_URL_HOST)) === $meu;   // «null» não tem endereço: recusa
    }
    return false;
}

/** Este pedido altera dados? (tudo o que não é só ver, as páginas eliminar_*.php e as ações por ligação) */
function pedidoAlteraDados(): bool
{
    if (!in_array(strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')), ['GET', 'HEAD', 'OPTIONS'], true)) return true;
    if (strpos(basename((string)($_SERVER['SCRIPT_NAME'] ?? '')), 'eliminar_') === 0) return true;
    foreach (ACOES_POR_LIGACAO as $a) {
        if (isset($_GET[$a])) return true;
    }
    return false;
}

/** Um endereço para onde não se pode mandar alguém a seguir a entrar: apagava logo que a pessoa pusesse a palavra-passe. */
function enderecoAlteraDados(string $endereco): bool
{
    if (strpos(basename((string)parse_url($endereco, PHP_URL_PATH)), 'eliminar_') === 0) return true;
    parse_str((string)parse_url($endereco, PHP_URL_QUERY), $p);
    return (bool)array_intersect(array_map('strval', array_keys($p)), ACOES_POR_LIGACAO);
}

/** Chamar em todas as páginas com sessão, antes de fazer seja o que for. */
function protegerSessao(): void
{
    cabecalhosDeSessao();
    if (!pedidoAlteraDados() || pedidoDoProprioSite()) return;

    error_log('protecao_sessao: recusado ' . ($_SERVER['REQUEST_METHOD'] ?? '') . ' ' . basename((string)($_SERVER['SCRIPT_NAME'] ?? ''))
        . ' (origem: ' . substr((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? $_SERVER['HTTP_ORIGIN'] ?? 'sem indicação'), 0, 80) . ')');
    http_response_code(403);
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store');
    echo '<!DOCTYPE html><html lang="pt-PT"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>Ação não realizada</title></head><body style="font:17px/1.55 system-ui,sans-serif;max-width:560px;margin:12vh auto;padding:0 20px;color:#1f2933;background:#fff">'
        . '<h1 style="font-size:26px;margin:0 0 12px">Nada foi alterado</h1>'
        . '<p>Esta ação não começou no backoffice, por isso foi recusada. É uma proteção contra ligações maliciosas em emails ou noutros sites.</p>'
        . '<p>Se queria mesmo fazê-la, abra o backoffice e repita-a a partir de lá.</p>'
        . '<p><a href="' . (is_file(dirname((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) . '/dashboard.php') ? 'dashboard.php' : './') . '" style="color:#0b4f8a;font-weight:700">Abrir o backoffice</a></p></body></html>';
    exit;
}
