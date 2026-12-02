<?php
/**
 * Formulário dos eventos no backoffice — CORE, igual em todos os sites (02/12/2026).
 *
 * Arrumado como o dos eventos na Intranet: secções (O evento / Quando / Onde / Imagens / Inscrições), etiqueta visível
 * em todos os campos, descrição com formatação (includes/texto_rico.php), inscrições com data de abertura e de fecho.
 * Usado por adicionar_evento.php e editar_evento.php; os erros aparecem junto ao campo e o que foi escrito volta.
 */
require_once __DIR__ . "/../../includes/texto_rico.php";
require_once __DIR__ . "/../../includes/texto.php";

/** datetime-local → «AAAA-MM-DD HH:MM:SS» (ou null se vazio/inválido). */
function eventoFormData(?string $v): ?string
{
    $v = trim((string)$v);
    if ($v === '') return null;
    $t = strtotime(str_replace('T', ' ', $v));
    return $t ? date('Y-m-d H:i:s', $t) : null;
}

/** «AAAA-MM-DD HH:MM:SS» → valor do datetime-local. */
function eventoFormInput(?string $v): string
{
    return !empty($v) && strtotime($v) ? date('Y-m-d\TH:i', strtotime($v)) : '';
}

/**
 * Lê e valida o POST. Devolve [dados para gravar, erros por campo].
 * As frases dos erros dizem o que fazer (checklist «Transação» da AMA).
 */
function eventoFormLer(array $post): array
{
    $e = [];
    $d = [
        'titulo'            => mb_substr(trim($post['titulo'] ?? ''), 0, 255),
        'descricao'         => textoRicoLimpar((string)($post['descricao'] ?? '')),
        'data_evento'       => eventoFormData($post['data_evento'] ?? ''),
        'data_fim'          => eventoFormData($post['data_fim'] ?? ''),
        'categoria'         => in_array($post['categoria'] ?? '', $GLOBALS['CATEGORIAS_CONTEUDO'] ?? [], true) ? $post['categoria'] : null,
        'local'             => trim($post['local'] ?? '') !== '' ? mb_substr(trim($post['local']), 0, 255) : null,
        'latitude'          => trim(str_replace(',', '.', $post['latitude'] ?? '')) ?: null,
        'longitude'         => trim(str_replace(',', '.', $post['longitude'] ?? '')) ?: null,
        'foco_x'            => max(0, min(100, (int)($post['foco_x'] ?? 50))),
        'foco_y'            => max(0, min(100, (int)($post['foco_y'] ?? 50))),
        'inscricoes_ativas' => isset($post['inscricoes_ativas']) ? 1 : 0,
        'inscricoes_vagas'  => trim($post['inscricoes_vagas'] ?? '') !== '' ? max(1, (int)$post['inscricoes_vagas']) : null,
        'inscricoes_abre'   => eventoFormData($post['inscricoes_abre'] ?? ''),
        'inscricoes_ate'    => eventoFormData($post['inscricoes_ate'] ?? ''),
        'repetir'           => in_array($post['repetir'] ?? '', ['semanal', 'mensal', 'anual'], true) ? $post['repetir'] : 'nao',
        'repeticoes'        => max(1, min(60, (int)($post['repeticoes'] ?? 1))),
    ];
    if ($d['titulo'] === '') $e['titulo'] = 'Escreva o título do evento.';
    if (textoSimples($d['descricao']) === '') $e['descricao'] = 'Escreva uma descrição do evento (o que é, para quem, o que levar…).';
    if (!$d['data_evento']) $e['data_evento'] = 'Indique o dia e a hora em que o evento começa.';
    if (trim($post['data_fim'] ?? '') !== '' && !$d['data_fim']) $e['data_fim'] = 'A data de fim não é válida: escolha o dia e a hora, ou deixe-a vazia.';
    elseif ($d['data_fim'] && $d['data_evento'] && $d['data_fim'] < $d['data_evento']) $e['data_fim'] = 'A data de fim tem de ser depois do início. Corrija-a ou deixe-a vazia.';
    foreach (['latitude' => [-90, 90, 'Latitude: escreva um número entre -90 e 90 (ex.: 38.805), ou deixe vazio.'],
              'longitude' => [-180, 180, 'Longitude: escreva um número entre -180 e 180 (ex.: -7.46), ou deixe vazio.']] as $c => [$min, $max, $msg]) {
        if ($d[$c] !== null && (!is_numeric($d[$c]) || $d[$c] < $min || $d[$c] > $max)) $e[$c] = $msg;
    }
    if ($d['inscricoes_abre'] && $d['inscricoes_ate'] && $d['inscricoes_ate'] <= $d['inscricoes_abre']) {
        $e['inscricoes_ate'] = 'As inscrições têm de fechar depois de abrirem. Corrija uma das datas.';
    }
    return [$d, $e];
}

