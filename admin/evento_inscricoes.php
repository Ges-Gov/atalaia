<?php
require_once "includes/auth.php";
require_once "../includes/db.php";
require_once "../includes/eventos_campos.php";

$id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM eventos WHERE id = ?");
$stmt->execute([$id]);
$evento = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$evento) {
    die("Evento não encontrado.");
}

// 02/12/2026: «vista» e notas internas (migração 096). Sem a migração, a página continua a funcionar como antes.
$temGestao = (bool)$pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'eventos_inscricoes' AND column_name = 'visto_em'")->fetchColumn();
$voltar = "evento_inscricoes.php?id=" . $id;

if (isset($_GET['apagar'])) {
    // Os ficheiros enviados nesta inscrição (fotos/PDF) vão com ela, e as notas internas também.
    $stmtExtra = $pdo->prepare("SELECT campos_extra FROM eventos_inscricoes WHERE id = ? AND evento_id = ?");
    $stmtExtra->execute([(int)$_GET['apagar'], $id]);
    eventoApagarFicheiros((array)json_decode((string)$stmtExtra->fetchColumn(), true));

    $del = $pdo->prepare("DELETE FROM eventos_inscricoes WHERE id = ? AND evento_id = ?");
    $del->execute([(int)$_GET['apagar'], $id]);
    if ($del->rowCount() && $temGestao) {
        $pdo->prepare("DELETE FROM eventos_inscricoes_comentarios WHERE inscricao_id = ?")->execute([(int)$_GET['apagar']]);
    }
    header("Location: " . $voltar);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $temGestao) {
    $acao = $_POST['acao'] ?? '';
    $inscId = (int)($_POST['inscricao_id'] ?? 0);
    // a inscrição tem de ser deste evento
    $daqui = $pdo->prepare("SELECT id FROM eventos_inscricoes WHERE id = ? AND evento_id = ?");
    $daqui->execute([$inscId, $id]);
    $valida = (bool)$daqui->fetchColumn();

    if ($acao === 'vista' && $valida) {
        $pdo->prepare("UPDATE eventos_inscricoes SET visto_em = NOW(), visto_por = ? WHERE id = ? AND visto_em IS NULL")->execute([$adminNome, $inscId]);
    } elseif ($acao === 'por_ver' && $valida) {
        $pdo->prepare("UPDATE eventos_inscricoes SET visto_em = NULL, visto_por = NULL WHERE id = ?")->execute([$inscId]);
    } elseif ($acao === 'todas_vistas') {
        $pdo->prepare("UPDATE eventos_inscricoes SET visto_em = NOW(), visto_por = ? WHERE evento_id = ? AND visto_em IS NULL")->execute([$adminNome, $id]);
    } elseif ($acao === 'comentar' && $valida) {
        $texto = trim((string)($_POST['texto'] ?? ''));
        if ($texto !== '') {
            $pdo->prepare("INSERT INTO eventos_inscricoes_comentarios (inscricao_id, autor_nome, texto) VALUES (?, ?, ?)")
                ->execute([$inscId, mb_substr($adminNome, 0, 150), mb_substr($texto, 0, 5000)]);
            // quem escreve uma nota já viu a inscrição
            $pdo->prepare("UPDATE eventos_inscricoes SET visto_em = NOW(), visto_por = ? WHERE id = ? AND visto_em IS NULL")->execute([$adminNome, $inscId]);
        }
    } elseif ($acao === 'apagar_comentario' && $valida) {
        // só quem escreveu a nota (ou a GesGov) a pode apagar
        $pdo->prepare("DELETE FROM eventos_inscricoes_comentarios WHERE id = ? AND inscricao_id = ?" . (isGesGov() ? '' : ' AND autor_nome = ?'))
            ->execute(isGesGov() ? [(int)($_POST['comentario_id'] ?? 0), $inscId] : [(int)($_POST['comentario_id'] ?? 0), $inscId, $adminNome]);
    }
    header("Location: " . $voltar . ($inscId ? '#insc-' . $inscId : ''));
    exit;
}

