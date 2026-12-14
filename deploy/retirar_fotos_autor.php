<?php
/**
 * Retira do site todas as fotografias de um autor (14/12/2026).
 *
 * Porquê: pedido de licença da 79 Pixels em nome de Vitor Oliveira (fotografias do Commons, CC BY-SA 2.0, com o
 * crédito incompleto). Retira-se a fotografia de todo o lado onde aparece e apagam-se os ficheiros.
 *
 * Uso (na pasta do site):
 *   php deploy/retirar_fotos_autor.php "Vitor Oliveira|Portuguese_eyes|vitor107"            só mostra o que faria
 *   php deploy/retirar_fotos_autor.php "Vitor Oliveira|Portuguese_eyes|vitor107" --aplicar  faz
 *
 * 1. Procura o autor em todas as colunas de texto de todas as tabelas (créditos, títulos da galeria, Memória...).
 * 2. Tira dessas linhas o ficheiro da fotografia e procura-o (pelo nome) em todas as colunas de texto.
 * 3. Com --aplicar: guarda as linhas tocadas em deploy/_retirado_<data>.json e
 *    - linhas que SÃO a fotografia (galeria, créditos, slides, fotos extra): ativo = 0 (ou apagadas, se não há «ativo»);
 *    - colunas que só têm o caminho da fotografia: ficam vazias (e o crédito ao lado também);
 *    - listas (JSON ou separadas por vírgulas) e HTML: tira só essa fotografia;
 *    - apaga o ficheiro e as miniaturas (os que estão no git ficam para o git: o commit já os apaga).
 *
 * Só alguns ficheiros (14/12/2026; fotografias CC sem fonte encontrada):
 *   php deploy/retirar_fotos_autor.php "ficheiros:a.jpg,b.jpg" [--aplicar]
 * Retira essas fotografias da mesma maneira, sem procurar autor nenhum.
 * As miniaturas apagam-se mesmo que o original já tenha saído com o git pull.
 */

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$padrao = $argv[1] ?? '';
$aplicar = in_array('--aplicar', $argv, true);
if ($padrao === '' || str_starts_with($padrao, '--')) { fwrite(STDERR, "Falta o padrão do autor.\n"); exit(1); }

$soFicheiros = str_starts_with($padrao, 'ficheiros:')
    ? array_values(array_filter(array_map(fn($n) => basename(trim($n)), explode(',', substr($padrao, 10))))) : [];
$raiz = realpath(__DIR__ . '/..');
chdir($raiz);
require $raiz . '/includes/db.php';               // $pdo
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$bd = $pdo->query('SELECT DATABASE()')->fetchColumn();
echo ($aplicar ? 'A APLICAR' : 'SIMULAÇÃO (nada muda)') . " — BD $bd — autor /$padrao/\n";