/** Copia os campos extra da inscrição de um evento para outro (repetições/réplicas). */
function eventoCopiarCamposExtra(PDO $pdo, int $deId, int $paraId): void
{
    $pdo->prepare("INSERT INTO eventos_campos_extra (evento_id, label, tipo, opcoes, obrigatorio, ordem)
                   SELECT ?, label, tipo, opcoes, obrigatorio, ordem FROM eventos_campos_extra WHERE evento_id = ?")
        ->execute([$paraId, $deId]);
}

/**
 * Cria as cópias de um evento (Repetir/Replicar), deslocando todas as datas pelo mesmo intervalo,
 * com os mesmos campos extra. Devolve quantas criou.
 */
function eventoCriarRepeticoes(PDO $pdo, int $baseId, array $d, ?string $imagem): int
{
    $intervalos = ['semanal' => 'P7D', 'mensal' => 'P1M', 'anual' => 'P1Y'];
    if (!isset($intervalos[$d['repetir']]) || $d['repeticoes'] < 2 || !$d['data_evento']) return 0;
    $ins = $pdo->prepare("INSERT INTO eventos (titulo, descricao, data_evento, data_fim, imagem, imagem_foco_x, imagem_foco_y, categoria, local, latitude, longitude, inscricoes_ativas, inscricoes_vagas, inscricoes_abre, inscricoes_ate) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $iv = new DateInterval($intervalos[$d['repetir']]);
    $datas = [];
    foreach (['data_evento', 'data_fim', 'inscricoes_abre', 'inscricoes_ate'] as $c) $datas[$c] = $d[$c] ? new DateTime($d[$c]) : null;
    $n = 0;
    for ($i = 1; $i < $d['repeticoes']; $i++) {
        $v = [];
        foreach ($datas as $c => $dt) { if ($dt) $dt->add($iv); $v[$c] = $dt ? $dt->format('Y-m-d H:i:s') : null; }
        $ins->execute([$d['titulo'], $d['descricao'], $v['data_evento'], $v['data_fim'], $imagem, $d['foco_x'], $d['foco_y'], $d['categoria'],
                       $d['local'], $d['latitude'], $d['longitude'], $d['inscricoes_ativas'], $d['inscricoes_vagas'], $v['inscricoes_abre'], $v['inscricoes_ate']]);
        eventoCopiarCamposExtra($pdo, $baseId, (int)$pdo->lastInsertId());
        $n++;
    }
    return $n;
}

/** Etiqueta do backoffice: texto, e * (obrigatório) ou «(opcional)». */
function eventoRotulo(string $id, string $texto, bool $obrigatorio): string
{
    return '<label for="' . $id . '">' . htmlspecialchars($texto) . ' '
        . ($obrigatorio ? '<span class="evf-ob" aria-hidden="true">*</span>' : '<span class="evf-opc">(opcional)</span>') . '</label>';
}

function eventoErro(array $erros, string $c): string
{
    return isset($erros[$c]) ? '<div class="evf-erro" id="erro-' . $c . '"><i class="bi bi-exclamation-circle"></i> ' . htmlspecialchars($erros[$c]) . '</div>' : '';
}

function eventoErroAttrs(array $erros, string $c): string
{
    return isset($erros[$c]) ? ' aria-invalid="true" aria-describedby="erro-' . $c . '"' : '';
}

/**
 * O formulário. $v = valores atuais (linha de eventos, ou o POST devolvido depois de um erro),
 * $modo = 'novo' | 'editar'. Em «editar», $extra traz: campos (campos extra), inscricoes (n, pessoas), fotos (galeria), id.
 */
function eventoFormulario(array $v, array $erros, string $modo, array $extra = []): void
{
    $h = fn($x) => htmlspecialchars((string)$x, ENT_QUOTES, 'UTF-8');
    $novo = $modo === 'novo';
    $id = (int)($extra['id'] ?? 0);
    $ativas = !empty($v['inscricoes_ativas']);
    ?>
<style>
.evf{display:flex;flex-direction:column;gap:18px;max-width:1100px}
.evf fieldset{border:1px solid var(--adm-borda,#e4e8ee);border-radius:16px;padding:20px 22px 6px;margin:0;background:#fff;min-width:0}
.evf legend{font-weight:800;font-size:17px;color:var(--adm-texto,#1b2430);padding:0 8px;display:flex;align-items:center;gap:8px}
.evf legend i{color:var(--adm-principal,#242A30)}
.evf .evf-nota{color:#5b6573;font-size:14px;margin:0 0 6px}
.evf .evf-ob{color:#b42318;font-weight:800}
.evf .evf-opc{color:#5b6573;font-weight:500;font-size:13px}
.evf .evf-ajuda{color:#5b6573;font-size:13.5px;margin:-8px 0 14px;line-height:1.45}
.evf .evf-2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0 16px}
.evf .evf-3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:0 16px}
.evf .evf-erro{color:#b42318;font-weight:700;font-size:14px;margin:-10px 0 14px;display:flex;gap:6px;align-items:flex-start}
.evf [aria-invalid=true]{border-color:#d92d20!important}
.evf .evf-resumo{border:2px solid #d92d20;background:#fef3f2;border-radius:14px;padding:14px 18px;color:#7a271a}
.evf .evf-resumo ul{margin:6px 0 0;padding-left:20px}
.evf .evf-resumo a{color:#7a271a;font-weight:700}
.evf .evf-check{display:flex!important;align-items:center;gap:10px;font-weight:700;margin:0 0 16px!important}
.evf .evf-check input{width:20px;height:20px;margin:0}
.evf .evf-base{background:#f8fafc;border:1px solid var(--adm-borda,#e4e8ee);border-radius:12px;padding:12px 14px;margin:0 0 16px;font-size:14px}
.evf .evf-base strong{display:block;margin-bottom:2px}
.evf .evf-sub{font-weight:800;margin:4px 0 8px;font-size:15px}
.evf .tr-editor{margin-bottom:16px}
.evf .evf-campos{list-style:none;margin:0 0 12px;padding:0;display:flex;flex-wrap:wrap;gap:6px}
.evf .evf-campos li{border:1px solid var(--adm-borda,#e4e8ee);border-radius:999px;padding:4px 12px;font-size:13.5px;font-weight:600;background:#f8fafc}
.evf .evf-resumo-insc{display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;background:#f8fafc;border:1px solid var(--adm-borda,#e4e8ee);border-radius:12px;padding:12px 14px;margin:0 0 16px}
.evf .evf-preview{width:320px;max-width:100%;height:190px;object-fit:cover;border-radius:14px;margin:0 0 12px;display:block}
.evf .evf-fotos{display:grid;grid-template-columns:repeat(auto-fill,minmax(140px,1fr));gap:10px;margin:0 0 14px}
.evf .evf-fotos div{border:1px solid var(--adm-borda,#e4e8ee);border-radius:12px;padding:8px;background:#fff}
.evf .evf-fotos img{width:100%;height:90px;object-fit:cover;border-radius:8px;display:block;margin-bottom:8px}
.evf .evf-fim{display:flex;gap:10px;flex-wrap:wrap}
.evf .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;text-align:center}
.campo-extra-linha{display:grid;grid-template-columns:minmax(0,1.6fr) minmax(0,1fr) auto auto;gap:10px;align-items:center;background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:10px;margin-bottom:10px}
.campo-extra-linha input[type=text],.campo-extra-linha select,.campo-extra-linha textarea{margin:0!important}
.campo-extra-linha textarea{grid-column:1/-1}
.campo-extra-linha label{display:flex!important;align-items:center;gap:6px;font-weight:700;white-space:nowrap;margin:0!important}
@media(max-width:760px){.evf .evf-2,.evf .evf-3{grid-template-columns:1fr}.campo-extra-linha{grid-template-columns:1fr 1fr}}
</style>

<form method="POST" enctype="multipart/form-data" class="evento-admin-form" style="background:none!important;border:0!important;box-shadow:none!important;padding:0!important">
<div class="evf">
    <?php if ($erros): ?>
        <div class="evf-resumo" id="evfResumo" role="alert" tabindex="-1"><strong><?= count($erros) === 1 ? 'Há 1 campo por corrigir:' : 'Há ' . count($erros) . ' campos por corrigir:' ?></strong>
            <ul><?php foreach ($erros as $c => $msg): ?><li><a href="#ev_<?= $h($c) ?>"><?= $h($msg) ?></a></li><?php endforeach; ?></ul></div>
    <?php endif; ?>
    <p class="evf-nota">Os campos assinalados com <span class="evf-ob" aria-hidden="true">*</span> são obrigatórios.</p>

    <fieldset>
        <legend><i class="bi bi-calendar-event" aria-hidden="true"></i> O evento</legend>
        <?= eventoRotulo('ev_titulo', 'Título', true) ?>
        <input type="text" id="ev_titulo" name="titulo" maxlength="255" required value="<?= $h($v['titulo'] ?? '') ?>"<?= eventoErroAttrs($erros, 'titulo') ?>>
        <?= eventoErro($erros, 'titulo') ?>

        <?= eventoRotulo('ev_descricao', 'Descrição', true) ?>
        <p class="evf-ajuda" style="margin-top:0">Pode pôr negrito, cores e listas com a barra por cima do texto.</p>
        <textarea id="ev_descricao" name="descricao" data-texto-rico placeholder="O que é, para quem, o que levar…"<?= eventoErroAttrs($erros, 'descricao') ?>><?= $h(textoRicoLimpar((string)($v['descricao'] ?? ''))) ?></textarea>
        <?= eventoErro($erros, 'descricao') ?>

        <?= eventoRotulo('ev_categoria', 'Categoria', false) ?>
        <select id="ev_categoria" name="categoria">
            <option value="">Sem categoria</option>
            <?php foreach ($GLOBALS['CATEGORIAS_CONTEUDO'] ?? [] as $cat): ?>
                <option value="<?= $h($cat) ?>"<?= ($v['categoria'] ?? '') === $cat ? ' selected' : '' ?>><?= $h($cat) ?></option>
            <?php endforeach; ?>
        </select>
    </fieldset>

    <fieldset>
        <legend><i class="bi bi-clock" aria-hidden="true"></i> Quando</legend>
        <div class="evf-2">
            <div><?= eventoRotulo('ev_data_evento', 'Início (dia e hora)', true) ?>
                <input type="datetime-local" id="ev_data_evento" name="data_evento" required value="<?= $h(eventoFormInput($v['data_evento'] ?? '')) ?>"<?= eventoErroAttrs($erros, 'data_evento') ?>>
                <?= eventoErro($erros, 'data_evento') ?></div>
            <div><?= eventoRotulo('ev_data_fim', 'Fim (dia e hora)', false) ?>
                <input type="datetime-local" id="ev_data_fim" name="data_fim" value="<?= $h(eventoFormInput($v['data_fim'] ?? '')) ?>"<?= eventoErroAttrs($erros, 'data_fim') ?>>
                <?= eventoErro($erros, 'data_fim') ?></div>
        </div>
        <p class="evf-ajuda">Só para eventos de mais de um dia (ex.: festas de 12 a 15 de agosto). O evento aparece em todos os dias do intervalo.</p>
        <div class="evf-2">
            <div><?= eventoRotulo('ev_repetir', $novo ? 'Repetir' : 'Replicar (cria novas cópias)', false) ?>
                <select id="ev_repetir" name="repetir">
                    <?php foreach (['nao' => $novo ? 'Não repetir' : 'Não replicar', 'semanal' => 'Todas as semanas', 'mensal' => 'Todos os meses', 'anual' => 'Todos os anos'] as $k => $t): ?>
                        <option value="<?= $k ?>"<?= ($v['repetir'] ?? 'nao') === $k ? ' selected' : '' ?>><?= $t ?></option>
                    <?php endforeach; ?>
                </select></div>
            <div><?= eventoRotulo('ev_repeticoes', 'Quantas vezes, no total', false) ?>
                <input type="number" id="ev_repeticoes" name="repeticoes" min="1" max="60" value="<?= (int)($v['repeticoes'] ?? 1) ?>"></div>
        </div>
        <p class="evf-ajuda"><?= $novo ? 'Ex.: «Todos os anos» e 5 criam o evento em 5 anos seguidos (Natal, aniversário da freguesia…), com os mesmos campos de inscrição.'
            : 'Cria NOVOS eventos no futuro a partir deste, com os mesmos campos de inscrição; este fica como está.' ?></p>
    </fieldset>

    <fieldset>
        <legend><i class="bi bi-geo-alt" aria-hidden="true"></i> Onde</legend>
        <?= eventoRotulo('ev_local', 'Local', false) ?>
        <input type="text" id="ev_local" name="local" maxlength="255" placeholder="Ex.: Largo da Igreja" value="<?= $h($v['local'] ?? '') ?>">
        <div class="evf-2">
            <div><?= eventoRotulo('ev_latitude', 'Latitude', false) ?>
                <input type="text" id="ev_latitude" name="latitude" inputmode="decimal" placeholder="Ex.: 38.805" value="<?= $h($v['latitude'] ?? '') ?>"<?= eventoErroAttrs($erros, 'latitude') ?>>
                <?= eventoErro($erros, 'latitude') ?></div>
            <div><?= eventoRotulo('ev_longitude', 'Longitude', false) ?>
                <input type="text" id="ev_longitude" name="longitude" inputmode="decimal" placeholder="Ex.: -7.46" value="<?= $h($v['longitude'] ?? '') ?>"<?= eventoErroAttrs($erros, 'longitude') ?>>
                <?= eventoErro($erros, 'longitude') ?></div>
        </div>
        <p class="evf-ajuda">Com as coordenadas, o evento aparece também no <a href="/mapa.php" target="_blank" rel="noopener">mapa da freguesia</a>.</p>
    </fieldset>

    <fieldset>
        <legend><i class="bi bi-image" aria-hidden="true"></i> Imagens</legend>
        <?= eventoRotulo('imagemCapaInput', 'Imagem do evento', false) ?>
        <?php if (!$novo && !empty($v['imagem'])): ?>
            <img class="evf-preview" src="../assets/img/<?= $h($v['imagem']) ?>" alt="Imagem atual do evento">
        <?php endif; ?>
        <input type="file" name="imagem" id="imagemCapaInput" accept="image/*">
        <p class="evf-ajuda">É a capa: aparece nos cartões e no topo da página do evento. Formato horizontal fica melhor.<?= !$novo && !empty($v['imagem']) ? ' Escolha outra só se a quiser trocar.' : '' ?></p>
        <div class="foco-picker-wrap" id="focoPickerWrap" hidden>
            <p class="evf-ajuda" style="margin:0 0 8px">Clique na imagem para marcar o ponto mais importante (ex.: uma cara). Esse ponto fica sempre à vista quando a imagem é cortada.</p>
            <div class="foco-picker">
                <img id="focoPreviewImg" alt="Pré-visualização da imagem do evento">
                <div class="foco-marker" id="focoMarker"></div>
            </div>
            <input type="hidden" name="foco_x" id="focoX" value="<?= (int)($v["foco_x"] ?? $v["imagem_foco_x"] ?? 50) ?>">
            <input type="hidden" name="foco_y" id="focoY" value="<?= (int)($v["foco_y"] ?? $v["imagem_foco_y"] ?? 50) ?>">
        </div>

        <?= eventoRotulo('ev_fotos', 'Fotografias para a Galeria', false) ?>
        <?php if (!empty($extra['fotos'])): ?>
            <div class="evf-fotos">
                <?php foreach ($extra['fotos'] as $f): ?>
                    <div><img src="<?= $h('..' . imagemGaleriaUrl($f['ficheiro'])) ?>" alt="">
                        <a class="btn danger" href="editar_evento.php?id=<?= $id ?>&apagar_foto=<?= (int)$f['id'] ?>" onclick="return confirm('Apagar esta fotografia?')">Apagar</a></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <input type="file" id="ev_fotos" name="fotos[]" accept="image/*" multiple>
        <p class="evf-ajuda">Pode escolher várias. Vão para a Galeria, num álbum com o título do evento.</p>
    </fieldset>

    <fieldset>
        <legend><i class="bi bi-clipboard2-check" aria-hidden="true"></i> Inscrições</legend>
        <label class="evf-check"><input type="checkbox" name="inscricoes_ativas" id="ev_inscricoes_ativas"<?= $ativas ? ' checked' : '' ?>> Aceitar inscrições neste evento (ex.: excursões, workshops)</label>
        <div id="evfInscricoes"<?= $ativas ? '' : ' hidden' ?>>
            <div class="evf-3">
                <div><?= eventoRotulo('ev_inscricoes_abre', 'Abrem em', false) ?>
                    <input type="datetime-local" id="ev_inscricoes_abre" name="inscricoes_abre" value="<?= $h(eventoFormInput($v['inscricoes_abre'] ?? '')) ?>"></div>
                <div><?= eventoRotulo('ev_inscricoes_ate', 'Fecham em', false) ?>
                    <input type="datetime-local" id="ev_inscricoes_ate" name="inscricoes_ate" value="<?= $h(eventoFormInput($v['inscricoes_ate'] ?? '')) ?>"<?= eventoErroAttrs($erros, 'inscricoes_ate') ?>>
                    <?= eventoErro($erros, 'inscricoes_ate') ?></div>
                <div><?= eventoRotulo('ev_inscricoes_vagas', 'Limite de vagas', false) ?>
                    <input type="number" id="ev_inscricoes_vagas" name="inscricoes_vagas" min="1" placeholder="Sem limite" value="<?= $h($v['inscricoes_vagas'] ?? '') ?>"></div>
            </div>
            <p class="evf-ajuda">Sem «abrem em», abrem já. Sem «fecham em», fecham quando o evento começa. Sem limite, não há número máximo de pessoas.</p>

            <div class="evf-base"><strong>Pedido sempre no formulário de inscrição</strong>
                Nome (obrigatório), email ou telefone (pelo menos um), número de pessoas e observações.</div>

            <p class="evf-sub">Perguntas extra</p>
            <?php if ($novo): ?>
                <p class="evf-ajuda" style="margin-top:0">Ex.: «Precisa de almoço?», «Restrição alimentar», «Em que paragem apanha o autocarro?». Texto curto ou longo, número, data, escolha numa lista, sim/não ou foto/ficheiro.</p>
                <div id="camposExtraLista"></div>
                <button type="button" class="btn secondary" id="btnAdicionarCampoExtra" style="margin-bottom:16px"><i class="bi bi-plus-lg"></i> Acrescentar pergunta</button>
            <?php else: ?>
                <?php if (!empty($extra['campos'])): ?>
                    <ul class="evf-campos"><?php foreach ($extra['campos'] as $c): ?><li><?= $h($c['label']) ?><?= $c['obrigatorio'] ? ' *' : '' ?> · <?= $h(EVENTO_CAMPO_TIPOS[eventoCampoTipo($c['tipo'])] ?? '') ?></li><?php endforeach; ?></ul>
                <?php else: ?>
                    <p class="evf-ajuda" style="margin-top:0">Ainda não há perguntas extra.</p>
                <?php endif; ?>
                <a class="btn secondary" href="evento_campos.php?evento_id=<?= $id ?>" style="margin-bottom:16px"><i class="bi bi-list-check"></i> <?= !empty($extra['campos']) ? 'Mudar as perguntas extra' : 'Acrescentar perguntas extra' ?></a>
                <?php if (!empty($extra['inscricoes']['n'])): ?>
                    <div class="evf-resumo-insc"><strong><?= (int)$extra['inscricoes']['n'] ?> inscrição(ões) · <?= (int)$extra['inscricoes']['pessoas'] ?> pessoa(s)<?= !empty($v['inscricoes_vagas']) ? ' de ' . (int)$v['inscricoes_vagas'] . ' vagas' : '' ?><?= !empty($extra['inscricoes']['novas']) ? ' · ' . (int)$extra['inscricoes']['novas'] . ' por ver' : '' ?></strong>
                        <a class="btn secondary" href="evento_inscricoes.php?id=<?= $id ?>"><i class="bi bi-people"></i> Ver inscrições</a></div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </fieldset>

    <div class="evf-fim"><button class="btn" type="submit"><i class="bi bi-check-lg"></i> <?= $novo ? 'Guardar evento' : 'Guardar alterações' ?></button>
        <a class="btn secondary" href="eventos.php">Cancelar</a></div>
</div>
</form>

<?php textoRicoEditor(); ?>
<script src="assets/foco-imagem.js"></script>
<script>
document.addEventListener("DOMContentLoaded", function () {
    var r = document.getElementById("evfResumo");
    if (r) {
        r.focus({ preventScroll: true }); r.scrollIntoView({ block: "center" });
        r.addEventListener("click", function (e) { var a = e.target.closest("a"); if (!a) return; var c = document.getElementById(a.getAttribute("href").slice(1));
            if (!c) return; e.preventDefault(); if (c.style.display === "none") c = (c.previousElementSibling && c.previousElementSibling.querySelector(".tr-area")) || c; c.scrollIntoView({ block: "center" }); if (c.focus) c.focus({ preventScroll: true }); });
    }
    // O editor da descrição é uma <div> editável: dar-lhe o nome e o estado do campo (leitor de ecrã) e ligar a etiqueta.
    var ta = document.getElementById("ev_descricao"), area = ta && ta.parentNode.querySelector(".tr-area");
    if (area) {
        area.id = "ev_descricao_area"; area.setAttribute("role", "textbox"); area.setAttribute("aria-multiline", "true");
        area.setAttribute("aria-label", "Descrição (obrigatório)");
        if (ta.getAttribute("aria-invalid")) { area.setAttribute("aria-invalid", "true"); area.setAttribute("aria-describedby", "erro-descricao"); area.parentNode.style.borderColor = "#d92d20"; }
        var lab = document.querySelector('label[for="ev_descricao"]');
        if (lab) lab.addEventListener("click", function (e) { e.preventDefault(); area.focus(); });
    }
    // As opções das inscrições só aparecem quando se aceitam inscrições.
    var chk = document.getElementById("ev_inscricoes_ativas"), bloco = document.getElementById("evfInscricoes");
    chk.addEventListener("change", function () { bloco.hidden = !chk.checked; });

    initFocoPicker({
        fileInputId: "imagemCapaInput", previewWrapId: "focoPickerWrap", previewImgId: "focoPreviewImg",
        markerId: "focoMarker", hiddenXId: "focoX", hiddenYId: "focoY"
        <?php if (!$novo && !empty($v['imagem'])): ?>
        , existingUrl: "../assets/img/<?= htmlspecialchars($v['imagem'], ENT_QUOTES) ?>", initialX: <?= (int)($v['imagem_foco_x'] ?? 50) ?>, initialY: <?= (int)($v['imagem_foco_y'] ?? 50) ?>
        <?php endif; ?>
    });

    // Perguntas extra (só ao criar; ao editar há a página própria, porque as respostas já dadas ficam ligadas a cada pergunta)
    var lista = document.getElementById("camposExtraLista");
    if (!lista) return;
    var tipos = <?= json_encode(EVENTO_CAMPO_TIPOS, JSON_UNESCAPED_UNICODE) ?>;
    var n = 0;
    function novaLinha(dados) {
        dados = dados || {};
        var linha = document.createElement("div"); linha.className = "campo-extra-linha";
        var prefixo = "campo_extra[" + n + "]", idBase = "cx" + (n++);
        var inputLabel = document.createElement("input"); inputLabel.type = "text"; inputLabel.name = prefixo + "[label]"; inputLabel.id = idBase + "l";
        inputLabel.placeholder = "Pergunta, ex.: Precisa de almoço?"; inputLabel.setAttribute("aria-label", "Pergunta");
        var selectTipo = document.createElement("select"); selectTipo.name = prefixo + "[tipo]"; selectTipo.setAttribute("aria-label", "Tipo de resposta");
        Object.keys(tipos).forEach(function (valor) { var o = document.createElement("option"); o.value = valor; o.textContent = tipos[valor]; selectTipo.appendChild(o); });
        var opcoes = document.createElement("textarea"); opcoes.name = prefixo + "[opcoes]"; opcoes.rows = 3; opcoes.hidden = true;
        opcoes.setAttribute("aria-label", "Opções da lista, uma por linha"); opcoes.placeholder = "Uma opção por linha. Ex.:\nParagem da igreja\nParagem do largo";
        selectTipo.addEventListener("change", function () { opcoes.hidden = selectTipo.value !== "escolha"; opcoes.required = !opcoes.hidden; if (!opcoes.hidden) opcoes.focus(); });
        var lab = document.createElement("label"); var ob = document.createElement("input"); ob.type = "checkbox"; ob.name = prefixo + "[obrigatorio]";
        lab.appendChild(ob); lab.appendChild(document.createTextNode(" Obrigatória"));
        var rem = document.createElement("button"); rem.type = "button"; rem.className = "btn danger"; rem.textContent = "Tirar";
        rem.addEventListener("click", function () { linha.remove(); });
        [inputLabel, selectTipo, lab, rem, opcoes].forEach(function (el) { linha.appendChild(el); });
        lista.appendChild(linha);
        // depois de um erro, as perguntas já escritas voltam
        if (dados.label) inputLabel.value = dados.label;
        if (dados.tipo && tipos[dados.tipo]) { selectTipo.value = dados.tipo; opcoes.hidden = dados.tipo !== "escolha"; opcoes.required = !opcoes.hidden; }
        if (dados.opcoes) opcoes.value = dados.opcoes;
        if (dados.obrigatorio) ob.checked = true;
        return inputLabel;
    }
    document.getElementById("btnAdicionarCampoExtra").addEventListener("click", function () { novaLinha().focus(); });
    <?= json_encode(array_values(array_filter((array)($v['campo_extra'] ?? []), 'is_array')), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>.forEach(novaLinha);
});
</script>
    <?php
}
