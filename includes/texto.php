<?php
/*
 * 19/11/2026 (acessibilidade, CORE): texto simples escrito no backoffice → HTML com parágrafos.
 *
 * Antes as notícias e os eventos saíam com nl2br(): cada linha em branco virava <br><br> e um texto longo
 * ficava um só bloco com dezenas de <br> seguidos. O AccessMonitor marca isso (br_01, «<br> usado para
 * separar parágrafos ou fazer listas») e o leitor de ecrã não consegue saltar de parágrafo em parágrafo.
 *
 * Regras:
 *  - uma ou mais linhas em branco separam parágrafos (<p>);
 *  - dentro de um parágrafo, até 3 mudanças de linha ficam com <br> (morada, assinatura…);
 *  - com mais do que 3, cada linha fica num <span class="linha"> (display:block no style.css), que se vê igual
 *    e deixa de ser uma «lista feita com <br>».
 * Com $cadaLinha = true, cada linha é um parágrafo (os eventos: o CSS antigo, white-space:pre-line + nl2br,
 * mostrava cada mudança de linha como uma linha em branco, e assim fica igual).
 * O texto é sempre escapado (htmlspecialchars); não aceita HTML.
 */
function textoParagrafos(?string $texto, bool $cadaLinha = false): string
{
    $texto = str_replace(["\r\n", "\r"], "\n", (string)$texto);
    $blocos = preg_split($cadaLinha ? '/\n+/' : '/\n[ \t]*\n+/', trim($texto)) ?: [];
    $html = '';
    foreach ($blocos as $bloco) {
        $linhas = array_values(array_filter(array_map('trim', explode("\n", $bloco)), fn($l) => $l !== ''));
        if (!$linhas) {
            continue;
        }
        $linhas = array_map(fn($l) => htmlspecialchars($l, ENT_QUOTES, 'UTF-8'), $linhas);
        if (count($linhas) - 1 <= 3) {
            $html .= '<p>' . implode('<br>', $linhas) . '</p>';
        } else {
            $html .= '<p><span class="linha">' . implode('</span><span class="linha">', $linhas) . '</span></p>';
        }
    }
    return $html;
}

/*
 * 02/12/2026 (eventos com descrição formatada, como na Intranet): a descrição pode vir do editor do backoffice
 * (includes/texto_rico.php: negrito, cor, listas…) ou ser texto simples antigo.
 */

/** Descrição para a página do evento: HTML limpo (com <p> em vez das <div> do editor) ou os parágrafos do texto simples. */
function textoDescricaoHtml(?string $t, bool $cadaLinha = false): string
{
    $t = (string)$t;
    if (!preg_match('#<(b|strong|i|em|u|br|p|div|ul|ol|li|span|font)\b[^>]*>#i', $t)) return textoParagrafos($t, $cadaLinha);
    if (!function_exists('textoRicoLimpar')) {
        if (!is_file(__DIR__ . '/texto_rico.php')) return textoParagrafos(textoSimples($t), $cadaLinha);
        require_once __DIR__ . '/texto_rico.php';
    }
    $h = textoRicoLimpar($t);
    // o editor faz uma <div> por linha; para o leitor de ecrã são parágrafos (e as linhas vazias saem)
    $h = preg_replace('#<div(\s[^>]*)?>#i', '<p$1>', $h);
    $h = str_ireplace('</div>', '</p>', $h);
    $h = preg_replace('#<p[^>]*>(\s|&nbsp;|<br\s*/?>)*</p>#i', '', $h);
    // texto solto antes da primeira <p> (a primeira linha do editor não vem numa <div>)
    if ($h !== '' && !preg_match('#^\s*<(p|ul|ol)\b#i', $h)) {
        $h = preg_replace('#^(.*?)(?=<(p|ul|ol)\b|$)#is', '<p>$1</p>', $h, 1);
    }
    return $h;
}

/** Versão em texto simples (resumos, cartões, newsletter, calendário): sem etiquetas nem entidades HTML. */
function textoSimples(?string $t): string
{
    $t = (string)$t;
    if (strpos($t, '<') === false && strpos($t, '&') === false) return $t;
    $t = preg_replace('#<br\s*/?>|</(p|div|li|h[1-6])>|<(ul|ol|li)\b[^>]*>#i', "\n", $t);
    $t = html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $t = preg_replace('/[ \t\x{A0}]+/u', ' ', $t);
    return trim(preg_replace("/\s*\n\s*/", "\n", $t));
}