$stmtCamposDef = $pdo->prepare("SELECT * FROM eventos_campos_extra WHERE evento_id = ? ORDER BY ordem ASC, id ASC");
$stmtCamposDef->execute([$id]);
$camposDef = $stmtCamposDef->fetchAll(PDO::FETCH_ASSOC);
$camposLabelPorId = [];
foreach ($camposDef as $cd) $camposLabelPorId[$cd['id']] = $cd['label'];

$nomeFicheiro = 'inscricoes-' . trim(preg_replace('/[^a-z0-9\-]+/i', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $evento['titulo']) ?: 'evento'), '-');

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $rows = $pdo->prepare("SELECT nome, email, telefone, num_pessoas, observacoes, campos_extra, criado_em FROM eventos_inscricoes WHERE evento_id = ? ORDER BY criado_em ASC");
    $rows->execute([$id]);

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $nomeFicheiro . '.csv"');

    // 29/12/2026: um texto começado por = + - @ é uma fórmula para o Excel, e quem se inscreve escreve o que quiser. Leva um
    // apóstrofo antes (também depois de ; ou de mudança de linha, onde o Excel pode abrir outra célula). Números e telefones ficam iguais.
    $semFormula = function ($v): string {
        $v = (string)$v;
        if (preg_match('/^\+?[\d\s]+$/', $v)) return $v;
        return preg_replace('/(^|[;\t\r\n"])([^\S\r\n]*)(?=[=+\-@])/', "$1$2'", $v) ?? "'" . $v;
    };

    $out = fopen('php://output', 'w');
    fputs($out, "\xEF\xBB\xBF");
    $cabecalho = ['Nome', 'Email', 'Telefone', 'Nº Pessoas'];
    foreach ($camposDef as $cd) $cabecalho[] = $cd['label'];
    $cabecalho[] = 'Observações';
    $cabecalho[] = 'Data de inscrição';
    fputcsv($out, array_map($semFormula, $cabecalho));

    foreach ($rows as $r) {
        $extra = $r['campos_extra'] ? json_decode($r['campos_extra'], true) : [];
        $linha = [$r['nome'], $r['email'], $r['telefone'], $r['num_pessoas']];
        foreach ($camposDef as $cd) $linha[] = eventoRespostaTexto($extra[$cd['id']] ?? '');
        $linha[] = $r['observacoes'];
        $linha[] = date('d/m/Y H:i', strtotime($r['criado_em']));
        fputcsv($out, array_map($semFormula, $linha));
    }
    fclose($out);
    exit;
}

$inscricoes = $pdo->prepare("SELECT * FROM eventos_inscricoes WHERE evento_id = ? ORDER BY criado_em DESC");
$inscricoes->execute([$id]);
$inscricoes = $inscricoes->fetchAll(PDO::FETCH_ASSOC);

$totalPessoas = 0;
$novas = 0;
foreach ($inscricoes as $insc) {
    $totalPessoas += (int)$insc['num_pessoas'];
    if ($temGestao && empty($insc['visto_em'])) $novas++;
}

$comentarios = [];
if ($temGestao && $inscricoes) {
    $ids = implode(',', array_map(fn($i) => (int)$i['id'], $inscricoes));
    foreach ($pdo->query("SELECT * FROM eventos_inscricoes_comentarios WHERE inscricao_id IN ($ids) ORDER BY criado_em ASC, id ASC") as $c) {
        $comentarios[(int)$c['inscricao_id']][] = $c;
    }
}

