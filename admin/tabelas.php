<?php
/**
 * Sistema › Tabelas — 16/12/2026, CORE (ideia do Pedro Prates).
 *
 * Os «tipos» que aparecem nas listas do backoffice e do site, geridos por cada Junta à sua medida:
 *   - tipos dos documentos da Freguesia e da Assembleia (tabela documentos_tipos, migração 099);
 *   - nas ocorrências: categorias, assuntos, ações, entidades externas e etiquetas (tabelas ocorrencias_*).
 * Em cada um: acrescentar, mudar o nome, subir/descer, ocultar/mostrar e apagar.
 *
 * Regras:
 *   - Mudar o nome muda-o também onde está guardado como texto (documentos.categoria, pedidos_junta.categoria…).
 *   - Um tipo de documento com documentos só se apaga escolhendo para que tipo passam (nenhum documento fica sem tipo).
 *   - Nas ocorrências, apagar não mexe nas ocorrências antigas (guardam o nome com que foram feitas), exceto as
 *     etiquetas, que saem das ocorrências que as tinham. Apagar uma categoria apaga os seus assuntos.
 *   - Estados e prioridades ficam de fora: o código depende dos seus códigos (barra de estado, cores). Só a GesGov os
 *     muda, em ocorrencias_config.php.
 * Permissão: a de Sistema (como as outras configurações).
 */
$adminPageTitle = "Tabelas";
$adminActive = "tabelas";
require_once "includes/header.php";

if (!podeAceder('sistema')) {
    echo '<p>Sem permissão para gerir as tabelas.</p>';
    require_once "includes/footer.php";
    exit;
}

if (empty($_SESSION['tabelas_token'])) $_SESSION['tabelas_token'] = bin2hex(random_bytes(16));
$token = $_SESSION['tabelas_token'];

