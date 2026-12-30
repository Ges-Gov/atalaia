<?php
/**
 * Pesquisa "Spotlight" (Ctrl+K) — CORE: ficheiro idêntico em todos os sites.
 *
 * Devolve JSON com resultados que levam DIRETAMENTE ao item (a notícia, o evento, o PDF, o
 * telefone do contacto útil), ao contrário de ajax/pesquisa_global.php, que devolve HTML e
 * aponta para as páginas de listagem. Os atalhos de serviço (páginas fixas) vivem no app.js e
 * filtram-se no browser sem pedido ao servidor; aqui só entra o conteúdo da base de dados.
 *
 * As tabelas usam collation *_ci, por isso LIKE já ignora maiúsculas e acentos
 * ("autarquicas" encontra "Autárquicas").
 */
require_once __DIR__ . "/../includes/db.php";

header("Content-Type: application/json; charset=UTF-8");
header("Cache-Control: no-store");

$q = trim((string)($_GET['q'] ?? ''));
if (mb_strlen($q) < 2 || mb_strlen($q) > 80) {
    echo json_encode(['resultados' => []]);
    exit;
}

$resultados = [];

function resumo($texto, $n = 90) {
    $t = trim(preg_replace('/\s+/', ' ', strip_tags((string)$texto)));
    return mb_strlen($t) > $n ? mb_substr($t, 0, $n) . '…' : $t;
}

/**
 * 29/12/2026: procura palavra a palavra (antes a frase tinha de aparecer igual: «licença cão» não dava nada).
 * Todas as palavras têm de existir nalgum dos campos; as de até 3 letras só contam no início de uma palavra
 * («cão» encontrava «iluminação», porque a BD não distingue ç de c). Cada palavra vale também pelos seus sinónimos.
 */
$ignorar = ['de', 'da', 'do', 'das', 'dos', 'e', 'a', 'o', 'as', 'os', 'um', 'uma', 'para', 'por', 'com', 'em', 'no', 'na', 'nos', 'nas', 'ao', 'que', 'como', 'quero', 'preciso', 'pedir', 'fazer', 'tratar'];
$sinonimos = [
    ['cao', 'caes', 'canideo'], ['gato', 'gatideo', 'felino'], ['cemiterio', 'sepultura', 'coval', 'jazigo'],
    ['lixo', 'residuo', 'monos', 'monstros'], ['taxa', 'tabela de taxas'], ['emprego', 'recrutamento', 'concurs'],
    ['queimada', 'queima'], ['horario', 'atendimento'], ['medico', 'saude'], ['autocarro', 'transporte'],
];
$semAcentos = fn(string $t): string => strtr(mb_strtolower($t), ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c']);
$palavras = [];
foreach (preg_split('/[^\p{L}\p{N}]+/u', $q, -1, PREG_SPLIT_NO_EMPTY) as $p) {
    $n = $semAcentos($p);
    if (in_array($n, $ignorar, true) || (mb_strlen($n) < 2 && !ctype_digit($n))) continue;
    if (mb_strlen($n) > 4 && str_ends_with($n, 's')) $n = mb_substr($n, 0, -1);   // plural simples: «taxas» → «taxa»
    $formas = [$n];
    foreach ($sinonimos as $g) if (in_array($n, $g, true)) $formas = $g;
    $palavras[] = $formas;
    if (count($palavras) === 6) break;
}
if (!$palavras) $palavras = [[$semAcentos($q)]];

/** «{procura}» na consulta é trocado pela condição sobre $campos (nomes escritos aqui, nunca vindos do pedido). */
function procurar($pdo, $sql, array $campos, array $palavras) {
    $cond = $val = [];
    foreach ($palavras as $formas) {
        $ou = [];
        foreach ($formas as $f) {
            $f = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $f);
            foreach ($campos as $c) {
                if (mb_strlen($f) <= 3) { $ou[] = "CONCAT(' ', COALESCE($c, '')) LIKE ?"; $val[] = '% ' . $f . '%'; }
                else { $ou[] = "$c LIKE ?"; $val[] = '%' . $f . '%'; }
            }
        }
        $cond[] = '(' . implode(' OR ', $ou) . ')';
    }
    try {
        $stmt = $pdo->prepare(str_replace('{procura}', implode(' AND ', $cond), $sql));
        $stmt->execute($val);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        return []; // tabela/coluna ainda não migrada neste site: ignora o grupo
    }
}

/* Perguntas frequentes (29/12/2026): a resposta abre já na página */
foreach (procurar($pdo, "SELECT id, pergunta, resposta FROM faqs WHERE ativo = 1 AND {procura} ORDER BY ordem ASC, id ASC LIMIT 4", ['pergunta', 'resposta'], $palavras) as $r) {
    $resultados[] = [
        'grupo' => 'Perguntas frequentes',
        'titulo' => $r['pergunta'],
        'descricao' => resumo($r['resposta'], 90),
        'link' => '/faq.php#pergunta-' . (int)$r['id'],
        'icone' => 'bi-question-circle-fill',
    ];
}

