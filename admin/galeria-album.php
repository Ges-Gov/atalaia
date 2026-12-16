<?php
$adminPageTitle = "Álbum";
$adminActive = "galeria-albuns";

require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/../includes/db.php";
require_once __DIR__ . "/../includes/galeria.php";

$id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM galeria_albuns WHERE id = ?");
$stmt->execute([$id]);
$album = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$album) {
    die("Álbum não encontrado.");
}

$errosUpload = [];
$mensagem = "";
$ehPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$acao = $ehPost ? (string)($_POST['acao'] ?? '') : '';
$json = function (array $dados, int $codigo = 200): void {
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
};

// Enviar UMA fotografia em segundo plano (16/12/2026, assets/enviar-fotos.js: largar na página, com
// progresso; as fotos grandes do telemóvel chegam já reduzidas pelo browser).
if ($acao === 'enviar') {
    $f = $_FILES['foto'] ?? null;
    if (!$f || ($f['name'] ?? '') === '') {
        $json(['ok' => false, 'erro' => 'Não chegou nenhuma fotografia. Tente de novo.'], 400);
    }
    $nome = trim((string)($_POST['nome'] ?? '')) ?: (string)$f['name'];
    [$n, $erros] = guardarImagensNoAlbum($pdo, $id, [
        'name' => [$nome], 'tmp_name' => [$f['tmp_name']], 'error' => [$f['error']], 'size' => [$f['size']], 'type' => [$f['type']],
    ]);
    if ($n < 1) {
        $erro = $erros ? html_entity_decode(strip_tags((string)$erros[0]), ENT_QUOTES, 'UTF-8') : 'Não foi possível guardar a fotografia.';
        $json(['ok' => false, 'erro' => $erro], 422);
    }
    $json(['ok' => true]);
}
// Envio sem JavaScript (o formulário normal, várias de uma vez)
if ($ehPost && isset($_POST['enviar_fotos'])) {
    if (!empty($_FILES['fotos']['name'][0])) {
        [$n, $errosUpload] = guardarImagensNoAlbum($pdo, $id, $_FILES['fotos']);
        if ($n > 0) {
            $mensagem = $n === 1 ? "1 fotografia acrescentada ao álbum." : "$n fotografias acrescentadas ao álbum.";
        }
    } else {
        $errosUpload[] = "Escolha pelo menos uma fotografia.";
    }
}

// Guardar nome/descrição
if ($ehPost && isset($_POST['guardar_album'])) {
    $pdo->prepare("UPDATE galeria_albuns SET nome = ?, descricao = ?, ativo = ? WHERE id = ?")
        ->execute([
            trim($_POST['nome'] ?? $album['nome']),
            trim($_POST['descricao'] ?? ''),
            isset($_POST['ativo']) ? 1 : 0,
            $id,
        ]);

    header("Location: galeria-album.php?id=$id&ok=guardado");
    exit;
}

