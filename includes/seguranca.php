<?php
/**
 * Segurança comum (09/12/2026, CORE).
 *
 * 1. Limites por IP guardados na BASE DE DADOS (não na sessão: um script que não envia cookies passava por cima
 *    dos limites antigos). Usados no login do backoffice, das denúncias, do DPO e do cidadão, nos formulários que
 *    enviam emails e no chat.
 *      if (limiteAtingido($pdo, 'login_admin', ipCliente(), 5, 900)) { ...espere... }
 *      limiteRegistar($pdo, 'login_admin', ipCliente());      // depois de uma tentativa falhada / de um envio
 *      limiteLimpar($pdo, 'login_admin', ipCliente());        // depois de um login certo
 *    A tabela cria-se sozinha (seguranca_limites). Se a BD falhar, NÃO bloqueia ninguém (não parte os formulários).
 *
 * 2. Nomes de ficheiro impossíveis de adivinhar: nomeFicheiroAleatorio('cc_frente', 'jpg').
 *
 * 3. Envios de ficheiros: tamanho máximo e tipo pelo conteúdo (ficheiroEnviadoValido()).
 */

/**
 * IP de quem fez o pedido. Atrás do nginx do servidor o Apache pode ver o próprio servidor (127.0.0.1) em todos os
 * pedidos: aí usa-se o X-Real-IP que o nginx põe (ou o último salto do X-Forwarded-For, o que o nginx acrescenta).
 * Só quando o pedido vem de um endereço local/privado, que ninguém de fora consegue fingir; senão é o REMOTE_ADDR.
 * Sem isto todos os visitantes contavam como um só e os limites bloqueavam toda a gente (09/12/2026).
 */
function ipCliente(): string
{
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    $publico = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    $doProprioServidor = $ip !== '' && $ip === (string)($_SERVER['SERVER_ADDR'] ?? '');   // nginx -> Apache pelo IP público
    if (!$publico || $doProprioServidor) {
        $real = trim((string)($_SERVER['HTTP_X_REAL_IP'] ?? ''));
        if ($real === '' && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $saltos = explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR']);
            $real = trim((string)end($saltos));
        }
        if (filter_var($real, FILTER_VALIDATE_IP) !== false) {
            $ip = $real;
        }
    }
    return substr($ip, 0, 45);
}

function limitesTabela(PDO $pdo): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        $pdo->query("CREATE TABLE IF NOT EXISTS seguranca_limites (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            acao VARCHAR(40) NOT NULL,
            quem VARCHAR(190) NOT NULL,
            quando DATETIME NOT NULL,
            KEY idx_acao_quem (acao, quem, quando),
            KEY idx_quando (quando)
        )");
        // Arrumação de vez em quando: nada com mais de 2 dias interessa
        if (mt_rand(1, 50) === 1) {
            $pdo->query("DELETE FROM seguranca_limites WHERE quando < (NOW() - INTERVAL 2 DAY)");
        }
        $ok = true;
    } catch (Throwable $e) {
        $ok = false;
    }
    return $ok;
}

/** Já houve $max registos de $acao para $quem nos últimos $segundos? */
function limiteAtingido(PDO $pdo, string $acao, string $quem, int $max, int $segundos): bool
{
    if (!limitesTabela($pdo)) return false;
    try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM seguranca_limites WHERE acao = ? AND quem = ? AND quando > (NOW() - INTERVAL ? SECOND)");
        $st->execute([$acao, mb_substr($quem, 0, 190), $segundos]);
        return (int)$st->fetchColumn() >= $max;
    } catch (Throwable $e) {
        return false;
    }
}

function limiteRegistar(PDO $pdo, string $acao, string $quem): void
{
    if (!limitesTabela($pdo)) return;
    try {
        $pdo->prepare("INSERT INTO seguranca_limites (acao, quem, quando) VALUES (?, ?, NOW())")
            ->execute([$acao, mb_substr($quem, 0, 190)]);
    } catch (Throwable $e) {
    }
}