/* ---------- As listas ---------- */
$listas = [
    'freguesia' => [
        'grupo' => 'freguesia', 'tabela' => 'documentos_tipos', 'col' => 'nome', 'max' => 120, 'escopo' => ['area' => 'freguesia'],
        'menu' => 'Documentos da Freguesia', 'titulo' => 'Tipos dos documentos da Freguesia',
        'texto' => 'Cada documento tem um tipo. Na página pública os documentos aparecem agrupados por tipo, por esta ordem.',
        'novo' => 'Tipo novo', 'exemplo' => 'por exemplo: Contas de Gerência', 'site' => '/freguesia-documentos.php',
        'oculto' => 'Oculto: não aparece para escolher em documentos novos. Os documentos que já o têm continuam no site.',
        'un' => ['documento', 'documentos'], 'mover' => true,
        'uso' => "SELECT categoria AS k, COUNT(*) AS n FROM documentos WHERE area = 'freguesia' GROUP BY categoria",
        'renomear' => ["UPDATE documentos SET categoria = :novo WHERE area = 'freguesia' AND categoria = :velho"],
    ],
    'assembleia' => [
        'grupo' => 'assembleia', 'tabela' => 'documentos_tipos', 'col' => 'nome', 'max' => 120, 'escopo' => ['area' => 'assembleia'],
        'menu' => 'Documentos da Assembleia', 'titulo' => 'Tipos dos documentos da Assembleia',
        'texto' => 'Os tipos dos documentos da Assembleia de Freguesia (convocatórias, atas…). Na página pública aparecem por esta ordem.',
        'novo' => 'Tipo novo', 'exemplo' => 'por exemplo: Moções', 'site' => '/assembleia-documentos.php',
        'oculto' => 'Oculto: não aparece para escolher em documentos novos. Os documentos que já o têm continuam no site.',
        'un' => ['documento', 'documentos'], 'mover' => true,
        'uso' => "SELECT categoria AS k, COUNT(*) AS n FROM assembleia_documentos GROUP BY categoria",
        'renomear' => ["UPDATE assembleia_documentos SET categoria = :novo WHERE categoria = :velho"],
    ],
    'categorias' => [
        'grupo' => 'ocorrencias', 'tabela' => 'ocorrencias_categorias', 'col' => 'designacao', 'max' => 100, 'escopo' => [],
        'menu' => 'Categorias', 'titulo' => 'Categorias das ocorrências',
        'texto' => 'O que o cidadão escolhe primeiro ao comunicar uma ocorrência. Os assuntos de cada categoria estão no separador «Assuntos».',
        'novo' => 'Categoria nova', 'exemplo' => 'por exemplo: Animais errantes', 'site' => '/pedidos.php',
        'oculto' => 'Oculta: deixa de aparecer no formulário do site e do backoffice.',
        'un' => ['ocorrência', 'ocorrências'], 'mover' => false,
        'uso' => "SELECT categoria AS k, COUNT(*) AS n FROM pedidos_junta GROUP BY categoria",
        'renomear' => ["UPDATE pedidos_junta SET categoria = :novo WHERE categoria = :velho"],
        'apagar' => ["DELETE FROM ocorrencias_assuntos WHERE categoria_id = :id"],
        'aviso_apagar' => 'As ocorrências antigas desta categoria mantêm o nome. Os assuntos da categoria também são apagados.',
    ],
    'assuntos' => [
        'grupo' => 'ocorrencias', 'tabela' => 'ocorrencias_assuntos', 'col' => 'designacao', 'max' => 150, 'escopo' => ['categoria_id' => null],
        'menu' => 'Assuntos', 'titulo' => 'Assuntos de cada categoria',
        'texto' => 'Depois de escolher a categoria, o cidadão pode escolher o assunto (por exemplo, «Candeeiro fundido» em Iluminação pública).',
        'novo' => 'Assunto novo', 'exemplo' => 'por exemplo: Candeeiro fundido', 'site' => '/pedidos.php',
        'oculto' => 'Oculto: deixa de aparecer no formulário.',
        'un' => ['ocorrência', 'ocorrências'], 'mover' => false,
        'uso' => "SELECT CONCAT(categoria, '|', subcategoria) AS k, COUNT(*) AS n FROM pedidos_junta WHERE subcategoria IS NOT NULL GROUP BY categoria, subcategoria",
        'renomear' => ["UPDATE pedidos_junta SET subcategoria = :novo WHERE subcategoria = :velho AND categoria = :categoria"],
        'aviso_apagar' => 'As ocorrências antigas com este assunto mantêm o nome.',
    ],
    'acoes' => [
        'grupo' => 'ocorrencias', 'tabela' => 'ocorrencias_acoes', 'col' => 'designacao', 'max' => 100, 'escopo' => [],
        'menu' => 'Ações', 'titulo' => 'Ações',
        'texto' => 'O que a Junta decide fazer com uma ocorrência (escolhe-se na página da ocorrência).',
        'novo' => 'Ação nova', 'exemplo' => 'por exemplo: Pedir orçamento', 'site' => '',
        'oculto' => 'Oculta: deixa de aparecer para escolher.',
        'un' => ['ocorrência', 'ocorrências'], 'mover' => false,
        'uso' => "SELECT acao AS k, COUNT(*) AS n FROM pedidos_junta WHERE acao IS NOT NULL GROUP BY acao",
        'renomear' => ["UPDATE pedidos_junta SET acao = :novo WHERE acao = :velho"],
        'aviso_apagar' => 'As ocorrências antigas mantêm o nome desta ação.',
    ],
    'entidades' => [
        'grupo' => 'ocorrencias', 'tabela' => 'ocorrencias_entidades_externas', 'col' => 'designacao', 'max' => 150, 'escopo' => [], 'email' => true,
        'menu' => 'Entidades externas', 'titulo' => 'Entidades externas',
        'texto' => 'A quem cabe resolver a ocorrência (competência) e a quem se pode enviar por email.',
        'novo' => 'Entidade nova', 'exemplo' => 'por exemplo: Proteção Civil Municipal', 'site' => '',
        'oculto' => 'Oculta: deixa de aparecer para escolher.',
        'un' => ['ocorrência', 'ocorrências'], 'mover' => false,
        'uso' => "SELECT competencia AS k, COUNT(*) AS n FROM pedidos_junta WHERE competencia IS NOT NULL GROUP BY competencia",
        'renomear' => ["UPDATE pedidos_junta SET competencia = :novo WHERE competencia = :velho"],
        'aviso_apagar' => 'As ocorrências antigas mantêm o nome desta entidade.',
    ],
    'tags' => [
        'grupo' => 'ocorrencias', 'tabela' => 'ocorrencias_tags', 'col' => 'designacao', 'max' => 100, 'escopo' => [],
        'menu' => 'Etiquetas', 'titulo' => 'Etiquetas',
        'texto' => 'Marcas internas para encontrar ocorrências (não aparecem no site).',
        'novo' => 'Etiqueta nova', 'exemplo' => 'por exemplo: Inverno', 'site' => '',
        'oculto' => 'Oculta: deixa de aparecer para escolher.',
        'un' => ['ocorrência', 'ocorrências'], 'mover' => false, 'uso_id' => true,
        'uso' => "SELECT tag_id AS k, COUNT(*) AS n FROM pedidos_tags GROUP BY tag_id",
        'renomear' => [],
        'apagar' => ["DELETE FROM pedidos_tags WHERE tag_id = :id"],
        'aviso_apagar' => 'A etiqueta sai das ocorrências que a tinham.',
    ],
];
$grupos = ['freguesia' => 'Documentos da Freguesia', 'assembleia' => 'Documentos da Assembleia', 'ocorrencias' => 'Ocorrências'];

$lista = $_GET['lista'] ?? '';
if (!isset($listas[$lista])) {
    $tab = $_GET['tab'] ?? 'freguesia';
    $lista = $tab === 'ocorrencias' ? 'categorias' : ($tab === 'assembleia' ? 'assembleia' : 'freguesia');
}
$L = $listas[$lista];
$tabela = $L['tabela'];
$col = $L['col'];
$url = 'tabelas.php?lista=' . $lista;