// ficheiros que estão no git (esses saem com o commit; não se apagam aqui)
$noGit = [];
$p = proc_open(['git', '-C', $raiz, '-c', 'safe.directory=*', 'ls-files'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
if (is_resource($p)) {
    foreach (preg_split('/\R/', stream_get_contents($pipes[1])) as $l) if ($l !== '') $noGit[$l] = true;
    fclose($pipes[1]); fclose($pipes[2]); proc_close($p);
}

// tabelas, chave primária, colunas de texto e se têm «ativo»
$cols = $pdo->prepare("SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, COLUMN_KEY FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME, ORDINAL_POSITION");
$cols->execute([$bd]);
$tabelas = [];
foreach ($cols as $c) {
    $t = $c['TABLE_NAME'];
    $tabelas[$t] ??= ['pk' => null, 'texto' => [], 'todas' => []];
    $tabelas[$t]['todas'][] = $c['COLUMN_NAME'];
    if ($c['COLUMN_KEY'] === 'PRI' && $tabelas[$t]['pk'] === null) $tabelas[$t]['pk'] = $c['COLUMN_NAME'];
    if (in_array($c['DATA_TYPE'], ['char', 'varchar', 'text', 'tinytext', 'mediumtext', 'longtext', 'json'], true)) $tabelas[$t]['texto'][] = $c['COLUMN_NAME'];
}
$ignorar = ['migracoes', 'visitas_diarias', 'seguranca_limites', 'admin_utilizadores', 'sessoes'];
$q = fn(string $n) => '`' . str_replace('`', '', $n) . '`';
$linhaDe = fn(string $t, $pk) => $pdo->query("SELECT * FROM {$q($t)} WHERE {$q($tabelas[$t]['pk'])} = " . $pdo->quote((string)$pk))->fetch(PDO::FETCH_ASSOC);

// 1. linhas que mencionam o autor
$creditos = [];   // [tabela, pk, coluna]
foreach ($soFicheiros ? [] : $tabelas as $t => $info) {
    if (in_array($t, $ignorar, true) || !$info['pk'] || !$info['texto']) continue;
    foreach ($info['texto'] as $col) {
        $st = $pdo->prepare("SELECT {$q($info['pk'])} AS pk FROM {$q($t)} WHERE {$q($col)} REGEXP ?");
        $st->execute([$padrao]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $pk) $creditos[] = [$t, $pk, $col];
    }
}

// 2. ficheiros dessas linhas: colunas com nome de imagem que tenham um nome de ficheiro de imagem (do próprio site)
$ficheiros = array_fill_keys($soFicheiros, true);  // nome base => true
foreach ($creditos as [$t, $pk, $col]) {
    foreach ($linhaDe($t, $pk) as $c => $v) {
        if (!is_string($v) || !preg_match('/ficheiro|imagem|foto|src|capa|img|fundo|banner/i', $c)) continue;
        if (preg_match('#^https?://#i', trim($v))) continue;   // fonte externa (Commons, Flickr)
        if (preg_match_all('/[^\/\s"\',]+\.(?:jpe?g|png|webp|gif)\b/i', $v, $m)) foreach ($m[0] as $n) $ficheiros[$n] = true;
    }
}
echo "\nLinhas com o autor: " . count($creditos) . "   Fotografias: " . count($ficheiros) . "\n";
foreach (array_keys($ficheiros) as $n) echo "  - $n\n";
foreach ($creditos as [$t, $pk, $col]) echo "    (crédito em $t #$pk.$col)\n";
if (!$ficheiros && !$creditos) { echo "Nada a fazer.\n"; exit; }

// 3. onde aparece cada ficheiro
$usos = [];
foreach ($tabelas as $t => $info) {
    if (in_array($t, $ignorar, true) || !$info['pk'] || !$info['texto']) continue;
    foreach ($info['texto'] as $col) {
        foreach (array_keys($ficheiros) as $n) {
            $st = $pdo->prepare("SELECT {$q($info['pk'])} AS pk, {$q($col)} AS v FROM {$q($t)} WHERE {$q($col)} LIKE ?");
            $st->execute(['%' . $n . '%']);
            foreach ($st as $r) $usos["$t|{$r['pk']}|$col"] = [$t, $r['pk'], $col, $r['v']];
        }
    }
}

// tabelas em que cada linha É uma fotografia (desativa-se a linha inteira)
$linhaEhFoto = fn(string $t, string $col) => preg_match('/^(galeria_imagens|creditos_imagens)$|slide|_fotos$|_imagens$/i', $t)
    && preg_match('/ficheiro|imagem|foto|src/i', $col);

$acoes = [];
foreach ($usos as [$t, $pk, $col, $v]) {
    $pkCol = $tabelas[$t]['pk'];
    $temAtivo = in_array('ativo', $tabelas[$t]['todas'], true);
    $nomes = array_values(array_filter(array_keys($ficheiros), fn($n) => str_contains((string)$v, $n)));
    $so = trim((string)$v);
    $soCaminho = count($nomes) === 1 && preg_match('#^[^\s<>"\',]*' . preg_quote($nomes[0], '#') . '$#i', $so);
    if ($soCaminho && $linhaEhFoto($t, $col)) {
        $acoes[] = [$t, $pk, $temAtivo ? "UPDATE {$q($t)} SET ativo = 0 WHERE {$q($pkCol)} = ?" : "DELETE FROM {$q($t)} WHERE {$q($pkCol)} = ?", [$pk], $temAtivo ? "$t #$pk: desativada ($so)" : "$t #$pk: apagada ($so)"];
    } elseif ($soCaminho && $t === 'galeria_albuns' && $col === 'capa') {
        // capa do álbum: passa a ser outra fotografia do mesmo álbum que fica; sem nenhuma, o álbum sai
        $outras = $pdo->prepare("SELECT ficheiro FROM galeria_imagens WHERE album_id = ? AND ativo = 1 ORDER BY ordem, id");
        $outras->execute([$pk]);
        $nova = '';
        foreach ($outras->fetchAll(PDO::FETCH_COLUMN) as $f) {
            if (!array_filter(array_keys($ficheiros), fn($n) => str_contains((string)$f, $n))) { $nova = $f; break; }
        }
        $acoes[] = $nova !== ''
            ? [$t, $pk, "UPDATE {$q($t)} SET capa = ? WHERE {$q($pkCol)} = ?", [$nova, $pk], "$t #$pk: capa passa a $nova"]
            : [$t, $pk, "UPDATE {$q($t)} SET capa = '', ativo = 0 WHERE {$q($pkCol)} = ?", [$pk], "$t #$pk: álbum desativado (só tinha fotografias deste autor)"];
    } elseif ($soCaminho) {
        $extra = '';
        foreach (['imagem_credito', 'credito', 'foto_credito', 'imagem_fonte'] as $cc) if (in_array($cc, $tabelas[$t]['todas'], true)) $extra .= ", {$q($cc)} = ''";
        $acoes[] = [$t, $pk, "UPDATE {$q($t)} SET {$q($col)} = ''$extra WHERE {$q($pkCol)} = ?", [$pk], "$t #$pk.$col: fotografia tirada, fica sem foto ($so)"];
        // tabelas chave/valor (tema_config): o crédito da foto vive na chave «<chave>_credito»
        if (in_array('chave', $tabelas[$t]['todas'], true)) {
            $ch = $linhaDe($t, $pk)['chave'] ?? '';
            $cr = $pdo->prepare("SELECT {$q($pkCol)} FROM {$q($t)} WHERE chave = ?");
            $cr->execute([$ch . '_credito']);
            if (($pkCr = $cr->fetchColumn()) !== false) $acoes[] = [$t, $pkCr, "UPDATE {$q($t)} SET {$q($col)} = '' WHERE {$q($pkCol)} = ?", [$pkCr], "$t #$pkCr: crédito da fotografia ({$ch}_credito) apagado"];
        }
    } else {
        $novo = (string)$v;
        $j = json_decode($novo, true);
        foreach ($nomes as $n) {
            if (is_array($j)) {
                $j = array_values(array_filter($j, fn($e) => !str_contains(json_encode($e, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $n)));
            } elseif (str_contains($novo, '<')) {
                $novo = preg_replace('#<figure\b[^>]*>(?:(?!</figure>).)*' . preg_quote($n, '#') . '(?:(?!</figure>).)*</figure>#is', '', $novo);
                $novo = preg_replace('#<img\b[^>]*' . preg_quote($n, '#') . '[^>]*>#i', '', $novo);
            } else {
                $partes = preg_split('/\s*[,;\n]\s*/', $novo);
                $novo = implode(',', array_filter($partes, fn($p) => !str_contains($p, $n)));
            }
        }
        if (is_array($j)) $novo = json_encode($j, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($novo === (string)$v) { echo "  ATENÇÃO: $t #$pk.$col menciona a foto mas não sei tirá-la (ver à mão)\n"; continue; }
        $acoes[] = [$t, $pk, "UPDATE {$q($t)} SET {$q($col)} = ? WHERE {$q($pkCol)} = ?", [$novo, $pk], "$t #$pk.$col: tirada da lista/texto"];
    }
}
// linhas com o crédito do autor que não foram tocadas: desativar se forem «linhas de foto»; senão limpar o crédito
foreach ($creditos as [$t, $pk, $col]) {
    $tocada = array_filter($acoes, fn($a) => $a[0] === $t && (string)$a[1] === (string)$pk);
    // a linha foi tocada mas o texto com o nome do autor fica (ex.: descrição de um álbum): avisar
    $desativada = array_filter($tocada, fn($a) => str_contains($a[2], 'ativo = 0') || str_starts_with($a[2], 'DELETE'));
    $mesmaColuna = array_filter($tocada, fn($a) => str_contains($a[2], "SET {$q($col)} = ''"));
    if (!$desativada && !$mesmaColuna && !preg_match('/ficheiro|imagem|foto|src|capa|credito|titular|titulo/i', $col)) {
        // texto corrido (descrição de um ponto, de um álbum): tira a linha «Foto: autor…» e o nome nas listas de autores
        $v = (string)$linhaDe($t, $pk)[$col];
        $re = '(?:' . $padrao . ')';
        $novo = preg_replace('/^[ \t]*(?:Fotografia:\s*)?(?:Foto|Fotografia|Imagem)\s*:[^\n]*' . $re . '[^\n]*\R?/imu', '', $v);
        $novo = preg_replace('/' . $re . '(?:,\s+|\s+e\s+)/u', '', $novo);
        $novo = preg_replace('/(?:,\s+|\s+e\s+)' . $re . '/u', '', $novo);
        $novo = rtrim($novo) . (str_ends_with($v, "\n") ? "\n" : '');
        if ($novo !== $v && !preg_match('/' . $re . '/u', $novo)) {
            $acoes[] = [$t, $pk, "UPDATE {$q($t)} SET {$q($col)} = ? WHERE {$q($tabelas[$t]['pk'])} = ?", [$novo, $pk], "$t #$pk.$col: tirado o crédito do autor do texto"];
            continue;
        }
        if ($tocada) { echo "  ATENÇÃO: $t #$pk.$col continua a falar do autor (rever o texto)\n"; continue; }
    }
    if ($tocada) continue;
    if ($linhaEhFoto($t, 'ficheiro') && in_array('ativo', $tabelas[$t]['todas'], true)) {
        $acoes[] = [$t, $pk, "UPDATE {$q($t)} SET ativo = 0 WHERE {$q($tabelas[$t]['pk'])} = ?", [$pk], "$t #$pk: crédito desativado"];
    } else {
        echo "  ATENÇÃO: $t #$pk.$col tem o nome do autor mas nenhuma foto associada (ver à mão)\n";
    }
}

// álbuns que ficam sem nenhuma fotografia ativa (e cuja capa não foi tratada acima): saem também
if (isset($tabelas['galeria_albuns'], $tabelas['galeria_imagens'])) {
    $saem = [];
    foreach ($acoes as $a) if ($a[0] === 'galeria_imagens') $saem[(string)$a[1]] = true;
    if ($saem) {
        $porAlbum = $pdo->query("SELECT album_id, id FROM galeria_imagens WHERE ativo = 1")->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_COLUMN);
        foreach ($porAlbum as $alb => $ids) {
            $ficam = array_filter($ids, fn($i) => !isset($saem[(string)$i]));
            if ($ficam || array_filter($acoes, fn($a) => $a[0] === 'galeria_albuns' && (string)$a[1] === (string)$alb)) continue;
            $acoes[] = ['galeria_albuns', $alb, "UPDATE `galeria_albuns` SET ativo = 0 WHERE id = ?", [$alb], "galeria_albuns #$alb: álbum desativado (fica sem fotografias)"];
        }
    }
}
// slides: avisar se a página inicial fica sem nenhum
if (isset($tabelas['slides_homepage'])) {
    $tiram = array_map(fn($a) => (string)$a[1], array_filter($acoes, fn($a) => $a[0] === 'slides_homepage'));
    $ativos = $pdo->query("SELECT id FROM slides_homepage WHERE ativo = 1")->fetchAll(PDO::FETCH_COLUMN);
    $restam = array_diff(array_map('strval', $ativos), $tiram);
    if ($tiram) echo "  Slides: saem " . count($tiram) . ", ficam " . count($restam) . ($restam ? '' : '  <-- ATENÇÃO: a página inicial fica sem slides') . "\n";
}

echo "\nAlterações na BD: " . count($acoes) . "\n";
foreach ($acoes as $a) echo "  - {$a[4]}\n";

// ficheiros no disco (original + miniaturas)
$apagar = [];
$dirs = ['assets/img', 'assets/img/galeria', 'assets/img/pontos', 'assets/img/memoria', 'assets/img/slides', 'assets/img/separadores',
         'uploads', 'uploads/assoc', 'uploads/separadores', 'uploads/galeria', 'uploads/slides', 'uploads/pontos', 'uploads/noticias', 'uploads/memoria'];
foreach (array_keys($ficheiros) as $n) {
    foreach ($dirs as $d) {
        $f = "$d/$n";
        $minis = glob($raiz . '/assets/img/miniaturas/' . substr(md5('/' . $f), 0, 12) . '-*') ?: [];   // ficam mesmo sem o original (já saiu com o pull)
        if (is_file($raiz . '/' . $f)) $apagar[] = $f;
        foreach ($minis as $m) $apagar[] = substr($m, strlen($raiz) + 1);
    }
}
$apagar = array_values(array_unique($apagar));
echo "\nFicheiros: " . count($apagar) . "\n";
foreach ($apagar as $f) echo "  - $f" . (isset($noGit[$f]) ? '  (no git: sai com o pull)' : '') . "\n";

if (!$aplicar) { echo "\nSimulação. Para aplicar: acrescentar --aplicar\n"; exit; }

$copia = [];
foreach ($acoes as [$t, $pk]) $copia[$t][$pk] = $linhaDe($t, $pk);
$fcopia = $raiz . '/deploy/_retirado_' . date('Ymd_His') . '.json';
file_put_contents($fcopia, json_encode(['autor' => $padrao, 'linhas' => $copia, 'ficheiros' => $apagar], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
echo "\nCópia das linhas: deploy/" . basename($fcopia) . "\n";

$pdo->beginTransaction();
foreach ($acoes as $a) $pdo->prepare($a[2])->execute($a[3]);
$pdo->commit();
$n = 0;
foreach ($apagar as $f) if (!isset($noGit[$f]) && @unlink($raiz . '/' . $f)) $n++;
echo "FEITO: " . count($acoes) . " alterações na BD, $n ficheiros apagados (os do git saem com o pull).\n";
