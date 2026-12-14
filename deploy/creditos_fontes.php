<?php
/**
 * Regista a fonte (ligação para a original) dos créditos de imagens (14/12/2026).
 *
 * Porquê: as licenças CC BY pedem a ligação para a original; dezenas de fotos do Commons tinham só autor e licença.
 * Para cada entrada do JSON grava uma linha em creditos_imagens (que tem prioridade sobre o crédito da galeria):
 * se já existe linha para o ficheiro, acerta titular/licença/fonte; senão acrescenta-a.
 *
 * Uso (na pasta do site):
 *   php deploy/creditos_fontes.php deploy/creditos_fontes_20261214.json            só mostra o que faria
 *   php deploy/creditos_fontes.php deploy/creditos_fontes_20261214.json --aplicar  faz
 * JSON: [{"ficheiro": "assets/img/x.jpg", "onde": "Galeria — X", "titular": "...", "licenca": "CC BY-SA 4.0",
 *         "fonte_url": "https://commons.wikimedia.org/wiki/File:..."}, ...]
 */

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$json = $argv[1] ?? '';
$aplicar = in_array('--aplicar', $argv, true);
$raiz = realpath(__DIR__ . '/..');
chdir($raiz);
if ($json === '' || !is_file($json)) { fwrite(STDERR, "Falta o ficheiro JSON.\n"); exit(1); }
$lista = json_decode(file_get_contents($json), true);
if (!is_array($lista)) { fwrite(STDERR, "JSON inválido.\n"); exit(1); }
require $raiz . '/includes/db.php';
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
echo ($aplicar ? 'A APLICAR' : 'SIMULAÇÃO (nada muda)') . ' — BD ' . $pdo->query('SELECT DATABASE()')->fetchColumn() . "\n";

$novos = 0; $acertados = 0; $iguais = 0; $semFicheiro = 0;
$ver = $pdo->prepare('SELECT * FROM creditos_imagens WHERE ficheiro = ?');
$ins = $pdo->prepare('INSERT INTO creditos_imagens (ficheiro, onde, titular, licenca, fonte_url, nota, ativo) VALUES (?, ?, ?, ?, ?, NULL, 1)');
$upd = $pdo->prepare('UPDATE creditos_imagens SET titular = ?, licenca = ?, fonte_url = ? WHERE id = ?');
if ($aplicar) $pdo->beginTransaction();
foreach ($lista as $e) {
    $f = ltrim((string)($e['ficheiro'] ?? ''), '/');
    if ($f === '' || empty($e['titular']) || empty($e['fonte_url'])) continue;
    if (!is_file($raiz . '/' . $f)) { $semFicheiro++; echo "  (não existe neste site: $f)\n"; continue; }
    $ver->execute([$f]);
    $r = $ver->fetch(PDO::FETCH_ASSOC);
    if (!$r) {
        $novos++; echo "  + $f — {$e['titular']} ({$e['licenca']})\n";
        if ($aplicar) $ins->execute([$f, $e['onde'] ?? null, $e['titular'], $e['licenca'] ?? null, $e['fonte_url']]);
    } elseif ($r['titular'] !== $e['titular'] || (string)$r['licenca'] !== (string)($e['licenca'] ?? '') || (string)$r['fonte_url'] !== $e['fonte_url']) {
        $acertados++; echo "  ~ $f (linha #{$r['id']})\n";
        if ($aplicar) $upd->execute([$e['titular'], $e['licenca'] ?? null, $e['fonte_url'], $r['id']]);
    } else {
        $iguais++;
    }
}
if ($aplicar) $pdo->commit();
echo "\nNovos: $novos   Acertados: $acertados   Já certos: $iguais   Sem ficheiro: $semFicheiro\n";
echo $aplicar ? "FEITO.\n" : "Simulação. Para aplicar: acrescentar --aplicar\n";