// Definir capa (só uma fotografia visível pode ser capa)
if (isset($_GET['capa'])) {
    $ficheiro = (string)$_GET['capa'];
    $pdo->prepare("UPDATE galeria_albuns a SET a.capa = ? WHERE a.id = ?
                   AND EXISTS (SELECT 1 FROM galeria_imagens gi WHERE gi.album_id = a.id AND gi.ficheiro = ? AND gi.ativo = 1)")
        ->execute([$ficheiro, $id, $ficheiro]);
    header("Location: galeria-album.php?id=$id&ok=capa#fotografias");
    exit;
}

// Apagar imagem
if (isset($_GET['apagar'])) {
    apagarImagemDaGaleria($pdo, (int)$_GET['apagar']);
    header("Location: galeria-album.php?id=$id&ok=apagada#fotografias");
    exit;
}

// Ordem, legendas e fotografias ocultas (16/12/2026). Antes, o botão «Guardar legendas e ordem» não estava
// ligado a nenhum formulário e nada se gravava: a ordem que a Junta escolhia nunca chegava ao site.
// Agora a ordem muda a arrastar ou com as setas e guarda-se sozinha (assets/ordenar-grelha.js), tal como
// ocultar/mostrar; sem JavaScript, esses botões enviam o formulário (e as legendas vão junto).
$idsDoAlbum = function () use ($pdo, $id): array {
    $q = $pdo->prepare("SELECT id FROM galeria_imagens WHERE album_id = ? ORDER BY ordem ASC, id ASC");
    $q->execute([$id]);
    return array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
};
$renumerar = function (array $ids) use ($pdo, $id): void {
    $up = $pdo->prepare("UPDATE galeria_imagens SET ordem = ? WHERE id = ? AND album_id = ?");
    foreach (array_values($ids) as $i => $iid) {
        $up->execute([$i + 1, $iid, $id]);
    }
};
// Ocultar/mostrar uma fotografia. Se a ocultada era a capa, a capa passa para a primeira visível.
// Devolve true se a capa mudou.
$mudarVisivel = function (int $iid, bool $visivel) use ($pdo, $id): bool {
    $pdo->prepare("UPDATE galeria_imagens SET ativo = ? WHERE id = ? AND album_id = ?")->execute([$visivel ? 1 : 0, $iid, $id]);
    if ($visivel) return false;
    $q = $pdo->prepare("UPDATE galeria_albuns a SET a.capa = (
            SELECT gi.ficheiro FROM galeria_imagens gi WHERE gi.album_id = a.id AND gi.ativo = 1 ORDER BY gi.ordem ASC, gi.id ASC LIMIT 1)
        WHERE a.id = ? AND a.capa = (SELECT f FROM (SELECT ficheiro AS f FROM galeria_imagens WHERE id = ? AND album_id = ?) t)");
    $q->execute([$id, $iid, $id]);
    return $q->rowCount() > 0;
};

if ($acao === 'ordenar') {
    $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', (string)($_POST['ids'] ?? ''))))));
    $atuais = $idsDoAlbum();
    $a = $ids; $b = $atuais; sort($a); sort($b);
    if ($a !== $b) {
        $json(['ok' => false, 'erro' => 'As fotografias do álbum mudaram entretanto. Atualize a página.'], 409);
    }
    $renumerar($ids);
    $json(['ok' => true]);
}
if ($acao === 'visivel') {
    $iid = (int)($_POST['id'] ?? 0);
    if (!in_array($iid, $idsDoAlbum(), true)) {
        $json(['ok' => false, 'erro' => 'Esta fotografia já não está no álbum. Atualize a página.'], 409);
    }
    $json(['ok' => true, 'capaMudou' => $mudarVisivel($iid, ($_POST['valor'] ?? '') === '1')]);
}
if ($acao === 'apresentacao') {
    $pdo->prepare("UPDATE galeria_albuns SET na_apresentacao = ? WHERE id = ?")->execute([($_POST['valor'] ?? '') === '1' ? 1 : 0, $id]);
    $json(['ok' => true]);
}

if ($ehPost && (isset($_POST['guardar_legendas']) || isset($_POST['mover']) || isset($_POST['visivel']))) {
    $up = $pdo->prepare("UPDATE galeria_imagens SET titulo = ? WHERE id = ? AND album_id = ?");
    foreach ((array)($_POST['legenda'] ?? []) as $iid => $legenda) {
        $up->execute([mb_substr(trim((string)$legenda), 0, 255), (int)$iid, $id]);
    }
    $ok = 'legendas';
    if (isset($_POST['mover']) && preg_match('/^(\d+):(-1|1)$/', (string)$_POST['mover'], $m)) {
        $ids = $idsDoAlbum();
        $pos = array_search((int)$m[1], $ids, true);
        $alvo = $pos === false ? false : $pos + (int)$m[2];
        if ($alvo !== false && isset($ids[$alvo])) {
            [$ids[$pos], $ids[$alvo]] = [$ids[$alvo], $ids[$pos]];
            $renumerar($ids);
        }
        $ok = 'ordem';
    }
    if (isset($_POST['visivel']) && preg_match('/^(\d+):(0|1)$/', (string)$_POST['visivel'], $m) && in_array((int)$m[1], $idsDoAlbum(), true)) {
        $mudarVisivel((int)$m[1], $m[2] === '1');
        $ok = $m[2] === '1' ? 'mostrada' : 'ocultada';
    }
    header("Location: galeria-album.php?id=$id&ok=$ok#fotografias");
    exit;
}

// Recarregar (pode ter mudado a capa)
$stmt->execute([$id]);
$album = $stmt->fetch(PDO::FETCH_ASSOC);

$imagens = imagensDoAlbum($pdo, $id, false);

/* Painel «Na página inicial» (16/12/2026): mostra a apresentação de fotografias da página inicial tal como
   o site a monta (fotosApresentacaoInicio, a mesma função do index.php), para a Junta perceber porque é
   que uma foto aparece ou não. Também se pede sozinho (?painel=1) para se atualizar depois de cada mudança. */
function painelPaginaInicial(PDO $pdo, array $album, array $imagens): void
{
    $id = (int)$album['id'];
    $home = [];
    try { $home = $pdo->query("SELECT mostrar_galeria FROM homepage_config ORDER BY id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: []; } catch (Throwable $e) {}
    $seccaoLigada = !empty($home['mostrar_galeria']);
    $fotos = fotosApresentacaoInicio($pdo);
    $albunsNa = array_values(array_unique(array_column($fotos, 'album_id')));
    $posicao = array_search($id, $albunsNa, true);
    $minhas = count(array_filter($fotos, fn($f) => $f['album_id'] === $id));
    $ocultas = count(array_filter($imagens, fn($i) => empty($i['ativo'])));
    $semFicheiro = 0;
    foreach ($imagens as $i) {
        $web = imagemGaleriaUrl($i['ficheiro']);
        if (!empty($i['ativo']) && ($web === '' || !is_file(__DIR__ . '/..' . $web))) $semFicheiro++;
    }
    $comFicheiro = count($imagens) - $ocultas - $semFicheiro;
    $repetidas = (!empty($album['na_apresentacao']) && !empty($album['ativo'])) ? max(0, $comFicheiro - $minhas) : 0;
    $mostrar = 12;
    ?>
    <aside class="table-box ga-painel" id="painelInicio" aria-labelledby="painelInicioTitulo">
        <h2 id="painelInicioTitulo"><i class="bi bi-display" aria-hidden="true"></i> Na página inicial</h2>

        <label class="sl-interruptor ga-painel__interruptor">
            <input type="checkbox" data-apresentacao <?= !empty($album['na_apresentacao']) ? 'checked' : '' ?>>
            <span class="sl-interruptor__trilho" aria-hidden="true"></span>
            <span>Este álbum entra na apresentação de fotografias</span>
        </label>

        <ul class="ga-painel__estado">
            <?php if (!$seccaoLigada): ?>
                <li class="is-aviso"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> <span>A secção «Galeria» está desligada na página inicial. Liga-se em <a href="homepage.php">Página inicial</a>.</span></li>
            <?php endif; ?>
            <?php if (empty($album['ativo'])): ?>
                <li class="is-aviso"><i class="bi bi-eye-slash" aria-hidden="true"></i> <span>O álbum está escondido do site, por isso não entra.</span></li>
            <?php elseif (empty($album['na_apresentacao'])): ?>
                <li><i class="bi bi-dash-circle" aria-hidden="true"></i> <span>As fotografias deste álbum não entram.</span></li>
            <?php elseif ($posicao !== false): ?>
                <li class="is-ok"><i class="bi bi-check-lg" aria-hidden="true"></i> <span>Entra com <?= $minhas ?> <?= $minhas === 1 ? 'fotografia' : 'fotografias' ?>: é o <?= $posicao + 1 ?>.º de <?= count($albunsNa) ?> <?= count($albunsNa) === 1 ? 'álbum' : 'álbuns' ?>.</span></li>
            <?php else: ?>
                <li class="is-aviso"><i class="bi bi-info-circle" aria-hidden="true"></i> <span>Ainda não tem fotografias visíveis para mostrar.</span></li>
            <?php endif; ?>
            <?php if ($ocultas): ?>
                <li><i class="bi bi-eye-slash" aria-hidden="true"></i> <span><?= $ocultas === 1 ? '1 fotografia oculta não aparece' : "$ocultas fotografias ocultas não aparecem" ?>.</span></li>
            <?php endif; ?>
            <?php if ($repetidas): ?>
                <li><i class="bi bi-files" aria-hidden="true"></i> <span><?= $repetidas === 1 ? '1 fotografia repete outra já incluída e fica de fora' : "$repetidas fotografias repetem outras já incluídas e ficam de fora" ?>.</span></li>
            <?php endif; ?>
            <?php if ($semFicheiro): ?>
                <li class="is-aviso"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> <span><?= $semFicheiro === 1 ? '1 fotografia não tem o ficheiro no servidor e não aparece' : "$semFicheiro fotografias não têm o ficheiro no servidor e não aparecem" ?>. Pode apagá-<?= $semFicheiro === 1 ? 'la' : 'las' ?> e enviá-<?= $semFicheiro === 1 ? 'la' : 'las' ?> de novo.</span></li>
            <?php endif; ?>
        </ul>

        <?php if ($fotos): ?>
            <p class="ga-painel__total"><?= count($fotos) ?> <?= count($fotos) === 1 ? 'fotografia' : 'fotografias' ?> na apresentação, por esta ordem<?= $minhas ? ' (as deste álbum com contorno)' : '' ?>:</p>
            <ol class="ga-painel__tira">
                <?php foreach (array_slice($fotos, 0, $mostrar) as $k => $f): ?>
                    <li class="<?= $f['album_id'] === $id ? 'is-deste' : '' ?>"><img src="<?= htmlspecialchars($f['src']) ?>" alt="<?= htmlspecialchars(($k + 1) . '.ª: ' . $f['legenda'] . ($f['album_id'] === $id ? ' (deste álbum)' : ' (álbum «' . $f['album'] . '»)')) ?>" loading="lazy"><b aria-hidden="true"><?= $k + 1 ?></b></li>
                <?php endforeach; ?>
            </ol>
            <?php if (count($fotos) > $mostrar): ?><p class="ga-painel__mais">e mais <?= count($fotos) - $mostrar ?>.</p><?php endif; ?>
        <?php else: ?>
            <p class="ga-painel__total">Não há fotografias na apresentação: a secção não aparece na página inicial. Ligue a apresentação num álbum com fotografias.</p>
        <?php endif; ?>
        <p class="ga-painel__links"><a href="galeria-albuns.php">Ordem dos álbuns</a> · <a href="/#galeria" target="_blank" rel="noopener">Ver no site <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a></p>
    </aside>
    <?php
}

if (isset($_GET['painel'])) {
    header('Content-Type: text/html; charset=utf-8');
    painelPaginaInicial($pdo, $album, $imagens);
    exit;
}

require_once __DIR__ . "/includes/header.php";
?>

<style>
    /* Página do álbum (16/12/2026): fotografias com ordem a arrastar/setas, ocultar, envio a largar e painel da página inicial */
    .ga-pagina{display:grid;grid-template-columns:minmax(0,1fr) 300px;gap:22px;align-items:start}
    .ga-pagina > div{display:grid;gap:22px;min-width:0}
    .ga-pagina .table-box h2{margin-top:0}
    .admin-main .ga-painel{position:sticky;top:18px;padding:18px 18px 16px;overflow:visible}
    .ga-painel h2{font-size:18px;display:flex;gap:8px;align-items:center;margin-bottom:12px}
    .admin-main .ga-painel__interruptor{display:flex;gap:10px;align-items:flex-start;font-weight:600;font-size:14.5px;line-height:1.35;cursor:pointer;margin:0 0 12px;white-space:normal}
    .ga-painel__interruptor .sl-interruptor__trilho{flex:none}
    .ga-painel__estado{list-style:none;margin:0 0 12px;padding:0;display:grid;gap:8px;font-size:14px;color:var(--adm-texto-2,#475569)}
    .ga-painel__estado li{display:flex;gap:8px;align-items:flex-start}
    .ga-painel__estado li i{margin-top:2px}
    .ga-painel__estado .is-ok i{color:#15803d}
    .ga-painel__estado .is-aviso{color:#92400e}
    .ga-painel__total,.ga-painel__mais,.ga-painel__links{font-size:14px;color:var(--adm-texto-2,#475569);margin:0 0 8px}
    .ga-painel__tira{list-style:none;margin:0 0 6px;padding:0;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:6px}
    .ga-painel__tira li{position:relative;border-radius:8px;overflow:hidden;aspect-ratio:1;background:var(--adm-superficie-2,#f1f5f9)}
    .ga-painel__tira li.is-deste{outline:3px solid var(--adm-acento,#C8A02E);outline-offset:-3px}
    .ga-painel__tira img{width:100%;height:100%;object-fit:cover;display:block}
    .ga-painel__tira b{position:absolute;left:4px;top:3px;font-size:12px;color:#fff;background:rgba(17,21,27,.72);border-radius:5px;padding:0 5px}
    .ga-painel__links{margin:10px 0 0}

    .ga-largar{display:flex;flex-wrap:wrap;gap:14px;align-items:center;border:2px dashed var(--adm-borda-forte,#cfd6df);border-radius:16px;padding:18px;background:var(--adm-superficie,#fff);transition:border-color .15s,background-color .15s}
    .ga-largar.is-por-cima{border-color:var(--adm-acento,#C8A02E);background:color-mix(in srgb,var(--adm-acento,#C8A02E) 10%,#fff)}
    .ga-largar > i{font-size:30px;color:var(--adm-acento,#C8A02E)}
    .ga-largar__texto{flex:1 1 260px;font-size:15px;line-height:1.4}
    .ga-largar__titulo{display:block;margin:0 0 6px;font-weight:700;font-size:15.5px;line-height:1.35}
    .ga-largar__texto small{display:block;color:var(--adm-texto-2,#475569);font-size:13.5px;line-height:1.45}
    .ga-largar__botoes{display:flex;flex-wrap:wrap;align-items:center;gap:10px;flex:1 1 100%;padding-left:44px}
    .ga-largar__botoes .ei-linha{margin:0}
    .ga-largar__botoes .ei-resumo,.ga-largar .adm-previa{display:none!important}
    .ga-largar input[type=file]{flex:1 1 260px}
    .ga-largar.js-pronto input[type=file]{position:absolute;width:1px;height:1px;opacity:0;pointer-events:none}
    .ga-largar.js-pronto .ga-largar__enviar{display:none}
    .ga-largar .adm-botao{min-height:42px}
    .ga-fila{list-style:none;margin:14px 0 0;padding:0;display:grid;gap:8px}
    .ga-fila:empty{display:none}
    .ga-fila li{display:grid;grid-template-columns:minmax(0,1.2fr) minmax(0,2fr) auto;gap:10px;align-items:center;font-size:14px}
    .ga-fila span{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    .ga-fila progress{-webkit-appearance:none;appearance:none;width:100%;height:8px;border:0;border-radius:99px;background:var(--adm-superficie-2,#eef1f4);overflow:hidden;color:var(--adm-acento,#C8A02E)}
    .ga-fila progress::-webkit-progress-bar{background:var(--adm-superficie-2,#eef1f4);border-radius:99px}
    .ga-fila progress::-webkit-progress-value{background:var(--adm-acento,#C8A02E);border-radius:99px}
    .ga-fila progress::-moz-progress-bar{background:var(--adm-acento,#C8A02E);border-radius:99px}
    .ga-fila .is-erro progress::-webkit-progress-value{background:#dc2626}
    .ga-fila .is-feito progress::-webkit-progress-value{background:#16a34a}
    .ga-fila em{font-style:normal;color:var(--adm-texto-2,#475569);white-space:nowrap}
    .ga-fila .is-erro em{color:#b91c1c;white-space:normal}
    .ga-fila .is-feito em{color:#15803d}
    .ga-fila-resumo{margin:10px 0 0;font-weight:600;font-size:14.5px}
    .ga-fila-resumo:empty{display:none}

    .ga-grelha{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:16px;margin:0;padding:0;list-style:none}
    .ga-cartao{position:relative;border:2px solid var(--adm-borda,#e5e7eb);border-radius:14px;padding:10px;background:#fff;display:flex;flex-direction:column}
    .ga-cartao.is-capa{border-color:var(--adm-principal,var(--cor-principal))}
    .ga-topo{display:flex;align-items:center;gap:6px;margin-bottom:8px;flex-wrap:wrap}
    .ga-num{font-weight:800;font-size:15px;min-width:2.2em}
    .ga-selo{font-size:12px;font-weight:700;padding:3px 8px;border-radius:999px;background:var(--adm-principal,var(--cor-principal));color:#fff}
    .ga-selo--oculta{background:#475569;display:none}
    .ga-cartao.is-oculta .ga-selo--oculta{display:inline-block}
    .ga-cartao.is-oculta .ga-foto{opacity:.4}
    .ga-ferramentas{margin-left:auto;display:flex;gap:4px}
    .admin-main .ga-ferramentas button,.admin-main .ga-pega{box-sizing:border-box;min-height:0;box-shadow:none;width:36px;height:36px;display:grid;place-items:center;border:1px solid var(--adm-borda,#e5e7eb);border-radius:9px;background:#fff;color:var(--adm-texto-2,#475569);cursor:pointer;padding:0;font-size:16px}
    .admin-main .ga-ferramentas button:hover:not(:disabled),.admin-main .ga-pega:hover{background:#fff;border-color:var(--adm-principal,var(--cor-principal));color:var(--adm-principal,var(--cor-principal))}
    .admin-main .ga-ferramentas button:disabled{opacity:.35;cursor:default}
    .admin-main .ga-pega{cursor:grab;touch-action:none;font-size:18px}
    .ga-foto{width:100%;aspect-ratio:4/3;object-fit:cover;border-radius:10px;display:block;margin-bottom:8px;background:var(--adm-superficie-2,#f1f5f9)}
    .ga-cartao label{font-size:13px;margin:0 0 4px;display:block}
    .ga-cartao input[type=text]{margin-bottom:10px;min-height:40px;font-size:14px}
    .ga-acoes{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:auto}
    .admin-main .ga-acoes .btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;text-align:center;min-height:42px;padding:8px 10px;font-size:14px;margin:0}
    .admin-main .ga-acoes .ga-apagar{grid-column:1 / -1}
    .ga-acoes .is-inativo{opacity:.6;cursor:default}
    .ga-cartao.ga-a-arrastar{z-index:5;box-shadow:0 18px 40px rgba(15,23,42,.22);pointer-events:none}
    body.ga-arrastando,body.ga-arrastando *{cursor:grabbing!important;user-select:none}
    .ga-cartao.sl-guardado{animation:gaPisca .9s ease-out}
    @keyframes gaPisca{from{box-shadow:0 0 0 4px color-mix(in srgb,var(--adm-principal,var(--cor-principal)) 35%,transparent)}to{box-shadow:0 0 0 0 transparent}}
    .ga-barra{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;margin-bottom:16px}
    .ga-barra p{margin:0;color:var(--adm-texto-2,#475569);font-size:14.5px;max-width:70ch}
    @media (max-width:1100px){.ga-pagina{grid-template-columns:minmax(0,1fr)}.ga-painel{position:static}.ga-painel__tira{grid-template-columns:repeat(6,minmax(0,1fr))}}
    @media (max-width:560px){.ga-largar__botoes{padding-left:0}.ga-painel__tira{grid-template-columns:repeat(4,minmax(0,1fr))}.ga-fila li{grid-template-columns:minmax(0,1fr) auto}.ga-fila progress{grid-column:1 / -1;grid-row:2}}
    @media (prefers-reduced-motion:reduce){.ga-cartao.sl-guardado{animation:none}.ga-largar{transition:none}}
</style>

<div class="admin-actions">
    <a class="btn secondary" href="galeria-albuns.php">← Voltar aos álbuns</a>
</div>

<?php if (!empty($_GET['ok']) || $mensagem !== ''): ?>
    <div class="admin-ok" style="background:#dcfce7;color:#166534;border-radius:14px;padding:14px 18px;margin-bottom:18px;font-weight:800;">
        <?php
        $nEnv = (int)($_GET['n'] ?? 0);
        $avisosOk = [
            'legendas' => 'Legendas guardadas.', 'ordem' => 'Ordem das fotografias guardada.', 'capa' => 'Capa do álbum mudada.',
            'apagada' => 'Fotografia apagada.', 'ocultada' => 'Fotografia oculta: deixa de aparecer no site.', 'mostrada' => 'Fotografia de novo visível no site.',
            'enviadas' => $nEnv === 1 ? '1 fotografia acrescentada ao álbum.' : "$nEnv fotografias acrescentadas ao álbum.",
        ];
        echo $mensagem !== '' ? htmlspecialchars($mensagem) : htmlspecialchars($avisosOk[$_GET['ok'] ?? ''] ?? 'Álbum atualizado.');
        ?>
    </div>
<?php endif; ?>

<?php if (!empty($errosUpload)): ?>
    <div class="admin-erro" style="background:#fee2e2;color:#991b1b;border-radius:14px;padding:14px 18px;margin-bottom:18px;font-weight:800;">
        <?php foreach ($errosUpload as $e): ?>
            <div><?= $e ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="ga-pagina">
<div>

<div class="table-box">
    <h2><?= htmlspecialchars($album['nome']) ?></h2>
    <?php if ($album['origem'] !== 'manual'): ?>
        <p style="background:#eff6ff;color:#1e40af;border-radius:12px;padding:12px 14px;font-weight:700;margin-top:0">
            Este álbum é <strong>automático</strong>: pertence a
            <?= $album['origem'] === 'evento' ? 'um evento' : 'um ponto de interesse' ?>
            e o nome acompanha o da origem. Pode gerir aqui as fotografias à mesma.
        </p>
    <?php endif; ?>

    <h3 style="margin:0 0 10px;font-size:17px">Acrescentar fotografias</h3>
    <form method="POST" enctype="multipart/form-data" data-sem-aviso>
        <div class="ga-largar" data-enviar-fotos="galeria-album.php?id=<?= (int)$id ?>">
            <i class="bi bi-cloud-arrow-up" aria-hidden="true"></i>
            <div class="ga-largar__texto">
                <strong class="ga-largar__titulo">Largue aqui as fotografias ou escolha-as no computador</strong>
                <small>Pode escolher várias de uma vez. As fotografias grandes (as do telemóvel, por exemplo) são reduzidas antes de enviar.</small>
            </div>
            <div class="ga-largar__botoes">
                <button type="button" class="adm-botao ga-largar__escolher" hidden><i class="bi bi-folder2-open" aria-hidden="true"></i> Escolher no computador</button>
                <input type="file" id="gaFicheiros" name="fotos[]" accept="image/*" multiple aria-label="Fotografias para acrescentar ao álbum">
                <button class="btn ga-largar__enviar" name="enviar_fotos" value="1">Enviar fotografias</button>
            </div>
        </div>
        <ul class="ga-fila" aria-label="Fotografias a enviar"></ul>
        <p class="ga-fila-resumo" role="status" aria-live="polite"></p>
    </form>
</div>

<div class="table-box" id="fotografias">
    <h2>Fotografias do álbum (<?= count($imagens) ?>)</h2>

    <?php if (empty($imagens)): ?>
        <p>Ainda não há fotografias neste álbum.</p>
    <?php else: ?>
        <form method="POST" id="formLegendas">
            <div class="ga-barra">
                <p><i class="bi bi-arrows-move" aria-hidden="true"></i> Arraste pela pega ou use as setas para mudar a ordem, e «Ocultar» para tirar uma fotografia do site sem a apagar: fica tudo guardado sozinho. As legendas guardam-se com o botão.</p>
                <button class="btn" type="submit" name="guardar_legendas" value="1"><i class="bi bi-check2" aria-hidden="true"></i> Guardar legendas</button>
            </div>

            <ol class="ga-grelha" data-ordenar-grelha="galeria-album.php?id=<?= $id ?>" aria-label="Fotografias do álbum, pela ordem do site">
                <?php foreach ($imagens as $k => $img): ?>
                    <?php
                    $eCapa = ($album['capa'] === $img['ficheiro']);
                    $iid = (int)$img['id'];
                    $visivel = !empty($img['ativo']);
                    $nome = trim((string)($img['titulo'] ?? '')) ?: 'fotografia ' . ($k + 1);
                    ?>
                    <li class="ga-cartao<?= $eCapa ? ' is-capa' : '' ?><?= $visivel ? '' : ' is-oculta' ?>" data-id="<?= $iid ?>">
                        <div class="ga-topo">
                            <b class="ga-num"><?= $k + 1 ?>.º</b>
                            <?php if ($eCapa): ?><span class="ga-selo">Capa</span><?php endif; ?>
                            <span class="ga-selo ga-selo--oculta">Oculta</span>
                            <span class="ga-ferramentas">
                                <span class="ga-pega" title="Arrastar para mudar a ordem" aria-hidden="true"><i class="bi bi-grip-vertical"></i></span>
                                <button type="submit" name="mover" value="<?= $iid ?>:-1" data-mover="-1" aria-label="Passar «<?= htmlspecialchars($nome) ?>» para antes" title="Passar para antes"><i class="bi bi-chevron-left" aria-hidden="true"></i></button>
                                <button type="submit" name="mover" value="<?= $iid ?>:1" data-mover="1" aria-label="Passar «<?= htmlspecialchars($nome) ?>» para depois" title="Passar para depois"><i class="bi bi-chevron-right" aria-hidden="true"></i></button>
                            </span>
                        </div>
                        <img class="ga-foto" src="<?= htmlspecialchars(imagemGaleriaUrl($img['ficheiro'])) ?>" alt="" draggable="false" loading="lazy">

                        <label for="leg<?= $iid ?>">Legenda</label>
                        <input type="text" id="leg<?= $iid ?>" name="legenda[<?= $iid ?>]" value="<?= htmlspecialchars($img['titulo'] ?? '') ?>" maxlength="255">

                        <div class="ga-acoes">
                            <?php if ($eCapa): ?>
                                <span class="btn secondary is-inativo">É a capa</span>
                            <?php elseif (!$visivel): ?>
                                <span class="btn secondary is-inativo" title="Uma fotografia oculta não pode ser a capa" data-capa-href="galeria-album.php?id=<?= $id ?>&capa=<?= urlencode($img['ficheiro']) ?>">Definir capa</span>
                            <?php else: ?>
                                <a class="btn secondary" href="galeria-album.php?id=<?= $id ?>&capa=<?= urlencode($img['ficheiro']) ?>">Definir capa</a>
                            <?php endif; ?>
                            <button type="submit" class="btn secondary" name="visivel" value="<?= $iid ?>:<?= $visivel ? 0 : 1 ?>" data-visivel aria-pressed="<?= $visivel ? 'false' : 'true' ?>" aria-label="<?= $visivel ? 'Ocultar' : 'Mostrar' ?> «<?= htmlspecialchars($nome) ?>» no site">
                                <i class="bi <?= $visivel ? 'bi-eye-slash' : 'bi-eye' ?>" aria-hidden="true"></i> <span><?= $visivel ? 'Ocultar' : 'Mostrar' ?></span>
                            </button>
                            <a class="btn danger ga-apagar" href="galeria-album.php?id=<?= $id ?>&apagar=<?= $iid ?>"
                               onclick="return confirm('Apagar esta fotografia? Não se pode desfazer. Para a tirar só do site, use «Ocultar».')">Apagar</a>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>

            <p style="margin:18px 0 0"><button class="btn" type="submit" name="guardar_legendas" value="1"><i class="bi bi-check2" aria-hidden="true"></i> Guardar legendas</button></p>
        </form>
    <?php endif; ?>
</div>

<div class="table-box">
    <h2>Nome e descrição</h2>
    <form method="POST">
        <label for="gaNome">Nome do álbum</label>
        <input type="text" id="gaNome" name="nome" value="<?= htmlspecialchars($album['nome']) ?>" required>

        <label for="gaDescricao">Descrição</label>
        <textarea id="gaDescricao" name="descricao"><?= htmlspecialchars($album['descricao'] ?? '') ?></textarea>

        <label style="display:flex;gap:10px;align-items:center;margin-bottom:18px;">
            <input type="checkbox" name="ativo" value="1" <?= $album['ativo'] ? 'checked' : '' ?> style="width:auto;margin:0;">
            Álbum visível no site
        </label>

        <button class="btn" name="guardar_album" value="1">Guardar</button>
    </form>
</div>

</div>
<?php painelPaginaInicial($pdo, $album, $imagens); ?>
</div>

<script src="assets/ordenar-grelha.js?v=20261216e" defer></script>
<script src="assets/galeria-album.js?v=20261216" defer></script>

<?php require_once __DIR__ . "/includes/footer.php"; ?>