/* Contactos úteis (GNR, Bombeiros, Centro de Saúde…) — o telefone vem logo no resultado */
foreach (procurar($pdo, "SELECT nome, categoria, telefone, email FROM contactos_uteis
                         WHERE ativo = 1 AND {procura}
                         ORDER BY destaque DESC, ordem ASC LIMIT 4", ['nome', 'categoria', 'descricao'], $palavras) as $r) {
    $tel = trim((string)$r['telefone']);
    $resultados[] = [
        'grupo' => 'Contactos úteis',
        'titulo' => $r['nome'],
        'descricao' => $tel !== '' ? 'Telefone: ' . $tel : ($r['email'] ?: $r['categoria']),
        'link' => $tel !== '' ? 'tel:' . preg_replace('/[^\d+]/', '', explode('/', $tel)[0]) : '/contactos.php',
        'icone' => 'bi-telephone-fill',
    ];
}

/* Notícias */
foreach (procurar($pdo, "SELECT id, titulo, descricao, data FROM noticias
                         WHERE {procura}
                         ORDER BY data DESC LIMIT 5", ['titulo', 'descricao', 'categoria'], $palavras) as $r) {
    $resultados[] = [
        'grupo' => 'Notícias',
        'titulo' => $r['titulo'],
        'descricao' => date('d/m/Y', strtotime($r['data'])) . ' · ' . resumo($r['descricao'], 70),
        'link' => '/noticia.php?id=' . (int)$r['id'],
        'icone' => 'bi-newspaper',
    ];
}

/* Eventos */
foreach (procurar($pdo, "SELECT id, titulo, descricao, data_evento, local FROM eventos
                         WHERE {procura}
                         ORDER BY (data_evento >= CURDATE()) DESC, ABS(DATEDIFF(data_evento, CURDATE())) ASC LIMIT 4", ['titulo', 'descricao', 'local'], $palavras) as $r) {
    $resultados[] = [
        'grupo' => 'Eventos',
        'titulo' => $r['titulo'],
        'descricao' => date('d/m/Y', strtotime($r['data_evento'])) . (!empty($r['local']) ? ' · ' . $r['local'] : ''),
        'link' => '/evento.php?id=' . (int)$r['id'],
        'icone' => 'bi-calendar-event-fill',
    ];
}

/* Pontos de interesse */
foreach (procurar($pdo, "SELECT id, nome, localizacao, descricao FROM pontos_interesse
                         WHERE {procura}
                         ORDER BY nome LIMIT 4", ['nome', 'descricao', 'localizacao'], $palavras) as $r) {
    $resultados[] = [
        'grupo' => 'Pontos de interesse',
        'titulo' => $r['nome'],
        'descricao' => $r['localizacao'] ?: resumo($r['descricao'], 70),
        'link' => '/ponto.php?id=' . (int)$r['id'],
        'icone' => 'bi-geo-alt-fill',
    ];
}

/* Documentos da Freguesia (PDF) */
foreach (procurar($pdo, "SELECT titulo, categoria, ficheiro, data_documento FROM documentos
                         WHERE ativo = 1 AND {procura}
                         ORDER BY data_documento DESC LIMIT 4", ['titulo', 'descricao', 'categoria'], $palavras) as $r) {
    $resultados[] = [
        'grupo' => 'Documentos',
        'titulo' => $r['titulo'],
        'descricao' => 'PDF' . (!empty($r['data_documento']) ? ' · ' . date('d/m/Y', strtotime($r['data_documento'])) : ''),
        'link' => '/assets/docs/' . rawurlencode($r['ficheiro']),
        'icone' => 'bi-file-earmark-pdf-fill',
        'novo_separador' => true,
    ];
}

/* Documentos da Assembleia (PDF) */
foreach (procurar($pdo, "SELECT titulo, categoria, ficheiro, data_documento FROM assembleia_documentos
                         WHERE ativo = 1 AND {procura}
                         ORDER BY data_documento DESC LIMIT 4", ['titulo', 'descricao', 'tags'], $palavras) as $r) {
    $resultados[] = [
        'grupo' => 'Documentos',
        'titulo' => $r['titulo'],
        'descricao' => 'Assembleia · PDF' . (!empty($r['data_documento']) ? ' · ' . date('d/m/Y', strtotime($r['data_documento'])) : ''),
        'link' => '/uploads/assembleia/' . rawurlencode($r['ficheiro']),
        'icone' => 'bi-file-earmark-pdf-fill',
        'novo_separador' => true,
    ];
}

/* Associações e comércio (não têm página própria: levam à listagem) */
foreach (procurar($pdo, "SELECT nome, categoria, telefone FROM associacoes
                         WHERE {procura} LIMIT 3", ['nome', 'descricao'], $palavras) as $r) {
    $resultados[] = [
        'grupo' => 'Associações',
        'titulo' => $r['nome'],
        'descricao' => $r['categoria'] ?: ($r['telefone'] ? 'Telefone: ' . $r['telefone'] : 'Associação'),
        'link' => '/associacoes.php',
        'icone' => 'bi-people-fill',
    ];
}
require_once __DIR__ . "/../includes/comercio_candidaturas.php";   // 06/11/2026: Economia Local em modo de candidaturas
if (!comercioEmCandidaturas()) foreach (procurar($pdo, "SELECT nome, tipo, telefone FROM comercio_local
                         WHERE {procura} LIMIT 3", ['nome', 'tipo'], $palavras) as $r) {
    $resultados[] = [
        'grupo' => 'Comércio local',
        'titulo' => $r['nome'],
        'descricao' => trim(($r['tipo'] ?: 'Comércio') . ($r['telefone'] ? ' · ' . $r['telefone'] : '')),
        'link' => '/comercio.php',
        'icone' => 'bi-shop',
    ];
}

echo json_encode(['resultados' => $resultados], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