/** Categorias das ocorrências (para os assuntos): id => designação. */
function tabCategorias(PDO $pdo): array
{
    return $pdo->query("SELECT id, designacao FROM ocorrencias_categorias ORDER BY ordem ASC, designacao ASC")->fetchAll(PDO::FETCH_KEY_PAIR);
}

/** Linhas de uma lista (no seu âmbito), pela ordem. */
function tabLinhas(PDO $pdo, array $L, array $escopo): array
{
    $where = []; $p = [];
    foreach ($escopo as $c => $v) { $where[] = "`$c` = ?"; $p[] = $v; }
    $st = $pdo->prepare("SELECT * FROM `{$L['tabela']}`" . ($where ? " WHERE " . implode(' AND ', $where) : "") . " ORDER BY ordem ASC, `{$L['col']}` ASC");
    $st->execute($p);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/** Âmbito de uma linha (área do tipo de documento, ou categoria do assunto). */
function tabEscopoDe(array $L, array $linha): array
{
    $e = [];
    foreach ($L['escopo'] as $c => $v) $e[$c] = $v ?? $linha[$c];
    return $e;
}

/** Mapa de utilização de uma lista: chave (nome em minúsculas, «categoria|assunto», ou id da etiqueta) => quantas vezes. */
function tabMapaUso(PDO $pdo, array $L): array
{
    $uso = [];
    foreach ($pdo->query($L['uso'])->fetchAll(PDO::FETCH_ASSOC) as $u) {
        $k = !empty($L['uso_id']) ? (string)(int)$u['k'] : mb_strtolower(trim((string)$u['k']));
        $uso[$k] = ($uso[$k] ?? 0) + (int)$u['n'];
    }
    return $uso;
}

/** Quantos documentos/ocorrências usam esta linha. */
function tabUso(PDO $pdo, array $L, string $lista, array $r, ?array $mapa = null): int
{
    $mapa = $mapa ?? tabMapaUso($pdo, $L);
    if (!empty($L['uso_id'])) return $mapa[(string)(int)$r['id']] ?? 0;
    $nome = mb_strtolower(trim((string)$r[$L['col']]));
    if ($lista === 'assuntos') $nome = mb_strtolower(trim((string)(tabCategorias($pdo)[$r['categoria_id']] ?? ''))) . '|' . $nome;
    return $mapa[$nome] ?? 0;
}

/* ---------- Ações (POST com token; depois volta à lista) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aviso = ['erro', 'A página esteve aberta muito tempo. Volte a tentar.'];
    if (hash_equals($token, (string)($_POST['token'] ?? ''))) {
        $acao = (string)($_POST['acao'] ?? '');
        $id = (int)($_POST['id'] ?? 0);
        $linha = null;
        if ($id) {
            $st = $pdo->prepare("SELECT * FROM `$tabela` WHERE id = ?");
            $st->execute([$id]);
            $linha = $st->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($linha) foreach ($L['escopo'] as $c => $v) if ($v !== null && $linha[$c] !== $v) $linha = null;   // tipo de outra área
        }
        $nome = trim(preg_replace('/\s+/u', ' ', (string)($_POST['nome'] ?? '')));
        $email = trim((string)($_POST['email'] ?? ''));

        // Já existe outro com este nome (no mesmo âmbito)?
        $existe = function (array $escopo, string $nome, int $excluir = 0) use ($pdo, $tabela, $col, $L): bool {
            $where = ["`$col` = ?"]; $p = [$nome];
            foreach ($escopo as $c => $v) { $where[] = "`$c` = ?"; $p[] = $v; }   // área do tipo / categoria do assunto
            if ($excluir) { $where[] = "id <> ?"; $p[] = $excluir; }
            $st = $pdo->prepare("SELECT COUNT(*) FROM `$tabela` WHERE " . implode(' AND ', $where));
            $st->execute($p);
            return (int)$st->fetchColumn() > 0;
        };
        $validarNome = function () use ($nome, $L): ?string {
            if ($nome === '') return 'Escreva o nome.';
            if (mb_strlen($nome) > $L['max']) return 'O nome é demasiado comprido (no máximo ' . $L['max'] . ' caracteres).';
            return null;
        };
        $validarEmail = function () use ($email, $L): ?string {
            if (empty($L['email']) || $email === '') return null;
            return filter_var($email, FILTER_VALIDATE_EMAIL) ? null : 'O email não é válido. Escreva-o assim: nome@entidade.pt';
        };

        try {
            if ($acao === 'acrescentar') {
                $escopo = [];
                foreach ($L['escopo'] as $c => $v) $escopo[$c] = $v ?? (int)($_POST[$c] ?? 0);
                if ($lista === 'assuntos' && !isset(tabCategorias($pdo)[$escopo['categoria_id']])) {
                    $aviso = ['erro', 'Escolha a categoria do assunto.'];
                } elseif ($erro = $validarNome() ?? $validarEmail()) {
                    $aviso = ['erro', $erro];
                } elseif ($existe($escopo, $nome)) {
                    $aviso = ['erro', 'Já existe «' . $nome . '». Escolha outro nome.'];
                } else {
                    $linhas = tabLinhas($pdo, $L, $escopo);
                    $ordem = $linhas ? max(array_map(fn($r) => (int)$r['ordem'], $linhas)) + 1 : 1;
                    $cols = array_merge(array_keys($escopo), [$col, 'ordem']);
                    $vals = array_merge(array_values($escopo), [$nome, $ordem]);
                    if (!empty($L['email'])) { $cols[] = 'email'; $vals[] = $email !== '' ? $email : null; }
                    $pdo->prepare("INSERT INTO `$tabela` (`" . implode('`, `', $cols) . "`) VALUES (" . implode(', ', array_fill(0, count($vals), '?')) . ")")->execute($vals);
                    $aviso = ['ok', '«' . $nome . '» acrescentado no fim da lista.'];
                }
            } elseif (!$linha) {
                $aviso = ['erro', 'Esse registo já não existe. A lista foi atualizada.'];
            } elseif ($acao === 'renomear') {
                $velho = (string)$linha[$col];
                if ($erro = $validarNome() ?? $validarEmail()) {
                    $aviso = ['erro', $erro];
                } elseif ($existe(tabEscopoDe($L, $linha), $nome, $id)) {
                    $aviso = ['erro', 'Já existe «' . $nome . '». Para juntar os dois, apague este e escolha o outro para os documentos.'];
                } else {
                    $pdo->beginTransaction();
                    $sql = "UPDATE `$tabela` SET `$col` = ?" . (!empty($L['email']) ? ", email = ?" : "") . " WHERE id = ?";
                    $pdo->prepare($sql)->execute(!empty($L['email']) ? [$nome, $email !== '' ? $email : null, $id] : [$nome, $id]);
                    $mudados = 0;
                    if ($nome !== $velho) {
                        foreach ($L['renomear'] as $q) {
                            $p = [':novo' => $nome, ':velho' => $velho];
                            if (strpos($q, ':categoria') !== false) $p[':categoria'] = tabCategorias($pdo)[$linha['categoria_id']] ?? '';
                            $st = $pdo->prepare($q);
                            $st->execute($p);
                            $mudados += $st->rowCount();
                        }
                    }
                    $pdo->commit();
                    $aviso = ['ok', $nome === $velho ? 'Guardado.' : 'Nome mudado para «' . $nome . '»' . ($mudados ? ' (também em ' . $mudados . ' ' . $L['un'][$mudados === 1 ? 0 : 1] . ')' : '') . '.'];
                }
            } elseif ($acao === 'subir' || $acao === 'descer') {
                $linhas = tabLinhas($pdo, $L, tabEscopoDe($L, $linha));
                $ids = array_map(fn($r) => (int)$r['id'], $linhas);
                $i = array_search($id, $ids, true);
                $j = $acao === 'subir' ? $i - 1 : $i + 1;
                if ($i !== false && isset($ids[$j])) {
                    [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
                    $st = $pdo->prepare("UPDATE `$tabela` SET ordem = ? WHERE id = ?");
                    foreach ($ids as $k => $idOrdem) $st->execute([$k + 1, $idOrdem]);   // renumera 1, 2, 3… (sem repetidos)
                }
                $aviso = ['ok', '«' . $linha[$col] . '» ' . ($acao === 'subir' ? 'subiu' : 'desceu') . ' na lista.'];
            } elseif ($acao === 'estado') {
                $pdo->prepare("UPDATE `$tabela` SET ativo = 1 - ativo WHERE id = ?")->execute([$id]);
                $aviso = ['ok', '«' . $linha[$col] . '» ' . ((int)$linha['ativo'] ? 'ficou oculto.' : 'voltou a aparecer.')];
            } elseif ($acao === 'apagar') {
                $velho = (string)$linha[$col];
                $n = tabUso($pdo, $L, $lista, $linha);
                if ($L['mover'] && $n > 0) {
                    $destino = (int)($_POST['destino'] ?? 0);
                    $st = $pdo->prepare("SELECT * FROM `$tabela` WHERE id = ? AND id <> ?");
                    $st->execute([$destino, $id]);
                    $alvo = $st->fetch(PDO::FETCH_ASSOC);
                    if (!$alvo || tabEscopoDe($L, $alvo) !== tabEscopoDe($L, $linha)) {
                        $aviso = ['erro', 'Escolha para que tipo ' . ($n === 1 ? 'passa o documento' : 'passam os ' . $n . ' documentos') . ' de «' . $velho . '».'];
                    } else {
                        $pdo->beginTransaction();
                        foreach ($L['renomear'] as $q) $pdo->prepare($q)->execute([':novo' => $alvo[$col], ':velho' => $velho]);
                        $pdo->prepare("DELETE FROM `$tabela` WHERE id = ?")->execute([$id]);
                        $pdo->commit();
                        $aviso = ['ok', ($n === 1 ? 'O documento' : 'Os ' . $n . ' documentos') . ' de «' . $velho . '» ' . ($n === 1 ? 'passou' : 'passaram') . ' para «' . $alvo[$col] . '», e o tipo foi apagado.'];
                    }
                } else {
                    $pdo->beginTransaction();
                    foreach ($L['apagar'] ?? [] as $q) $pdo->prepare($q)->execute([':id' => $id]);
                    $pdo->prepare("DELETE FROM `$tabela` WHERE id = ?")->execute([$id]);
                    $pdo->commit();
                    $aviso = ['ok', '«' . $velho . '» apagado.' . ($n && !empty($L['aviso_apagar']) ? ' ' . $L['aviso_apagar'] : '')];
                }
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('tabelas.php: ' . $e->getMessage());
            $aviso = ['erro', 'Não foi possível guardar. Volte a tentar; se continuar, fale com a GesGov.'];
        }
    }
    $_SESSION['tabelas_aviso'] = $aviso;
    header('Location: ' . $url . (!empty($id) && ($acao ?? '') !== 'apagar' ? '#t' . (int)$id : ''));
    exit;
}

/* ---------- Dados para mostrar ---------- */
try {
    $categoriasOco = tabCategorias($pdo);
    $uso = tabMapaUso($pdo, $L);
    if ($lista === 'assuntos') {
        $blocos = [];
        foreach ($categoriasOco as $cid => $cnome) $blocos[] = ['titulo' => $cnome, 'linhas' => tabLinhas($pdo, $L, ['categoria_id' => $cid]), 'categoria' => $cnome];
    } else {
        $blocos = [['titulo' => '', 'linhas' => tabLinhas($pdo, $L, $L['escopo']), 'categoria' => '']];
    }
} catch (Throwable $e) {
    echo '<p>As tabelas ainda não existem neste site: falta correr as migrações (php migrations/run.php).</p>';
    require_once "includes/footer.php";
    exit;
}
$usoDe = fn(array $r) => tabUso($pdo, $L, $lista, $r, $uso);
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
?>
<style>
.tab-sep{display:flex;flex-wrap:wrap;gap:4px;border-bottom:1px solid var(--adm-borda,#e4e8ee);margin:0 0 18px}
.tab-sep a{display:inline-flex;align-items:center;min-height:46px;padding:0 18px;font-weight:600;color:#475569;text-decoration:none;border-bottom:3px solid transparent;margin-bottom:-1px}
.tab-sep a[aria-current="page"]{color:var(--cor-principal,#355F3A);border-bottom-color:var(--cor-principal,#355F3A);font-weight:700}
.tab-sub{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 16px}
.tab-sub a{display:inline-flex;align-items:center;min-height:40px;padding:0 16px;border-radius:999px;border:1px solid var(--adm-borda,#e4e8ee);background:#fff;color:#1b2430;font-weight:600;font-size:14px;text-decoration:none}
.tab-sub a[aria-current="page"]{background:var(--cor-principal,#355F3A);border-color:var(--cor-principal,#355F3A);color:#fff}
.admin-main .table-box.tab-caixa,.table-box.tab-caixa{padding:22px 24px}
.tab-topo{display:flex;flex-wrap:wrap;justify-content:space-between;gap:10px 20px;align-items:flex-start;margin-bottom:16px}
.tab-topo h2{margin:0;font-size:20px}
.tab-topo p{margin:6px 0 0;color:#475569;max-width:720px}
.admin-main form.tab-novo,form.tab-novo{display:flex;flex-wrap:wrap;gap:10px;align-items:flex-start;background:#f7f8fa;border:1px solid #eef1f5;border-radius:14px;padding:14px;margin:0 0 16px;box-shadow:none}
.tab-novo .tab-campo{display:flex;flex-direction:column;gap:6px;flex:1 1 240px;margin:0}
.tab-novo label{font-weight:600;font-size:14px;margin:0}
.tab-novo input,.tab-novo select{min-height:44px;margin:0}
.tab-novo .adm-botao{min-height:44px;justify-content:center}
.tab-novo .tab-novo-botao{margin-top:26px}
.tab-bloco-titulo{margin:20px 0 6px;font-size:16px}
.tab-lista{list-style:none;margin:0;padding:0;border-top:1px solid #eef1f5}
.tab-linha{display:flex;flex-wrap:wrap;gap:10px 14px;align-items:center;padding:12px 6px;border-bottom:1px solid #eef1f5}
.tab-linha.oculto{background:#fafbfc}
.tab-linha.oculto .tab-nome{color:#475569}
.tab-ordem{display:flex;gap:4px}
.admin-main .tab-ordem button,.tab-apagar>summary{width:40px;height:40px;min-height:40px;display:inline-flex;align-items:center;justify-content:center;border:1px solid var(--adm-borda-forte,#cfd6df);border-radius:10px;background:#fff;color:#1b2430;cursor:pointer;padding:0;margin:0;box-shadow:none}
.admin-main .tab-ordem button:hover:not(:disabled){border-color:var(--cor-principal,#355F3A);color:var(--cor-principal,#355F3A);background:#fff}
.admin-main .tab-ordem button:disabled{opacity:.35;cursor:default}
.admin-main form.tab-ordem{display:flex;gap:4px;margin:0;padding:0;background:none;border:0;box-shadow:none}
.tab-info{flex:1 1 260px;min-width:0}
.tab-nome{font-weight:700}
.tab-pill{display:inline-block;margin-left:6px;font-size:12px;padding:2px 9px;border-radius:999px;background:#e2e8f0;color:#1e293b;font-weight:700;vertical-align:1px}
.tab-sub-texto{font-size:13px;color:#475569;margin-top:2px}
.tab-acoes{display:flex;flex-wrap:wrap;gap:6px;align-items:flex-start;justify-content:flex-end}
.tab-acoes form{margin:0;padding:0;background:none;border:0;box-shadow:none}
.tab-acoes .adm-botao{min-height:40px;padding:0 14px;font-size:14px;justify-content:center}
.tab-acoes .tab-larg{min-width:96px}
.tab-mudar>summary,.tab-apagar>summary{list-style:none}
.tab-mudar>summary::-webkit-details-marker,.tab-apagar>summary::-webkit-details-marker{display:none}
.tab-apagar>summary{border-color:#f1c4c4;color:#b91c1c}
.tab-painel{flex-basis:100%;order:9}
.admin-main form.tab-form,form.tab-form{display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end;margin:8px 0 0;padding:14px;background:#f8fafc;border:1px solid #e5e7eb;border-radius:12px;box-shadow:none}
.tab-form p{flex-basis:100%;margin:0;color:#334155;font-size:14px}
.tab-form .tab-campo{display:flex;flex-direction:column;gap:6px;flex:1 1 220px;margin:0}
.tab-form label{font-weight:600;font-size:14px;margin:0}
.tab-form input,.tab-form select{min-height:42px;margin:0}
.tab-form .adm-botao{min-height:42px;justify-content:center}
.tab-perigo{background:#b91c1c !important;border-color:#b91c1c !important;color:#fff !important}
.tab-fechado{margin-top:18px;padding:16px 18px;border:1px dashed #cbd5e1;border-radius:14px;background:#f8fafc;color:#334155}
.tab-aviso{padding:12px 16px;border-radius:12px;margin:0 0 16px;font-weight:700}
.tab-aviso.ok{background:#dcfce7;color:#166534}.tab-aviso.erro{background:#fee2e2;color:#991b1b}
@media (max-width:700px){.tab-novo .tab-novo-botao{margin-top:0}.tab-info{flex:1 1 0}.tab-acoes{justify-content:flex-start;flex-basis:100%}}
</style>

<?php if (!empty($_SESSION['tabelas_aviso'])): [$tipoAviso, $textoAviso] = $_SESSION['tabelas_aviso']; unset($_SESSION['tabelas_aviso']); ?>
    <div class="tab-aviso <?= $tipoAviso === 'ok' ? 'ok' : 'erro' ?>" role="<?= $tipoAviso === 'ok' ? 'status' : 'alert' ?>"><?= $h($textoAviso) ?></div>
<?php endif; ?>


<nav class="tab-sep" aria-label="Tabelas">
    <?php foreach ($grupos as $g => $rot): $alvo = $g === 'ocorrencias' ? 'categorias' : $g; ?>
        <a href="tabelas.php?lista=<?= $alvo ?>" <?= $L['grupo'] === $g ? 'aria-current="page"' : '' ?>><?= $h($rot) ?></a>
    <?php endforeach; ?>
</nav>

<?php if ($L['grupo'] === 'ocorrencias'): ?>
<nav class="tab-sub" aria-label="Tabelas das ocorrências">
    <?php foreach ($listas as $k => $x): if ($x['grupo'] !== 'ocorrencias') continue; ?>
        <a href="tabelas.php?lista=<?= $k ?>" <?= $k === $lista ? 'aria-current="page"' : '' ?>><?= $h($x['menu']) ?></a>
    <?php endforeach; ?>
</nav>
<?php endif; ?>

<div class="table-box tab-caixa">
    <div class="tab-topo">
        <div>
            <h2><?= $h($L['titulo']) ?></h2>
            <p><?= $h($L['texto']) ?></p>
        </div>
        <?php if ($L['site'] !== ''): ?>
            <a href="<?= $h($L['site']) ?>" target="_blank" rel="noopener">Ver no site <span class="adm-sr">(abre noutro separador)</span></a>
        <?php endif; ?>
    </div>

    <form method="post" data-sem-aviso class="tab-novo" action="<?= $h($url) ?>">
        <input type="hidden" name="token" value="<?= $h($token) ?>">
        <input type="hidden" name="acao" value="acrescentar">
        <?php if ($lista === 'assuntos'): ?>
            <div class="tab-campo" style="flex:0 1 260px">
                <label for="tab-categoria">Categoria</label>
                <select id="tab-categoria" name="categoria_id" required>
                    <option value="">Escolha a categoria</option>
                    <?php foreach ($categoriasOco as $cid => $cnome): ?><option value="<?= (int)$cid ?>"><?= $h($cnome) ?></option><?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
        <div class="tab-campo">
            <label for="tab-nome"><?= $h($L['novo']) ?></label>
            <input id="tab-nome" name="nome" maxlength="<?= (int)$L['max'] ?>" required aria-describedby="tab-nome-ex">
            <small id="tab-nome-ex" style="color:#475569"><?= $h(ucfirst($L['exemplo'])) ?></small>
        </div>
        <?php if (!empty($L['email'])): ?>
            <div class="tab-campo">
                <label for="tab-email">Email <span style="font-weight:400">(opcional)</span></label>
                <input id="tab-email" type="email" name="email" maxlength="255" autocomplete="off">
                <small style="color:#475569">Para enviar a ocorrência por email</small>
            </div>
        <?php endif; ?>
        <button class="adm-botao tab-novo-botao" type="submit">Acrescentar</button>
    </form>

    <?php foreach ($blocos as $bloco): $linhas = $bloco['linhas']; ?>
        <?php if ($bloco['titulo'] !== ''): ?><h3 class="tab-bloco-titulo"><?= $h($bloco['titulo']) ?></h3><?php endif; ?>
        <?php if (!$linhas): ?>
            <p style="color:#475569;margin:6px 0 12px"><?= $lista === 'assuntos' ? 'Esta categoria não tem assuntos.' : 'Ainda não há nenhum. Acrescente o primeiro acima.' ?></p>
            <?php continue; ?>
        <?php endif; ?>
        <ul class="tab-lista">
        <?php foreach ($linhas as $i => $r):
            $rid = (int)$r['id']; $nomeR = (string)$r[$col]; $ativo = (int)$r['ativo'] === 1;
            $n = $usoDe($r);
            $usoTxt = $n ? $n . ' ' . $L['un'][$n === 1 ? 0 : 1] : 'Sem ' . $L['un'][1];
            if ($lista === 'categorias') {
                $nAss = 0; foreach (tabLinhas($pdo, $listas['assuntos'], ['categoria_id' => $rid]) as $_) $nAss++;
                $usoTxt .= ' · ' . ($nAss ? $nAss . ' assunto' . ($nAss === 1 ? '' : 's') : 'sem assuntos');
            }
            $destinos = array_filter($linhas, fn($x) => (int)$x['id'] !== $rid); ?>
            <li class="tab-linha<?= $ativo ? '' : ' oculto' ?>" id="t<?= $rid ?>">
                <form method="post" data-sem-aviso class="tab-ordem" action="<?= $h($url) ?>">
                    <input type="hidden" name="token" value="<?= $h($token) ?>">
                    <input type="hidden" name="id" value="<?= $rid ?>">
                    <button type="submit" name="acao" value="subir" aria-label="Subir «<?= $h($nomeR) ?>»" <?= $i === 0 ? 'disabled' : '' ?>><i class="bi bi-chevron-up" aria-hidden="true"></i></button>
                    <button type="submit" name="acao" value="descer" aria-label="Descer «<?= $h($nomeR) ?>»" <?= $i === count($linhas) - 1 ? 'disabled' : '' ?>><i class="bi bi-chevron-down" aria-hidden="true"></i></button>
                </form>
                <div class="tab-info">
                    <div class="tab-nome"><?= $h($nomeR) ?><?php if (!$ativo): ?> <span class="tab-pill"><?= $L['un'][1] === 'documentos' || $lista === 'assuntos' ? 'Oculto' : 'Oculta' ?></span><?php endif; ?></div>
                    <div class="tab-sub-texto"><?= $h($usoTxt) ?><?php if (!empty($L['email']) && !empty($r['email'])): ?> · <?= $h($r['email']) ?><?php endif; ?></div>
                    <?php if (!$ativo): ?><div class="tab-sub-texto"><?= $h($L['oculto']) ?></div><?php endif; ?>
                </div>
                <div class="tab-acoes">
                    <details class="tab-mudar">
                        <summary class="adm-botao adm-botao--suave">Mudar o nome</summary>
                    </details>
                    <form method="post" data-sem-aviso action="<?= $h($url) ?>">
                        <input type="hidden" name="token" value="<?= $h($token) ?>">
                        <input type="hidden" name="id" value="<?= $rid ?>">
                        <button class="adm-botao adm-botao--suave tab-larg" type="submit" name="acao" value="estado"><?= $ativo ? 'Ocultar' : 'Mostrar' ?><span class="adm-sr"> «<?= $h($nomeR) ?>»</span></button>
                    </form>
                    <details class="tab-apagar">
                        <summary aria-label="Apagar «<?= $h($nomeR) ?>»"><i class="bi bi-trash3" aria-hidden="true"></i></summary>
                    </details>
                </div>
                <div class="tab-painel" data-painel="mudar" hidden>
                    <form method="post" data-sem-aviso class="tab-form" action="<?= $h($url) ?>">
                        <input type="hidden" name="token" value="<?= $h($token) ?>">
                        <input type="hidden" name="id" value="<?= $rid ?>">
                        <input type="hidden" name="acao" value="renomear">
                        <div class="tab-campo">
                            <label for="tn<?= $rid ?>">Nome novo</label>
                            <input id="tn<?= $rid ?>" name="nome" value="<?= $h($nomeR) ?>" maxlength="<?= (int)$L['max'] ?>" required>
                        </div>
                        <?php if (!empty($L['email'])): ?>
                            <div class="tab-campo">
                                <label for="te<?= $rid ?>">Email <span style="font-weight:400">(opcional)</span></label>
                                <input id="te<?= $rid ?>" type="email" name="email" value="<?= $h($r['email'] ?? '') ?>" maxlength="255">
                            </div>
                        <?php endif; ?>
                        <button class="adm-botao" type="submit">Guardar</button>
                        <?php if ($n && $L['renomear']): ?><p>O nome muda também <?= $n === 1 ? 'na ' . $L['un'][0] . ' que o tem' : 'nas ' . $n . ' ' . $L['un'][1] . ' que o têm' ?>.</p><?php endif; ?>
                    </form>
                </div>
                <div class="tab-painel" data-painel="apagar" hidden>
                    <form method="post" data-sem-aviso class="tab-form" action="<?= $h($url) ?>">
                        <input type="hidden" name="token" value="<?= $h($token) ?>">
                        <input type="hidden" name="id" value="<?= $rid ?>">
                        <input type="hidden" name="acao" value="apagar">
                        <?php if ($L['mover'] && $n > 0): ?>
                            <p><strong>«<?= $h($nomeR) ?>»</strong> tem <?= $n ?> <?= $L['un'][$n === 1 ? 0 : 1] ?>. Para não <?= $n === 1 ? 'ficar' : 'ficarem' ?> sem tipo, escolha para onde <?= $n === 1 ? 'passa' : 'passam' ?>:</p>
                            <div class="tab-campo">
                                <label for="td<?= $rid ?>">Passar para</label>
                                <select id="td<?= $rid ?>" name="destino" required>
                                    <option value="">Escolha o tipo</option>
                                    <?php foreach ($destinos as $d): ?><option value="<?= (int)$d['id'] ?>"><?= $h($d[$col]) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <button class="adm-botao tab-perigo" type="submit">Passar e apagar</button>
                        <?php else: ?>
                            <p>Apagar <strong>«<?= $h($nomeR) ?>»</strong>?<?= $n && !empty($L['aviso_apagar']) ? ' ' . $h($L['aviso_apagar']) : ($lista === 'categorias' ? ' Os assuntos da categoria também são apagados.' : '') ?></p>
                            <button class="adm-botao tab-perigo" type="submit">Apagar</button>
                        <?php endif; ?>
                    </form>
                </div>
            </li>
        <?php endforeach; ?>
        </ul>
    <?php endforeach; ?>

    <?php if ($L['grupo'] === 'ocorrencias'): ?>
        <div class="tab-fechado">
            <strong>Estados e prioridades</strong> (Pendente, Em análise, Resolvido, Arquivado; Crítico, Urgente, Normal, Baixo) não se mudam aqui:
            o site depende deles para a barra de estado e as cores. Se precisar de outro, fale com a GesGov.
            <?php if (isGesGov()): ?><br><a href="ocorrencias_config.php?tab=estados">Gerir estados e prioridades (só GesGov)</a><?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<script>
/* «Mudar o nome» e «Apagar» abrem um painel por baixo da linha (um de cada vez). Sem JavaScript os painéis ficam
   escondidos; com ele, o <summary> funciona como botão que mostra/esconde o painel e põe o foco no primeiro campo. */
document.querySelectorAll('.tab-linha').forEach(function (li) {
    [['.tab-mudar', 'mudar'], ['.tab-apagar', 'apagar']].forEach(function (par) {
        var det = li.querySelector(par[0]);
        var painel = li.querySelector('[data-painel="' + par[1] + '"]');
        if (!det || !painel) return;
        var sum = det.querySelector('summary');
        sum.setAttribute('aria-expanded', 'false');
        sum.setAttribute('aria-controls', painel.id = 'p' + par[1] + li.id);
        det.addEventListener('toggle', function () {
            var aberto = det.open;
            painel.hidden = !aberto;
            sum.setAttribute('aria-expanded', aberto ? 'true' : 'false');
            if (aberto) {
                li.querySelectorAll('details').forEach(function (o) { if (o !== det && o.open) o.open = false; });
                var c = painel.querySelector('input:not([type=hidden]),select,button');
                if (c) c.focus();
            }
        });
    });
});
</script>

<?php require_once "includes/footer.php"; ?>