function limiteLimpar(PDO $pdo, string $acao, string $quem): void
{
    if (!limitesTabela($pdo)) return;
    try {
        $pdo->prepare("DELETE FROM seguranca_limites WHERE acao = ? AND quem = ?")->execute([$acao, mb_substr($quem, 0, 190)]);
    } catch (Throwable $e) {
    }
}

/**
 * Login: demasiadas tentativas falhadas? 5 por IP e por conta em 15 minutos, 20 por IP em 15 minutos (várias contas),
 * 30 por conta em 1 hora (de vários IPs). Devolve a frase a mostrar, ou '' se pode tentar.
 */
function loginBloqueado(PDO $pdo, string $area, string $utilizador): string
{
    $ip = ipCliente();
    $conta = mb_strtolower(trim($utilizador));
    if (limiteAtingido($pdo, "login_$area", $ip . '|' . $conta, 5, 900)
        || limiteAtingido($pdo, "login_{$area}_ip", $ip, 20, 900)
        || ($conta !== '' && limiteAtingido($pdo, "login_{$area}_conta", $conta, 30, 3600))) {
        return 'Demasiadas tentativas falhadas. Por segurança, espere 15 minutos e tente outra vez.';
    }
    return '';
}

function loginFalhou(PDO $pdo, string $area, string $utilizador): void
{
    $ip = ipCliente();
    $conta = mb_strtolower(trim($utilizador));
    limiteRegistar($pdo, "login_$area", $ip . '|' . $conta);
    limiteRegistar($pdo, "login_{$area}_ip", $ip);
    if ($conta !== '') limiteRegistar($pdo, "login_{$area}_conta", $conta);
}

/** Login certo: limpa as falhas deste IP/conta e troca o identificador da sessão (contra fixação de sessão). */
function loginCerto(PDO $pdo, string $area, string $utilizador): void
{
    limiteLimpar($pdo, "login_$area", ipCliente() . '|' . mb_strtolower(trim($utilizador)));
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
}

/**
 * Formulários públicos que enviam emails ou gravam pedidos: no máximo $porIp por hora de cada IP e $porDia por dia
 * no site todo. Devolve true se pode continuar (e regista o envio).
 */
function envioPublicoPermitido(PDO $pdo, string $acao, int $porIp = 5, int $porDia = 200): bool
{
    $ip = ipCliente();
    if (limiteAtingido($pdo, "env_$acao", $ip, $porIp, 3600) || limiteAtingido($pdo, "env_{$acao}_dia", 'site', $porDia, 86400)) {
        return false;
    }
    limiteRegistar($pdo, "env_$acao", $ip);
    limiteRegistar($pdo, "env_{$acao}_dia", 'site');
    return true;
}

/**
 * Guarda no início do tratamento de um formulário público: se este IP já enviou demasiados nesta hora (ou o site
 * recebeu demasiados hoje), responde 429 com uma página simples e termina. Conta todos os envios (também os com erros),
 * por isso os limites são folgados.
 */
function limitarEnvioPublico(PDO $pdo, string $acao, int $porIp = 10, int $porDia = 300): void
{
    if (envioPublicoPermitido($pdo, $acao, $porIp, $porDia)) return;
    while (ob_get_level()) ob_end_clean();
    http_response_code(429);
    header('Content-Type: text/html; charset=utf-8');
    header('Retry-After: 3600');
    echo '<!DOCTYPE html><html lang="pt"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>Demasiados envios seguidos</title><style>'
        . 'body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f3f5f8;color:#1b2430;font:16px/1.55 system-ui,-apple-system,"Segoe UI",sans-serif;padding:16px;box-sizing:border-box}'
        . 'main{max-width:520px;background:#fff;border:1px solid #e2e7ee;border-radius:18px;padding:32px}h1{font-size:1.5rem;margin:0 0 10px}p{margin:0 0 14px;color:#3f4a59}'
        . 'a{display:inline-flex;align-items:center;justify-content:center;min-height:42px;padding:0 18px;border-radius:12px;background:#1b2430;color:#fff;font-weight:600;text-decoration:none}'
        . 'a:focus-visible{outline:3px solid #2563eb;outline-offset:3px}</style></head><body><main>'
        . '<h1>Demasiados envios seguidos</h1><p>Recebemos vários envios deste endereço há pouco tempo. Por segurança, espere uma hora e tente outra vez, '
        . 'ou contacte a Junta por telefone ou por email.</p><a href="/">Voltar à página inicial</a></main></body></html>';
    exit;
}

