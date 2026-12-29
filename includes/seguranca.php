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

/**
 * Marca de quem fez o pedido, para contar envios sem guardar o IP (29/12/2026). O Canal de Denúncias aceita denúncias
 * anónimas e o IP ficava na BD com a mesma hora da denúncia. A marca é cifrada com a chave do site e muda todos os dias e
 * em cada formulário: chega para os limites, mas não diz quem foi nem liga uma denúncia a outro formulário.
 */
function marcaVisitante(string $acao): string
{
    return substr(hash_hmac('sha256', $acao . '|' . date('Y-m-d') . '|' . ipCliente(), antiRoboChave()), 0, 32);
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
        // nada com mais de 2 dias interessa; sempre que se regista (antes era só às vezes e num site parado ficava meses)
        $pdo->query("DELETE FROM seguranca_limites WHERE quando < (NOW() - INTERVAL 2 DAY)");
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
    $ip = marcaVisitante("env_$acao");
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

/**
 * Consultas só com o código (denúncias e pedidos de proteção de dados), 29/12/2026: 10 códigos errados em 15 minutos e
 * tem de se esperar. codigoAcompanhamento() dá 10 caracteres sem os que se confundem (0/O e 1/I).
 */
function consultaBloqueada(PDO $pdo, string $qual): bool
{
    return limiteAtingido($pdo, "cons_$qual", marcaVisitante("cons_$qual"), 10, 900);
}

function consultaFalhou(PDO $pdo, string $qual): void
{
    limiteRegistar($pdo, "cons_$qual", marcaVisitante("cons_$qual"));
}

function codigoAcompanhamento(int $n = 10): string
{
    $letras = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
    $c = '';
    for ($i = 0; $i < $n; $i++) $c .= $letras[random_int(0, 31)];
    return $c;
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

/**
 * Proteção contra robôs nos formulários públicos (17/12/2026, CORE). Sem CAPTCHA (o Selo da AMA penaliza-o).
 * No formulário:   <?= campoAntiRobo('contacto') ?>     (logo a seguir ao <form ...>)
 * No tratamento:   travarRobos($pdo, 'contacto');        (no início do POST, depois do limitarEnvioPublico)
 * Apanha: (1) o campo escondido preenchido (as pessoas não o veem, os robôs preenchem tudo); (2) envios sem a marca do
 * formulário (robôs que fazem POST direto); (3) envios em menos de 2 segundos depois de abrir a página;
 * (4) marcas com mais de 7 dias ou adulteradas. A marca é assinada com uma chave tirada do db_config.php de cada site.
 * Quem é apanhado vê uma página que diz para voltar atrás e tentar outra vez (nada é gravado nem enviado); cada caso fica
 * contado em seguranca_limites com a ação «robo_<formulário>».
 */
const ANTIROBO_MIN_SEGUNDOS = 2;
const ANTIROBO_MAX_SEGUNDOS = 7 * 86400;

function antiRoboChave(): string
{
    static $chave = null;
    if ($chave === null) {
        $c = @include __DIR__ . '/db_config.php';
        $c = is_array($c) ? $c : [];
        $chave = hash('sha256', 'antirobo|' . ($c['db'] ?? '') . '|' . ($c['user'] ?? '') . '|' . ($c['pass'] ?? '') . '|' . __DIR__);
    }
    return $chave;
}

function antiRoboAssinatura(string $form, int $t): string
{
    return substr(hash_hmac('sha256', $form . '|' . $t, antiRoboChave()), 0, 24);
}

/** Campos a pôr dentro do <form>: a marca (hora assinada) e o campo-isco, invisível e fora da ordem do teclado. */
function campoAntiRobo(string $form): string
{
    static $n = 0;
    $n++;
    $t = time();
    $id = 'ar-' . preg_replace('/[^a-z0-9]/', '', strtolower($form)) . '-' . $n;
    return '<input type="hidden" name="_ar_m" value="' . $t . '.' . antiRoboAssinatura($form, $t) . '">'
        . '<div aria-hidden="true" style="position:absolute!important;left:-10000px!important;top:auto;width:1px;height:1px;overflow:hidden">'
        . '<label for="' . $id . '">Deixe este campo em branco</label>'
        . '<input type="text" id="' . $id . '" name="ref_extra" value="" tabindex="-1" autocomplete="off"></div>';
}

/** O envio parece de um robô? Devolve o motivo ('' = parece uma pessoa). */
function motivoRobo(string $form): string
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') return '';
    // POST vazio (ex.: envio maior que o post_max_size): deixa a página tratar o erro como sempre
    if (empty($_POST) && empty($_FILES)) return '';
    if (trim((string)($_POST['ref_extra'] ?? '')) !== '') return 'isco';
    $marca = (string)($_POST['_ar_m'] ?? '');
    if (!preg_match('/^(\d{9,11})\.([a-f0-9]{24})$/', $marca, $m)) return 'sem_marca';
    $t = (int)$m[1];
    if (!hash_equals(antiRoboAssinatura($form, $t), $m[2])) return 'marca_errada';
    $idade = time() - $t;
    if ($idade < ANTIROBO_MIN_SEGUNDOS) return 'rapido';
    if ($idade > ANTIROBO_MAX_SEGUNDOS) return 'antiga';
    return '';
}

/** No início do tratamento: se parece um robô, conta-o, mostra uma página simples e termina (nada é gravado). */
function travarRobos(PDO $pdo, string $form): void
{
    $motivo = motivoRobo($form);
    if ($motivo === '') return;
    limiteRegistar($pdo, 'robo_' . $form, $motivo . '|' . marcaVisitante('robo_' . $form));
    // Voltar: a página de onde veio, se for deste site (o formulário); senão a página inicial
    $voltar = '/';
    $ref = parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''));
    if (!empty($ref['path']) && ($ref['host'] ?? '') === ($_SERVER['HTTP_HOST'] ?? '') && preg_match('#^/[A-Za-z0-9._/-]*$#', $ref['path'])) {
        $voltar = $ref['path'] . (isset($ref['query']) ? '?' . $ref['query'] : '');
    }
    while (ob_get_level()) ob_end_clean();
    http_response_code(400);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo '<!DOCTYPE html><html lang="pt"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex"><title>Não foi possível enviar</title><style>'
        . 'body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f3f5f8;color:#1b2430;font:16px/1.55 system-ui,-apple-system,"Segoe UI",sans-serif;padding:16px;box-sizing:border-box}'
        . 'main{max-width:520px;background:#fff;border:1px solid #e2e7ee;border-radius:18px;padding:32px}h1{font-size:1.5rem;margin:0 0 10px}p{margin:0 0 14px;color:#3f4a59}'
        . 'a{display:inline-flex;align-items:center;justify-content:center;min-height:42px;padding:0 18px;border-radius:12px;background:#1b2430;color:#fff;font-weight:600;text-decoration:none}'
        . 'a:focus-visible{outline:3px solid #2563eb;outline-offset:3px}</style></head><body><main>'
        . '<h1>Não foi possível enviar</h1><p>O formulário não foi enviado. Volte à página anterior, carregue-a de novo e envie outra vez. '
        . 'Se o problema continuar, contacte a Junta por telefone ou por email.</p><a href="' . htmlspecialchars($voltar, ENT_QUOTES) . '">Voltar ao formulário</a></main></body></html>';
    exit;
}
