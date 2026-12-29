<?php
/**
 * Imagens enviadas no backoffice (07/12/2026, CORE).
 *
 * O tipo da imagem vê-se pelo conteúdo, não pela terminação do nome: um «.jfif» (é assim que o Windows guarda
 * muitas fotografias tiradas do Facebook), «.jpe» ou «.JPG» é uma JPEG normal e passa a gravar-se como «.jpg».
 * Antes, só se olhava para a terminação: o «.jfif» era deitado fora sem aviso e a notícia ficava sem fotografia.
 *
 * Quando uma imagem não pode ser gravada, avisarImagemRecusada() deixa o motivo em $_SESSION['aviso_admin_erro'],
 * que o admin/includes/header.php mostra uma vez no topo da página seguinte.
 */

/** Extensão a usar ('jpg', 'png', 'webp' ou 'gif') se o ficheiro enviado for mesmo uma imagem permitida; senão null. */
function extensaoImagemEnviada(array $file, array $permitidas = ['jpg', 'jpeg', 'png', 'webp']): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        return null;
    }
    $info = @getimagesize($file['tmp_name']);
    if (!$info) {
        return null;
    }
    $tipos = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif'];
    $ext = $tipos[$info[2]] ?? null;
    if ($ext === null) {
        return null;
    }
    if ($ext === 'jpg') {
        return (in_array('jpg', $permitidas, true) || in_array('jpeg', $permitidas, true)) ? 'jpg' : null;
    }
    return in_array($ext, $permitidas, true) ? $ext : null;
}

/** Frase a mostrar quando a imagem não foi gravada ('' se não foi enviada nenhuma). */
function motivoImagemRecusada(array $file): string
{
    $nome = trim((string)($file['name'] ?? ''));
    $erro = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($nome === '' || $erro === UPLOAD_ERR_NO_FILE) {
        return '';
    }
    $quem = '«' . $nome . '»';
    if ($erro === UPLOAD_ERR_INI_SIZE || $erro === UPLOAD_ERR_FORM_SIZE) {
        return "A imagem $quem não foi guardada: é demasiado grande. Reduza-a (por exemplo, para 2000 px de largura) e envie-a outra vez.";
    }
    if ($erro !== UPLOAD_ERR_OK) {
        return "A imagem $quem não foi guardada: o envio falhou a meio. Volte a enviá-la.";
    }
    $ext = strtolower(pathinfo($nome, PATHINFO_EXTENSION));
    if (in_array($ext, ['heic', 'heif'], true)) {
        return "A imagem $quem não foi guardada: o formato HEIC (fotografias de iPhone) não aparece nos browsers. Converta-a para JPG e envie-a outra vez.";
    }
    return "A imagem $quem não foi guardada: não é uma imagem JPG, PNG ou WEBP. Guarde-a num destes formatos e envie-a outra vez.";
}

/** Guarda o motivo para o aviso no topo do backoffice. */
function avisarImagemRecusada(array $file): void
{
    $motivo = motivoImagemRecusada($file);
    if ($motivo === '') {
        return;
    }
    if (session_status() !== PHP_SESSION_ACTIVE) {
        require_once __DIR__ . '/protecao_sessao.php'; cookieDeSessao();   // 29/12/2026
        @session_start();
    }
    $_SESSION['aviso_admin_erro'] = trim(($_SESSION['aviso_admin_erro'] ?? '') . ' ' . $motivo);
}