/** Nome que ninguém adivinha: prefixo_<32 hexadecimais>.ext */
function nomeFicheiroAleatorio(string $prefixo, string $ext): string
{
    return preg_replace('/[^a-z0-9_-]/i', '', $prefixo) . '_' . bin2hex(random_bytes(16)) . '.' . strtolower(preg_replace('/[^a-z0-9]/i', '', $ext));
}

const SEGURANCA_MAX_MB = 10;

/**
 * Ficheiro enviado por um visitante: devolve a extensão a gravar, ou null se não serve.
 * Imagens (jpg/png/webp) vêem-se pelo conteúdo; PDF pelos primeiros bytes; Word (doc/docx) pela assinatura.
 * Recusa acima de SEGURANCA_MAX_MB.
 */
function ficheiroEnviadoValido(string $tmp, string $nomeOriginal, int $tamanho, array $permitidas): ?string
{
    if ($tmp === '' || !is_uploaded_file($tmp) || $tamanho <= 0 || $tamanho > SEGURANCA_MAX_MB * 1024 * 1024) {
        return null;
    }
    $info = @getimagesize($tmp);
    if ($info) {
        $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2]] ?? null;
        if ($ext === 'jpg' && (in_array('jpg', $permitidas, true) || in_array('jpeg', $permitidas, true))) return 'jpg';
        return ($ext !== null && in_array($ext, $permitidas, true)) ? $ext : null;
    }
    $inicio = (string)@file_get_contents($tmp, false, null, 0, 8);
    if (in_array('pdf', $permitidas, true) && strncmp($inicio, '%PDF-', 5) === 0) return 'pdf';
    $extNome = strtolower(pathinfo($nomeOriginal, PATHINFO_EXTENSION));
    if ($extNome === 'docx' && in_array('docx', $permitidas, true) && strncmp($inicio, "PK\x03\x04", 4) === 0) return 'docx';
    if ($extNome === 'doc' && in_array('doc', $permitidas, true) && strncmp($inicio, "\xD0\xCF\x11\xE0", 4) === 0) return 'doc';
    return null;
}

/** Envia um ficheiro guardado ao browser (backoffice), com o tipo certo e sem o browser o «adivinhar». */
function enviarFicheiroPrivado(string $caminho, string $nomeMostrado): void
{
    if (!is_file($caminho)) {
        http_response_code(404);
        exit('Ficheiro não encontrado.');
    }
    $ext = strtolower(pathinfo($caminho, PATHINFO_EXTENSION));
    $tipos = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp',
              'gif' => 'image/gif', 'mp3' => 'audio/mpeg', 'mp4' => 'video/mp4', 'zip' => 'application/zip',
              'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
    $verNoBrowser = in_array($ext, ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'gif', 'mp3', 'mp4'], true);
    $nome = trim($nomeMostrado) !== '' ? basename($nomeMostrado) : basename($caminho);
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: ' . ($tipos[$ext] ?? 'application/octet-stream'));
    header('Content-Length: ' . filesize($caminho));
    header('Content-Disposition: ' . ($verNoBrowser ? 'inline' : 'attachment') . '; filename="' . preg_replace('/[^A-Za-z0-9._-]+/', '_', $nome) . '"; filename*=UTF-8\'\'' . rawurlencode($nome));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    readfile($caminho);
    exit;
}