/* Lista em PDF (para imprimir e levar no dia: excursão, workshop…), por ordem de inscrição */
if (isset($_GET['export']) && $_GET['export'] === 'pdf') {
    require_once "../includes/config.php";
    require_once "../dompdf/autoload.inc.php";
    $h = fn($t) => htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');
    $logoHtml = '';
    $logo = basename((string)siteConfig('logo', ''));
    $logoFich = __DIR__ . '/../assets/img/' . $logo;
    if ($logo !== '' && is_file($logoFich) && ($info = @getimagesize($logoFich))) {
        $logoHtml = '<img class="logo" src="data:' . $info['mime'] . ';base64,' . base64_encode((string)file_get_contents($logoFich)) . '" alt="">';
    }
    $quando = date('d/m/Y', strtotime($evento['data_evento'])) . ', ' . date('H:i', strtotime($evento['data_evento']))
        . (!empty($evento['data_fim']) ? ' a ' . date('d/m/Y H:i', strtotime($evento['data_fim'])) : '');
    $linhas = '';
    foreach (array_reverse($inscricoes) as $n => $r) {
        $extra = $r['campos_extra'] ? (array)json_decode($r['campos_extra'], true) : [];
        $linhas .= '<tr><td class="n">' . ($n + 1) . '</td><td><strong>' . $h($r['nome']) . '</strong></td><td>' . implode('<br>', array_map($h, array_filter([$r['email'], $r['telefone']], fn($x) => trim((string)$x) !== ''))) . '</td><td class="c">' . (int)$r['num_pessoas'] . '</td>';
        foreach ($camposDef as $cd) $linhas .= '<td>' . nl2br($h(eventoRespostaTexto($extra[$cd['id']] ?? ''))) . '</td>';
        $linhas .= '<td>' . nl2br($h($r['observacoes'] ?? '')) . '</td><td class="c">' . date('d/m/Y H:i', strtotime($r['criado_em'])) . '</td></tr>';
    }
    $cab = '<th class="n">N.º</th><th>Nome</th><th>Contacto</th><th class="c">Pessoas</th>';
    foreach ($camposDef as $cd) $cab .= '<th>' . $h($cd['label']) . '</th>';
    $cab .= '<th>Observações</th><th class="c">Inscrição</th>';
    $html = '<!DOCTYPE html><html lang="pt"><head><meta charset="UTF-8"><title>' . $h('Inscrições — ' . $evento['titulo']) . '</title><style>
@page { margin: 1.4cm 1.3cm 1.5cm; }
body { font-family: "DejaVu Sans", sans-serif; font-size: 9pt; color: #111; }
.cab { display: block; margin-bottom: 14px; }
.cab .logo { max-height: 52px; max-width: 170px; float: right; }
.cab .org { font-size: 8.5pt; text-transform: uppercase; letter-spacing: .05em; color: #444; }
h1 { font-size: 15pt; margin: 4px 0 2px; }
.sub { color: #333; font-size: 9.5pt; margin: 0 0 4px; }
table { width: 100%; border-collapse: collapse; margin-top: 10px; }
th { background: #eef1f5; text-align: left; font-size: 8.5pt; padding: 5px 6px; border: 1px solid #c9d1db; }
td { padding: 5px 6px; border: 1px solid #c9d1db; vertical-align: top; }
tr:nth-child(even) td { background: #fafbfc; }
.n { width: 0.8cm; text-align: center; } .c { text-align: center; white-space: nowrap; }
.rod { margin-top: 10px; font-size: 8pt; color: #555; }
</style></head><body>
<div class="cab">' . $logoHtml . '<div class="org">' . $h(function_exists('deFreguesia') ? 'Junta de Freguesia ' . deFreguesia() : (string)siteConfig('nome_site', 'Junta de Freguesia')) . '</div>
<h1>' . $h($evento['titulo']) . '</h1>
<p class="sub">' . $h($quando . (!empty($evento['local']) ? ' · ' . $evento['local'] : '')) . '</p>
<p class="sub"><strong>' . count($inscricoes) . ' inscrição(ões) · ' . $totalPessoas . ' pessoa(s)' . (!empty($evento['inscricoes_vagas']) ? ' de ' . (int)$evento['inscricoes_vagas'] . ' vagas' : '') . '</strong></p></div>
<table><thead><tr>' . $cab . '</tr></thead><tbody>' . ($linhas ?: '<tr><td colspan="' . (6 + count($camposDef)) . '">Ainda não há inscrições.</td></tr>') . '</tbody></table>
<p class="rod">Lista tirada a ' . date('d/m/Y') . ', às ' . date('H:i') . '.</p>
</body></html>';

    $pdfCacheDir = __DIR__ . "/../uploads/_pdf_cache";
    if (!is_dir($pdfCacheDir)) @mkdir($pdfCacheDir, 0775, true);
    $options = new Dompdf\Options();
    $options->set('isRemoteEnabled', false);
    $options->set('defaultFont', 'DejaVu Sans');
    if (is_dir($pdfCacheDir) && is_writable($pdfCacheDir)) {
        $options->set('tempDir', $pdfCacheDir);
        $options->set('fontCache', $pdfCacheDir);
    }
    $dompdf = new Dompdf\Dompdf($options);
    $dompdf->loadHtml($html, 'UTF-8');
    // com muitas perguntas extra, a folha deitada dá espaço às colunas
    $dompdf->setPaper('A4', count($camposDef) > 1 ? 'landscape' : 'portrait');
    $dompdf->render();
    $dompdf->stream($nomeFicheiro . '.pdf', ['Attachment' => false]);
    exit;
}

$adminPageTitle = "Inscrições — " . $evento['titulo'];
$adminActive = "eventos";
require_once "includes/header.php";
$h = fn($t) => htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');
?>

<style>
.evento-insc-resumo{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:14px;background:white;border:1px solid #eef2f7;border-radius:20px;padding:20px 22px;box-shadow:0 14px 34px rgba(0,0,0,.06);margin-bottom:20px;}
.evento-insc-resumo h3{margin:0 0 4px;color:#11151B;}
.evento-insc-resumo span{color:#475569;font-weight:700;font-size:14px;}
.evento-insc-resumo form{margin:0!important;padding:0!important;border:0!important;box-shadow:none!important;background:none!important}
.admin-actions .btn,.evento-insc-resumo .btn,.insc-acoes .btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;text-align:center}
.insc-nova td{background:#fffbea!important}
.insc-selo{display:inline-block;background:#b42318;color:#fff;font-size:11.5px;font-weight:800;border-radius:999px;padding:2px 9px;margin-left:6px;vertical-align:2px}
.insc-visto{display:block;color:#64748b;font-size:12.5px;font-weight:600;margin-top:4px}
.insc-acoes{display:flex;flex-direction:column;gap:6px;align-items:stretch;min-width:150px}
.insc-acoes form{margin:0!important;padding:0!important;border:0!important;box-shadow:none!important;background:none!important}
.insc-acoes .btn{width:100%;min-height:38px;padding:8px 12px;font-size:14px}
.insc-notas td{background:#f8fafc!important;padding-top:0!important}
.insc-notas details{padding:8px 0 4px}
.insc-notas summary{cursor:pointer;font-weight:700;color:var(--adm-principal,#242A30);display:inline-flex;align-items:center;gap:6px}
.insc-nota{border-left:3px solid var(--adm-borda,#d6dde8);background:#fff;border-radius:0 10px 10px 0;padding:8px 12px;margin:8px 0;max-width:760px}
.insc-nota small{color:#64748b;font-weight:600;display:flex;gap:10px;align-items:center;justify-content:space-between}
.insc-nota p{margin:4px 0 0;white-space:pre-line}
.insc-nota form{display:inline;margin:0!important;padding:0!important;border:0!important;box-shadow:none!important;background:none!important}
.insc-nota .insc-nota-apagar{background:none!important;border:0!important;box-shadow:none!important;color:#b42318!important;font-weight:700;cursor:pointer;padding:2px 4px!important;font-size:13px!important;min-height:0!important;width:auto!important;text-decoration:underline}
.insc-nova-nota{max-width:760px;margin:8px 0 0!important;padding:0!important;border:0!important;box-shadow:none!important;background:none!important}
.insc-nova-nota label{display:block;font-weight:700;margin:0 0 6px}
.insc-nova-nota textarea{min-height:70px;margin:0 0 8px!important}
.insc-nova-nota .btn{display:inline-flex;align-items:center;gap:6px}
</style>

<div class="admin-actions">
    <a class="btn secondary" href="editar_evento.php?id=<?= $id ?>"><i class="bi bi-arrow-left"></i> Voltar ao evento</a>
    <?php if (!empty($inscricoes)): ?>
        <a class="btn" href="evento_inscricoes.php?id=<?= $id ?>&export=pdf" target="_blank" rel="noopener"><i class="bi bi-file-earmark-pdf"></i> Lista em PDF</a>
        <a class="btn" href="evento_inscricoes.php?id=<?= $id ?>&export=csv"><i class="bi bi-download"></i> Exportar CSV (Excel)</a>
    <?php endif; ?>
</div>

<div class="evento-insc-resumo">
    <div>
        <h3><?= $h($evento['titulo']) ?></h3>
        <span><?= count($inscricoes) ?> inscrição(ões) · <?= $totalPessoas ?> pessoa(s)<?= !empty($evento['inscricoes_vagas']) ? ' de ' . (int)$evento['inscricoes_vagas'] . ' vagas' : ' (sem limite de vagas)' ?><?= $novas ? ' · ' . $novas . ' por ver' : '' ?></span>
    </div>
    <?php if ($novas > 1): ?>
        <form method="POST"><input type="hidden" name="acao" value="todas_vistas">
            <button class="btn secondary" type="submit"><i class="bi bi-check2-all"></i> Marcar todas como vistas</button></form>
    <?php endif; ?>
</div>

<?php if (count($inscricoes) >= 8): ?>
    <div class="adm-filtro-tabela"><div class="adm-filtro-tabela__campo"><i class="bi bi-funnel" aria-hidden="true"></i>
        <input type="search" id="inscFiltro" placeholder="Procurar por nome, contacto, resposta ou nota…" aria-label="Procurar nas inscrições"></div>
        <span class="adm-filtro-tabela__conta" id="inscConta" aria-live="polite"><?= count($inscricoes) ?> inscrições</span></div>
<?php endif; ?>
<div class="table-box">
    <table data-sem-filtro>
        <tr>
            <th>Nome</th>
            <th>Contacto</th>
            <th>Pessoas</th>
            <?php if (!empty($camposDef)): ?><th>Perguntas extra</th><?php endif; ?>
            <th>Observações</th>
            <th>Data</th>
            <th>Ações</th>
        </tr>

        <?php foreach ($inscricoes as $insc):
            $iid = (int)$insc['id'];
            $nova = $temGestao && empty($insc['visto_em']);
            $notas = $comentarios[$iid] ?? [];
        ?>
            <tr id="insc-<?= $iid ?>" class="insc-linha<?= $nova ? ' insc-nova' : '' ?>">
                <td><?= $h($insc['nome']) ?><?php if ($nova): ?><span class="insc-selo">Nova</span><?php endif; ?></td>
                <td>
                    <?= $h($insc['email']) ?>
                    <?php if (!empty($insc['telefone'])): ?><?= !empty($insc['email']) ? '<br>' : '' ?><small><?= $h($insc['telefone']) ?></small><?php endif; ?>
                </td>
                <td><?= (int)$insc['num_pessoas'] ?></td>
                <?php if (!empty($camposDef)): ?>
                    <td>
                        <?php
                        $extraView = $insc['campos_extra'] ? json_decode($insc['campos_extra'], true) : [];
                        foreach ((array)$extraView as $campoId => $valor):
                            if (!isset($camposLabelPorId[$campoId]) || $valor === '') continue;
                        ?>
                            <div><strong><?= $h($camposLabelPorId[$campoId]) ?>:</strong>
                                <?php if (eventoFicheiroNome($valor) !== ''): ?>
                                    <a href="evento_ficheiro.php?inscricao=<?= $iid ?>&campo=<?= (int)$campoId ?>" target="_blank"><i class="bi bi-paperclip"></i> <?= $h(eventoRespostaTexto($valor)) ?></a>
                                <?php else: ?>
                                    <?= nl2br($h(eventoRespostaTexto($valor))) ?>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </td>
                <?php endif; ?>
                <td><?= nl2br($h($insc['observacoes'] ?? '')) ?></td>
                <td><?= date('d/m/Y H:i', strtotime($insc['criado_em'])) ?>
                    <?php if ($temGestao && !$nova && !empty($insc['visto_por'])): ?><span class="insc-visto">Vista por <?= $h($insc['visto_por']) ?></span><?php endif; ?></td>
                <td>
                    <div class="insc-acoes">
                        <?php if ($temGestao): ?>
                            <form method="POST"><input type="hidden" name="inscricao_id" value="<?= $iid ?>">
                                <?php if ($nova): ?>
                                    <input type="hidden" name="acao" value="vista"><button class="btn" type="submit"><i class="bi bi-check2"></i> Marcar como vista</button>
                                <?php else: ?>
                                    <input type="hidden" name="acao" value="por_ver"><button class="btn secondary" type="submit"><i class="bi bi-arrow-counterclockwise"></i> Pôr por ver</button>
                                <?php endif; ?>
                            </form>
                        <?php endif; ?>
                        <a class="btn danger" href="evento_inscricoes.php?id=<?= $id ?>&apagar=<?= $iid ?>" onclick="return confirm('Cancelar esta inscrição? Os ficheiros que a pessoa enviou e as notas internas também são apagados.')"><i class="bi bi-x-lg"></i> Cancelar</a>
                    </div>
                </td>
            </tr>
            <?php if ($temGestao): ?>
                <tr class="insc-notas">
                    <td colspan="<?= !empty($camposDef) ? 7 : 6 ?>">
                        <details<?= $notas ? ' open' : '' ?>>
                            <summary><i class="bi bi-chat-left-text" aria-hidden="true"></i> Notas internas<?= $notas ? ' (' . count($notas) . ')' : '' ?> <span style="font-weight:500;color:#64748b">· só a Junta as vê</span></summary>
                            <?php foreach ($notas as $c): ?>
                                <div class="insc-nota">
                                    <small><span><?= $h($c['autor_nome'] ?: 'Junta') ?> · <?= date('d/m/Y H:i', strtotime($c['criado_em'])) ?></span>
                                        <?php if (isGesGov() || $c['autor_nome'] === $adminNome): ?>
                                            <form method="POST" onsubmit="return confirm('Apagar esta nota?')"><input type="hidden" name="acao" value="apagar_comentario">
                                                <input type="hidden" name="inscricao_id" value="<?= $iid ?>"><input type="hidden" name="comentario_id" value="<?= (int)$c['id'] ?>">
                                                <button type="submit" class="insc-nota-apagar">Apagar nota</button></form>
                                        <?php endif; ?></small>
                                    <p><?= $h($c['texto']) ?></p>
                                </div>
                            <?php endforeach; ?>
                            <form method="POST" class="insc-nova-nota"><input type="hidden" name="acao" value="comentar"><input type="hidden" name="inscricao_id" value="<?= $iid ?>">
                                <label for="nota-<?= $iid ?>">Nova nota</label>
                                <textarea id="nota-<?= $iid ?>" name="texto" required placeholder="Ex.: Pagou no dia 3; vai na paragem da igreja."></textarea>
                                <button class="btn secondary" type="submit"><i class="bi bi-plus-lg"></i> Guardar nota</button>
                            </form>
                        </details>
                    </td>
                </tr>
            <?php endif; ?>
        <?php endforeach; ?>

        <?php if (empty($inscricoes)): ?>
            <tr><td colspan="<?= !empty($camposDef) ? 7 : 6 ?>">Ainda não existem inscrições para este evento.</td></tr>
        <?php endif; ?>
    </table>
</div>

<script>
// Procurar: cada inscrição conta com as suas notas internas (a linha das notas vai e vem com ela)
(function () {
    var campo = document.getElementById("inscFiltro"); if (!campo) return;
    var conta = document.getElementById("inscConta"), linhas = [].slice.call(document.querySelectorAll("tr.insc-linha"));
    var norm = function (t) { return t.toLowerCase().normalize("NFD").replace(/[\u0300-\u036f]/g, ""); };
    campo.addEventListener("input", function () {
        var termos = norm(campo.value.trim()).split(/\s+/).filter(Boolean), v = 0;
        linhas.forEach(function (tr) {
            var notas = tr.nextElementSibling && tr.nextElementSibling.classList.contains("insc-notas") ? tr.nextElementSibling : null;
            var texto = norm(tr.textContent + " " + (notas ? notas.textContent : ""));
            var ok = termos.every(function (t) { return texto.indexOf(t) >= 0; });
            tr.hidden = !ok; if (notas) notas.hidden = !ok; if (ok) v++;
        });
        conta.textContent = termos.length ? v + " de " + linhas.length : linhas.length + " inscrições";
    });
})();
</script>

<?php require_once "includes/footer.php"; ?>
