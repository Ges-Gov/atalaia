<?php
/*
 * Fotografias que o site já tem, para o botão «Usar foto existente» dos formulários com imagem
 * (16/12/2026, assets/escolher-imagem.js). Devolve JSON: {origens:[…], fotos:[{u,l,o}]}
 *   u = caminho web da fotografia, m = miniatura para a grelha, l = legenda/nome, o = de onde vem (Galeria, Slider, Notícias…).
 * Só leitura. A fotografia escolhida é depois enviada pelo próprio formulário como se viesse do
 * computador, por isso cada registo fica com a sua cópia (apagar uma notícia não apaga a foto da galeria).
 */
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/../includes/db.php";
require_once __DIR__ . "/../includes/galeria.php";

$raiz = realpath(__DIR__ . '/..');
$extensoes = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
const EI_MINI = 360;   // largura das miniaturas da janela (cartões de ~150–200 px, nítidos em ecrãs de alta densidade)

/*
 * ?mini=/caminho/da/foto.jpg → miniatura dessa foto (16/12/2026). Feita uma vez com miniaturaImagem() e guardada em
 * assets/img/miniaturas/; as seguintes vêm diretas no JSON. Responde com um redirecionamento para a miniatura (ou para
 * o original, se não der para a fazer). A sessão é fechada logo para as miniaturas se fazerem em paralelo.
 */
if (isset($_GET['mini'])) {
    session_write_close();
    $u = (string)$_GET['mini'];
    $abs = ($u !== '' && $u[0] === '/') ? realpath($raiz . $u) : false;
    if (!$abs || !is_file($abs) || !str_starts_with($abs, $raiz . DIRECTORY_SEPARATOR)
        || !in_array(strtolower(pathinfo($abs, PATHINFO_EXTENSION)), $extensoes, true)) {
        http_response_code(404);
        exit;
    }
    $destino = $u;
    $info = @getimagesize($abs);
    if ($info && $info[0] > EI_MINI) {
        // o GD precisa de ~5 bytes por píxel: sem memória para isso, fica o original (melhor do que um erro fatal)
        $precisa = (int)($info[0] * $info[1] * 5) + 8 * 1024 * 1024;
        $limite = ini_get('memory_limit');
        $bytes = function ($v) { $v = trim((string)$v); if ($v === '' || $v === '-1') return PHP_INT_MAX; $n = (int)$v; return match (strtolower(substr($v, -1))) { 'g' => $n << 30, 'm' => $n << 20, 'k' => $n << 10, default => $n }; };
        if ($bytes($limite) - memory_get_usage() < $precisa) @ini_set('memory_limit', '256M');
        if ($bytes(ini_get('memory_limit')) - memory_get_usage() >= $precisa) $destino = miniaturaImagem($u, EI_MINI);
    }
    header('Cache-Control: private, max-age=86400');
    header('Location: ' . $destino, true, 302);
    exit;
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// Miniatura já feita e em dia → caminho direto; senão o pedido ?mini= que a faz (só quando a foto aparece na janela).
$miniatura = function (string $web, string $abs) use ($raiz): string {
    $nome = substr(md5($web), 0, 12) . '-' . EI_MINI . 'o.jpg';   // o mesmo nome que miniaturaImagem() usa
    $m = $raiz . '/assets/img/miniaturas/' . $nome;
    if (is_file($m) && filemtime($m) >= filemtime($abs)) return '/assets/img/miniaturas/' . $nome;
    return 'imagens_existentes.php?mini=' . rawurlencode($web);
};

// Caminho web de um valor guardado na BD (nome do ficheiro em assets/img/, na galeria, ou caminho completo).
$resolver = function (string $v) use ($raiz, $extensoes): ?string {
    $v = trim($v);
    if ($v === '' || preg_match('#^(https?:)?//#i', $v)) return null;
    $candidatos = $v[0] === '/' ? [$v] : ['/assets/img/' . $v, imagemGaleriaUrl($v)];
    foreach ($candidatos as $web) {
        if ($web === '' || !in_array(strtolower(pathinfo($web, PATHINFO_EXTENSION)), $extensoes, true)) continue;
        $abs = realpath($raiz . $web);
        if ($abs && is_file($abs) && str_starts_with($abs, $raiz . DIRECTORY_SEPARATOR)) return $web;
    }
    return null;
};
// Legendas que são só o nome do ficheiro da câmara (DSC0123, IMG_4521…) dão lugar ao nome do registo.
$legenda = function (?string $l, string $alternativa): string {
    $l = trim((string)$l);
    return ($l === '' || preg_match('/^((dsc|img|dji|pxl|mvimg)[\s_\-]*\d[\w\-]*|[\d_\-\s]+|[a-z_]{0,6}[\d_-]{3,}[\w-]*)$/i', $l)) ? $alternativa : $l;
};

$fontes = [
    'Galeria'          => "SELECT gi.ficheiro AS f, gi.titulo AS l, a.nome AS n FROM galeria_imagens gi JOIN galeria_albuns a ON a.id = gi.album_id ORDER BY a.ordem ASC, a.id ASC, gi.ordem ASC, gi.id ASC",
    'Slider'           => "SELECT imagem AS f, titulo AS l, 'Slider' AS n FROM slides_homepage WHERE imagem <> '' ORDER BY ordem ASC, id ASC",
    'Notícias'         => "SELECT f, l, n FROM (
                              SELECT imagem AS f, titulo AS l, titulo AS n, data AS d, 0 AS k FROM noticias WHERE imagem <> ''
                              UNION ALL
                              SELECT ni.ficheiro, n.titulo, n.titulo, n.data, ni.ordem + 1 FROM noticias_imagens ni JOIN noticias n ON n.id = ni.noticia_id
                          ) t ORDER BY d DESC, k ASC",
    'Eventos'          => "SELECT imagem AS f, titulo AS l, titulo AS n FROM eventos WHERE imagem <> '' ORDER BY data_evento DESC",
    'Pontos de interesse' => "SELECT imagem AS f, nome AS l, nome AS n FROM pontos_interesse WHERE imagem <> '' ORDER BY nome",
    'Associações'      => "SELECT imagem AS f, nome AS l, nome AS n FROM associacoes WHERE imagem <> '' ORDER BY nome",
    'Economia local'   => "SELECT imagem AS f, nome AS l, nome AS n FROM comercio_local WHERE imagem <> '' ORDER BY nome",
    'A Freguesia'      => "SELECT imagem AS f, titulo AS l, 'A Freguesia' AS n FROM homepage_galeria ORDER BY ordem ASC, id ASC",
];

$fotos = [];
$vistas = [];      // caminho real → já incluída
$porTamanho = [];  // tamanho → [caminhos reais] (a mesma foto copiada com outro nome conta uma vez)
$origens = [];
foreach ($fontes as $origem => $sql) {
    try {
        $linhas = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        continue;   // a tabela não existe neste site
    }
    foreach ($linhas as $r) {
        $web = $resolver((string)$r['f']);
        if ($web === null) continue;
        $abs = realpath($raiz . $web);
        if (isset($vistas[$abs])) continue;
        $t = filesize($abs);
        foreach ($porTamanho[$t] ?? [] as $outro) {
            if (md5_file($outro) === md5_file($abs)) continue 2;
        }
        $vistas[$abs] = true;
        $porTamanho[$t][] = $abs;
        $fotos[] = ['u' => $web, 'm' => $miniatura($web, $abs), 'l' => $legenda($r['l'], (string)$r['n']), 'o' => $origem];
        $origens[$origem] = true;
    }
}

echo json_encode(['origens' => array_keys($origens), 'fotos' => $fotos], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
