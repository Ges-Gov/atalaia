<?php
/**
 * sitemap.xml dinâmico (CORE) — servido em /sitemap.xml pelo .htaccess.
 * Gerado a cada pedido a partir da BD (notícias, eventos, pontos, álbuns e páginas fixas), por
 * isso está sempre atualizado sem cron. Guardado em cache 1 hora (cache/sitemap.xml).
 */
define('SEM_CONTAR_VISITA', true);
require_once __DIR__ . "/includes/config.php";
require_once __DIR__ . "/includes/seo.php";

header('Content-Type: application/xml; charset=UTF-8');

$cache = __DIR__ . '/cache/sitemap.xml';
if (is_file($cache) && filemtime($cache) > time() - 3600) {
    readfile($cache);
    exit;
}

$base = seoBase();
$urls = [];
$add = function (string $caminho, ?string $data = null, string $freq = 'monthly', string $prio = '0.5') use (&$urls, $base) {
    $urls[] = ['loc' => $base . $caminho, 'lastmod' => $data ? date('Y-m-d', strtotime($data)) : null, 'changefreq' => $freq, 'priority' => $prio];
};

// Páginas fixas públicas (só as que existem neste site)
$fixas = [
    '/' => ['daily', '1.0'],
    '/noticias.php' => ['daily', '0.9'], '/eventos.php' => ['daily', '0.9'],
    '/freguesia.php' => ['monthly', '0.8'], '/historia.php' => ['yearly', '0.7'], '/heraldica.php' => ['yearly', '0.5'],
    '/executivo.php' => ['monthly', '0.7'], '/pontos.php' => ['monthly', '0.8'], '/comercio.php' => ['monthly', '0.8'],
    '/associacoes.php' => ['monthly', '0.6'], '/galeria.php' => ['weekly', '0.7'], '/mapa.php' => ['monthly', '0.6'],
    '/contactos.php' => ['monthly', '0.8'], '/faq.php' => ['monthly', '0.6'], '/transparencia.php' => ['monthly', '0.7'],
    '/freguesia-documentos.php' => ['weekly', '0.7'], '/contratacao-publica.php' => ['weekly', '0.5'],
    '/procedimentos-concursais.php' => ['weekly', '0.5'], '/recursos-humanos.php' => ['monthly', '0.4'],
    '/assembleia-composicao.php' => ['yearly', '0.5'], '/assembleia-competencias.php' => ['yearly', '0.4'],
    '/assembleia-funcionamento.php' => ['yearly', '0.4'], '/assembleia-sessoes.php' => ['monthly', '0.5'],
    '/assembleia-documentos.php' => ['monthly', '0.5'], '/marcacoes.php' => ['yearly', '0.6'], '/pedidos.php' => ['yearly', '0.6'],
    '/sugestoes.php' => ['yearly', '0.4'], '/canal-denuncias.php' => ['yearly', '0.3'],
    '/livro-reclamacoes.php' => ['yearly', '0.3'], '/protecao-dados.php' => ['yearly', '0.3'],
    '/politica-privacidade.php' => ['yearly', '0.2'], '/politica-cookies.php' => ['yearly', '0.2'],
    '/declaracao-acessibilidade.php' => ['yearly', '0.2'],
];
foreach ($fixas as $p => [$f, $pr]) {
    $ficheiro = $p === '/' ? 'index.php' : ltrim($p, '/');
    if (is_file(__DIR__ . '/' . $ficheiro)) $add($p, null, $f, $pr);
}

// Conteúdo da BD — cada consulta isolada: uma tabela em falta não estraga o resto
$consultas = [
    ["SELECT id, data FROM noticias ORDER BY data DESC", '/noticia.php?id=', 'data', 'monthly', '0.7'],
    ["SELECT id, data_evento FROM eventos ORDER BY data_evento DESC", '/evento.php?id=', 'data_evento', 'monthly', '0.6'],
    ["SELECT id, NULL AS d FROM pontos_interesse ORDER BY id", '/ponto.php?id=', 'd', 'yearly', '0.6'],
    ["SELECT a.id, MAX(gi.criado_em) AS d FROM galeria_albuns a JOIN galeria_imagens gi ON gi.album_id = a.id AND gi.ativo = 1 WHERE a.ativo = 1 GROUP BY a.id", '/galeria.php?album=', 'd', 'monthly', '0.4'],
];
foreach ($consultas as [$sql, $prefixo, $col, $f, $pr]) {
    try {
        foreach ($pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $r) {
            // datas futuras (eventos) não são "última alteração"
            $d = !empty($r[$col]) && strtotime($r[$col]) <= time() ? $r[$col] : null;
            $add($prefixo . (int)$r['id'], $d, $f, $pr);
        }
    } catch (Throwable $e) {
        error_log('sitemap: ' . $e->getMessage());
    }
}

$x = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as $u) {
    $x .= '  <url><loc>' . htmlspecialchars($u['loc'], ENT_XML1) . '</loc>'
        . ($u['lastmod'] ? '<lastmod>' . $u['lastmod'] . '</lastmod>' : '')
        . '<changefreq>' . $u['changefreq'] . '</changefreq><priority>' . $u['priority'] . "</priority></url>\n";
}
$x .= "</urlset>\n";

if (!is_dir(dirname($cache))) @mkdir(dirname($cache), 0755, true);
@file_put_contents($cache, $x, LOCK_EX);
echo $x;
