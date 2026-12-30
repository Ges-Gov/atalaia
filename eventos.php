<?php require_once "includes/header.php"; ?>
<?php require_once __DIR__ . '/includes/texto.php'; ?>

<?php
$mes = isset($_GET['mes']) ? (int)$_GET['mes'] : (int)date('m');
$ano = isset($_GET['ano']) ? (int)$_GET['ano'] : (int)date('Y');
if ($mes < 1 || $mes > 12) $mes = (int)date('m');
if ($ano < 2000 || $ano > 2100) $ano = (int)date('Y');

$primeiroDia = "$ano-" . str_pad($mes, 2, "0", STR_PAD_LEFT) . "-01";
$diasNoMes = (int)date('t', strtotime($primeiroDia));
$inicioSemana = (int)date('N', strtotime($primeiroDia));

$mesAnterior = $mes - 1; $anoAnterior = $ano;
if ($mesAnterior < 1) { $mesAnterior = 12; $anoAnterior--; }
$mesSeguinte = $mes + 1; $anoSeguinte = $ano;
if ($mesSeguinte > 12) { $mesSeguinte = 1; $anoSeguinte++; }

$nomesMeses = [
    1 => 'Janeiro', 2 => 'Fevereiro', 3 => 'Março', 4 => 'Abril',
    5 => 'Maio', 6 => 'Junho', 7 => 'Julho', 8 => 'Agosto',
    9 => 'Setembro', 10 => 'Outubro', 11 => 'Novembro', 12 => 'Dezembro'
];

$stmt = $pdo->prepare("
    SELECT *
    FROM eventos
    WHERE MONTH(data_evento) = ?
    AND YEAR(data_evento) = ?
    ORDER BY data_evento ASC
");
$stmt->execute([$mes, $ano]);
$eventosMes = $stmt->fetchAll(PDO::FETCH_ASSOC);

$eventosPorDia = [];
foreach ($eventosMes as $evento) {
    $dia = (int)date('d', strtotime($evento['data_evento']));
    $eventosPorDia[$dia][] = $evento;
}

// Lista de eventos: do PRIMEIRO DIA do mês selecionado em diante (não apenas o mês).
// O calendário continua a mostrar só o mês ($eventosMes); é esta lista que alimenta
// a grelha "Próximos Eventos", que antes ficava vazia sempre que o mês não tinha
// eventos, mesmo havendo-os nos meses seguintes.
$stmtDesde = $pdo->prepare("
    SELECT *
    FROM eventos
    WHERE data_evento >= ?
    ORDER BY data_evento ASC
");
$stmtDesde->execute([$primeiroDia . " 00:00:00"]);
$eventosDesdeMes = $stmtDesde->fetchAll(PDO::FETCH_ASSOC);

$proximoEvento = $pdo->query("
    SELECT *
    FROM eventos
    WHERE data_evento >= NOW()
    ORDER BY data_evento ASC
    LIMIT 1
")->fetch(PDO::FETCH_ASSOC);

// 13/11/2026: data curta do próximo evento («Seg, 7 dez · 20:00»); sem hora nos eventos de dia inteiro e a data
// de fim só quando é diferente (antes aparecia «07/12/2026 20:00 – 07/12/2026 20:00»)
require_once __DIR__ . "/includes/calendario.php";
function eventoDataCurta(array $e): string
{
    $sem = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];
    $mes = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
    $semHora = eventoDiaInteiro($e);
    $f = function (int $t, bool $comDia = true) use ($sem, $mes) {
        return ($comDia ? $sem[(int) date('w', $t)] . ', ' : '') . (int) date('j', $t) . ' ' . $mes[(int) date('n', $t) - 1];
    };
    $ini = strtotime($e['data_evento']);
    $txt = $f($ini) . ($semHora ? '' : ' · ' . date('H:i', $ini));
    $fim = !empty($e['data_fim']) ? strtotime($e['data_fim']) : 0;
    if ($fim && $fim > $ini) {
        if (date('Y-m-d', $fim) === date('Y-m-d', $ini)) {
            if (!$semHora) $txt .= '–' . date('H:i', $fim);
        } else {
            $txt .= ' – ' . $f($fim, false) . ($semHora ? '' : ' · ' . date('H:i', $fim));
        }
    }
    return $txt;
}

// 15/12/2026 (Grândola): o painel da esquerda mostra o evento escolhido no calendário (?evento=ID, ou sem recarregar com
// JS — cada evento do mês tem o seu painel num <template>); sem cartaz, o painel mostra a data em grande e a descrição.
function eventoEstado(array $e): string
{
    $agora = time();
    $ini = strtotime($e['data_evento']);
    $fim = !empty($e['data_fim']) ? strtotime($e['data_fim']) : 0;
    if ($ini > $agora) return 'futuro';
    if ($fim > $agora) return 'decorrer';
    return 'realizado';
}
function painelEvento(?array $e, ?array $proximo): string
{
    if (!$e) {
        return '<article class="evento-feature-insane evento-vidro evento-vidro--sem-img"><div class="evento-vidro__info">'
            . '<span class="evento-feature-badge">' . te('eventos.destaque.etiqueta') . '</span>'
            . '<h2>' . te('eventos.destaque.vazio_titulo') . '</h2><p>' . te('eventos.destaque.vazio_texto') . '</p></div></article>';
    }
    $h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
    $estado = eventoEstado($e);
    $img = !empty($e['imagem']) ? '/assets/img/' . $e['imagem'] : '';
    if ($estado === 'realizado') $etiqueta = 'Evento realizado';
    elseif ($estado === 'decorrer') $etiqueta = 'A decorrer';
    elseif ($proximo && (int) $proximo['id'] === (int) $e['id']) $etiqueta = te('eventos.destaque.etiqueta');
    else $etiqueta = 'Evento selecionado';
    $ini = strtotime($e['data_evento']);
    $sem = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
    $mes = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
    $txt = textoSimples($e['descricao'] ?? '');
    if (mb_strlen($txt) > 230) $txt = rtrim(mb_substr($txt, 0, 230), " ,.;:") . '…';

    $o = '<article class="evento-feature-insane evento-vidro' . ($img === '' ? ' evento-vidro--sem-img' : '') . '" data-evento-id="' . (int) $e['id'] . '"'
       . ($img !== '' ? ' style="--cartaz:url(\'' . $h($img) . '\')"' : '') . '><div class="evento-vidro__info">'
       . '<span class="evento-feature-badge">' . $h($etiqueta) . '</span>';
    if ($img === '') {
        $o .= '<div class="evento-vidro__data" aria-hidden="true"><strong>' . (int) date('j', $ini) . '</strong><span><span class="evento-vidro__mes">'
            . $mes[(int) date('n', $ini) - 1] . ' ' . date('Y', $ini) . '</span>' . $sem[(int) date('w', $ini)] . '</span></div>';
    }
    $o .= '<h2 tabindex="-1">' . $h($e['titulo']) . '</h2><div class="evento-vidro__faixa"><span><i class="bi bi-calendar-event" aria-hidden="true"></i>'
        . $h(eventoDataCurta($e)) . '</span>';
    if ($estado === 'futuro') {
        $o .= '<span class="evento-countdown" data-evento="' . $h($e['data_evento']) . '">' . te('eventos.destaque.a_calcular') . '</span>';
    } else {
        $o .= '<span class="evento-countdown">' . ($estado === 'decorrer' ? 'A decorrer' : 'Já se realizou') . '</span>';
    }
    $o .= '</div>';
    if (!empty($e['local'])) {
        $o .= '<p class="evento-vidro__local"><i class="bi bi-geo-alt" aria-hidden="true"></i><span>' . $h($e['local']) . '</span></p>';
    }
    if ($txt !== '') $o .= '<p class="evento-vidro__texto">' . $h($txt) . '</p>';
    $o .= '<div class="evento-vidro__acoes"><a class="ev-p" href="/evento.php?id=' . (int) $e['id'] . '">'
        . trim(str_replace('→', '', te('eventos.destaque.botao'))) . '</a>';
    if ($estado !== 'realizado') {
        $o .= '<a class="ev-s" href="' . $h(eventoLinkGoogle($e)) . '" target="_blank" rel="noopener">Adicionar ao calendário <i class="bi bi-arrow-right" aria-hidden="true"></i></a>';
    }
    $o .= '</div></div>';
    if ($img !== '') {
        $o .= '<button type="button" class="evento-vidro__cartaz" data-cartaz-abrir data-src="' . $h($img) . '" data-alt="Cartaz: ' . $h($e['titulo'])
            . '" aria-label="Ver o cartaz de «' . $h($e['titulo']) . '» em grande"><img src="' . $h($img) . '" alt="Cartaz: ' . $h($e['titulo'])
            . '" loading="lazy" decoding="async"></button>';
    }
    return $o . '</article>';
}

$eventoSel = $proximoEvento ?: null;
if (!empty($_GET['evento'])) {
    $st = $pdo->prepare("SELECT * FROM eventos WHERE id = ?");
    $st->execute([(int) $_GET['evento']]);
    $eventoSel = $st->fetch(PDO::FETCH_ASSOC) ?: $eventoSel;
}

$heroImagem = !empty($proximoEvento['imagem'])
    ? "/assets/img/" . $proximoEvento['imagem']
    : "/assets/img/freguesia-1.jpg";
?>

<style>
.eventos-page-insane{background:radial-gradient(circle at top left,rgba(36,42,50,.08),transparent 34%),linear-gradient(180deg,#f8fafc 0%,#fff 54%,#f7f4ef 100%);padding-bottom:70px}
.eventos-hero-insane{position:relative;min-height:420px;overflow:hidden;display:flex;align-items:center;color:white;background:linear-gradient(90deg,rgba(17,21,28,.93),rgba(17,21,28,.58)),linear-gradient(0deg,rgba(0,0,0,.38),transparent 58%),url('<?= htmlspecialchars($heroImagem) ?>') center/cover no-repeat}
.eventos-hero-insane:before{content:"";position:absolute;width:620px;height:620px;border-radius:50%;right:-220px;top:-260px;background:rgba(255,255,255,.06)}
.eventos-hero-insane:after{content:"";position:absolute;inset:auto 0 0 0;height:120px;background:linear-gradient(0deg,#f8fafc,transparent)}
.eventos-hero-inner{position:relative;z-index:2;padding:80px 0 125px}
.eventos-kicker{display:inline-flex;align-items:center;gap:9px;background:rgb(var(--ouro-rgb, 240 180 41) / .15);border:1px solid rgb(var(--ouro-rgb, 240 180 41) / .42);color:var(--ouro-claro, #f8d77a);border-radius:999px;padding:10px 16px;font-size:13px;font-weight:900;text-transform:uppercase;letter-spacing:.9px;margin-bottom:18px}
.eventos-hero-insane h1{font-size:clamp(46px,7vw,84px);line-height:.98;margin:0 0 20px;letter-spacing:-2px}
.eventos-hero-insane p{color:#dbeafe;font-size:21px;line-height:1.8;max-width:780px;margin:0}
.eventos-main{position:relative;z-index:5;margin-top:-78px}
.agenda-top-grid-insane{display:grid;grid-template-columns:.92fr 1.08fr;gap:28px;align-items:stretch}
.evento-feature-insane{background:linear-gradient(135deg,#242A30,#11151B);border-radius:34px;padding:34px;color:white;box-shadow:0 24px 70px rgba(0,0,0,.18);overflow:hidden;position:relative;min-height:560px;display:flex;flex-direction:column}
.evento-feature-insane:before{content:"";position:absolute;width:360px;height:360px;border-radius:50%;right:-140px;top:-160px;background:rgba(255,255,255,.06)}
.evento-feature-insane>*{position:relative;z-index:2}
.evento-feature-badge{width:max-content;display:inline-flex;align-items:center;background:var(--ouro, #C8A02E);color:var(--cor-secundaria-texto,#11151B);border-radius:999px;padding:10px 16px;font-weight:900;font-size:13px;text-transform:uppercase;margin-bottom:22px}
.evento-feature-insane h2{font-size:clamp(34px,4vw,52px);line-height:1.08;letter-spacing:-1.4px;margin:0 0 18px}
.evento-feature-insane p{color:#dbeafe;line-height:1.8;font-size:16px;margin:0 0 18px}
.evento-feature-date{display:inline-flex;gap:9px;align-items:center;color:white;font-weight:900;margin:6px 0 18px}
.evento-countdown{background:rgba(255,255,255,.13);border:1px solid rgba(255,255,255,.18);border-radius:18px;padding:16px 18px;color:var(--ouro, #C8A02E);font-weight:900;margin-bottom:18px}
.evento-feature-image{width:100%;height:250px;border-radius:24px;overflow:hidden;background:rgba(255,255,255,.10);margin-top:auto;box-shadow:0 20px 50px rgba(0,0,0,.22)}
.evento-feature-image img{width:100%;height:100%;object-fit:cover;display:block;transition:.45s}
.evento-feature-image:hover img{transform:scale(1.05)}
.evento-feature-noimg{width:100%;height:100%;display:grid;place-items:center;color:var(--ouro, #C8A02E);font-size:64px;font-weight:900}
.evento-feature-btn{margin-top:18px;display:flex;justify-content:center;text-decoration:none;color:white;border:1px solid rgba(255,255,255,.30);background:rgba(255,255,255,.08);border-radius:16px;padding:14px;font-weight:900;transition:.25s}
.evento-feature-btn:hover{transform:translateY(-3px);background:rgba(255,255,255,.14)}
.agenda-month-insane{background:white;border-radius:34px;padding:32px;box-shadow:0 24px 70px rgba(0,0,0,.10);border:1px solid #eef2f7}
.agenda-month-head-insane{display:flex;justify-content:space-between;align-items:center;gap:20px;margin-bottom:26px}
.agenda-month-head-insane a{width:48px;height:48px;border-radius:16px;display:grid;place-items:center;background:#242A30;color:white;text-decoration:none;font-size:26px;font-weight:900;box-shadow:0 14px 32px rgba(36,42,50,.20);transition:.25s}
.agenda-month-head-insane a:hover{transform:translateY(-3px)}
.agenda-month-title{text-align:center}.agenda-month-title strong{display:block;color:#11151B;font-size:26px;margin-bottom:4px}.agenda-month-title small{color:#64748b;font-weight:800}
.agenda-weekdays-insane{display:grid;grid-template-columns:repeat(7,1fr);gap:10px;margin-bottom:12px}.agenda-weekdays-insane span{color:#52606d;font-weight:900;text-align:center;font-size:13px}
.agenda-calendar-insane{display:grid;grid-template-columns:repeat(7,1fr);gap:10px}
.agenda-day-insane{min-height:78px;border-radius:18px;background:#f8fafc;border:1px solid #e5e7eb;display:flex;align-items:center;justify-content:center;position:relative;font-weight:900;color:#11151B;transition:.25s}
.agenda-day-insane.empty{opacity:0;pointer-events:none}.agenda-day-insane.today{border-color:var(--ouro, #C8A02E)}.agenda-day-insane.has-event{background:#242A30;color:white;border-color:#242A30;box-shadow:0 16px 36px rgba(36,42,50,.18)}
.event-dot-insane{position:absolute;bottom:12px;width:8px;height:8px;background:var(--ouro, #C8A02E);border-radius:50%}
.agenda-day-insane:hover{transform:translateY(-4px);z-index:30}
.agenda-tooltip-insane{position:absolute;left:50%;bottom:calc(100% + 14px);transform:translateX(-50%) translateY(8px);width:300px;background:white;color:#11151B;border-radius:22px;box-shadow:0 26px 70px rgba(0,0,0,.22);border:1px solid #eef2f7;padding:16px;opacity:0;pointer-events:none;transition:.25s;z-index:99;text-align:left}
.agenda-tooltip-insane:after{content:"";position:absolute;left:50%;top:100%;transform:translateX(-50%);border:10px solid transparent;border-top-color:white}
/* "Ponte" invisível sobre o vão entre o dia e o pop-up: sem ela, ao mover o rato
   do dia para o pop-up perde-se o :hover e ele desaparece antes de se poder clicar. */
.agenda-tooltip-insane:before{content:"";position:absolute;left:0;right:0;top:100%;height:16px}
/* Visível e CLICÁVEL enquanto o rato estiver no dia OU no próprio pop-up.
   (pointer-events:auto é essencial: com "none" os cliques atravessavam-no.) */
/* 19/11/2026: também com o foco do teclado (:focus-within), não só com o rato (Selo, «Conteúdo» 5.1) */
.agenda-day-insane:hover .agenda-tooltip-insane,
.agenda-day-insane:focus-within .agenda-tooltip-insane,
.agenda-tooltip-insane:hover{opacity:1;transform:translateX(-50%) translateY(0);pointer-events:auto}
/* 13/11/2026: no computador, a janela dos dias das pontas (sábado, domingo e segunda) abre para dentro do calendário;
   centrada no dia, saía do ecrã e ficava cortada */
@media (min-width:761px) and (hover:hover){
  .agenda-calendar-insane>.agenda-day-insane:is(:nth-child(7n),:nth-child(7n+6)) .agenda-tooltip-insane{left:auto;right:-6px;transform:translateY(8px)}
  .agenda-calendar-insane>.agenda-day-insane:nth-child(7n+1) .agenda-tooltip-insane{left:-6px;transform:translateY(8px)}
  .agenda-calendar-insane>.agenda-day-insane:is(:nth-child(7n),:nth-child(7n+6),:nth-child(7n+1)):hover .agenda-tooltip-insane,
  .agenda-calendar-insane>.agenda-day-insane:is(:nth-child(7n),:nth-child(7n+6),:nth-child(7n+1)):focus-within .agenda-tooltip-insane,
  .agenda-calendar-insane>.agenda-day-insane:is(:nth-child(7n),:nth-child(7n+6),:nth-child(7n+1)) .agenda-tooltip-insane:hover{transform:translateY(0)}
  .agenda-calendar-insane>.agenda-day-insane:is(:nth-child(7n),:nth-child(7n+6)) .agenda-tooltip-insane:after{left:auto;right:30px;transform:none}
  .agenda-calendar-insane>.agenda-day-insane:nth-child(7n+1) .agenda-tooltip-insane:after{left:30px;transform:none}
}
.agenda-tooltip-insane .negrito{display:block;margin-bottom:12px;color:#11151B}
.tooltip-event-card{display:block;text-decoration:none;color:inherit;cursor:pointer;border-top:1px solid #eef2f7;padding:12px 8px 10px;margin-top:12px;border-radius:14px;transition:background .18s}
.tooltip-event-card:hover{background:#f8fafc}
.tooltip-event-cta{display:inline-flex;align-items:center;gap:6px;margin-top:10px;font-weight:900;font-size:13px;color:var(--cor-principal,#242A30)}
.tooltip-event-card:hover .tooltip-event-cta{gap:10px}
/* 15/10/2026: no telemóvel/tátil a janela do dia era centrada no dia e, nas colunas das pontas, saía do ecrã cortada.
   Passa a painel fixo em baixo (por cima da barra de navegação), sempre inteiro e com a largura do ecrã. */
@media (max-width:760px), (hover:none){
  .agenda-tooltip-insane{position:fixed;left:12px;right:12px;bottom:calc(92px + env(safe-area-inset-bottom));width:auto!important;max-height:min(60vh,420px);overflow:auto;transform:translateY(12px);border-radius:var(--raio-cartao,20px);box-shadow:0 -6px 30px -10px rgba(15,23,42,.25),0 24px 60px -20px rgba(15,23,42,.45);z-index:1200}
  .agenda-day-insane:hover .agenda-tooltip-insane,.agenda-day-insane:focus-within .agenda-tooltip-insane,.agenda-tooltip-insane:hover{transform:translateY(0)}
  .agenda-tooltip-insane:after,.agenda-tooltip-insane:before{display:none}
  .agenda-day-insane:hover{transform:none} /* um transform no dia prendia o painel fixo ao dia */
}
.tooltip-event-card:first-of-type{border-top:0;padding-top:0;margin-top:0}
.tooltip-event-img{width:100%;height:105px;object-fit:cover;border-radius:16px;display:block;margin-bottom:10px}.tooltip-event-card strong{display:block;color:#242A30;margin-bottom:6px}.tooltip-event-card small{color:#64748b;font-weight:800}.tooltip-event-card p{margin:8px 0 0;color:#52606d;font-size:13px;line-height:1.5;font-weight:600}
.eventos-list-section{margin-top:42px}.eventos-section-head{display:flex;justify-content:space-between;gap:20px;align-items:end;margin-bottom:24px}.eventos-section-head h2{color:#11151B;font-size:clamp(32px,4vw,48px);letter-spacing:-1px;margin:8px 0 0}
.eventos-all-btn{display:inline-flex;align-items:center;gap:8px;text-decoration:none;color:#242A30;border:1px solid #dbeafe;background:white;border-radius:16px;padding:12px 18px;font-weight:900;transition:.25s}.eventos-all-btn:hover{transform:translateY(-3px);background:#eff6ff}
.eventos-grid-insane{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:24px}
.evento-card-insane{background:white;border:1px solid #eef2f7;border-radius:28px;overflow:hidden;box-shadow:0 18px 50px rgba(0,0,0,.08);transition:.3s;position:relative;display:block;text-decoration:none;color:inherit}.evento-card-insane:hover{transform:translateY(-8px);box-shadow:0 30px 75px rgba(0,0,0,.14)}
.evento-card-img{height:210px;position:relative;overflow:hidden;background:linear-gradient(135deg,#242A30,#11151B)}.evento-card-img img{width:100%;height:100%;object-fit:cover;display:block;transition:.45s}.evento-card-insane:hover .evento-card-img img{transform:scale(1.08)}
.evento-card-date{position:absolute;left:16px;top:16px;width:64px;min-height:70px;border-radius:16px;background:white;color:#11151B;display:flex;flex-direction:column;align-items:center;justify-content:center;font-weight:900;box-shadow:0 14px 34px rgba(0,0,0,.18)}.evento-card-date strong{font-size:24px;line-height:1}.evento-card-date span{font-size:12px;color:#242A30}
.evento-card-body{padding:22px}.evento-card-body h3{color:#11151B;font-size:21px;line-height:1.25;margin:0 0 12px}.evento-card-body small{display:block;color:#64748b;font-weight:800;margin-bottom:12px}.evento-card-body p{color:#52606d;line-height:1.7;margin:0 0 16px;font-size:14px}
.evento-badge{display:inline-flex;background:#dcfce7;color:#166534;border-radius:999px;padding:7px 12px;font-size:12px;font-weight:900}.eventos-empty{background:white;border-radius:28px;padding:38px;text-align:center;color:#64748b;font-weight:800;box-shadow:0 18px 45px rgba(0,0,0,.08)}
@media(max-width:1200px){.agenda-top-grid-insane{grid-template-columns:1fr}.eventos-grid-insane{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:760px){.eventos-hero-insane{min-height:340px}.eventos-hero-insane h1{font-size:clamp(28px,8vw,40px);letter-spacing:-1px}.eventos-hero-insane p{font-size:15px;line-height:1.5;margin:0}.eventos-main{margin-top:-52px}.evento-feature-insane,.agenda-month-insane{padding:24px;border-radius:26px}.agenda-calendar-insane,.agenda-weekdays-insane{gap:6px}.agenda-day-insane{min-height:54px;border-radius:14px}.agenda-tooltip-insane{width:245px}.eventos-grid-insane{grid-template-columns:1fr}.eventos-section-head{flex-direction:column;align-items:flex-start}}

/* 13/11/2026 — «Próximo evento» com vidro sobre o cartaz: o próprio cartaz, desfocado, faz de fundo; o cartaz aparece
   inteiro à direita (antes era recortado numa tira) e abre em grande ao carregar */
.evento-vidro{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,40%);gap:26px;align-items:center;padding:30px;min-height:0;isolation:isolate;background:#11151B}
.evento-vidro:before{width:auto;height:auto;border-radius:0;right:auto;top:auto;inset:-60px;z-index:-2!important;background:var(--cartaz) center/cover no-repeat;filter:blur(34px) saturate(1.5)}
.evento-vidro:after{content:"";position:absolute;inset:0;z-index:-1;background:linear-gradient(120deg,rgba(10,12,18,.86) 0%,rgba(10,12,18,.62) 55%,rgba(10,12,18,.38) 100%)}
.evento-vidro.evento-vidro--sem-img{grid-template-columns:minmax(0,1fr);background:linear-gradient(135deg,#242A30,#11151B)}
.evento-vidro.evento-vidro--sem-img:before,.evento-vidro.evento-vidro--sem-img:after{display:none}
.evento-vidro__info{display:grid;gap:16px;align-content:center;min-width:0}
.evento-vidro .evento-feature-badge{margin:0;background:rgba(255,255,255,.14);color:#fff;border:1px solid rgba(255,255,255,.3);-webkit-backdrop-filter:blur(8px);backdrop-filter:blur(8px);font-size:12px;padding:7px 13px}
.evento-vidro h2{font-size:clamp(26px,2.6vw,34px);line-height:1.12;letter-spacing:-.5px;margin:0;text-wrap:balance}
.evento-vidro__faixa{display:flex;flex-wrap:wrap;gap:6px 16px;align-items:center;padding:12px 14px;border-radius:16px;background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.2);-webkit-backdrop-filter:blur(10px);backdrop-filter:blur(10px);font-size:14.5px;font-weight:600;font-variant-numeric:tabular-nums}
.evento-vidro__faixa .bi{margin-right:6px;color:#f6d987}
.evento-vidro .evento-countdown{background:none;border:0;border-radius:0;padding:0;margin:0;color:#f6d987;font-weight:700}
.evento-vidro__local{display:flex;gap:8px;align-items:flex-start;margin:0;color:#e6ebf3;font-size:14.5px;line-height:1.45}
.evento-vidro__local .bi{color:#f6d987}
.evento-vidro__acoes{display:flex;flex-wrap:wrap;align-items:center;gap:22px;margin-top:4px}
.evento-vidro__acoes .ev-p{display:inline-flex;align-items:center;padding:10px 20px;border-radius:999px;background:#fff;color:#11151B;font-weight:700;font-size:15px;text-decoration:none;transition:background-color .25s ease}
.evento-vidro__acoes .ev-p:hover{background:var(--cor-secundaria,#C8A02E)}
/* sublinhado com text-decoration e não com um gradiente de fundo (o AccessMonitor lia o gradiente branco como fundo do
   texto branco), 19/11/2026 */
.evento-vidro__acoes .ev-s{display:inline-flex;align-items:center;gap:8px;padding:6px 0;color:#fff;font-weight:700;font-size:15px;text-decoration:underline;text-decoration-thickness:1.5px;text-underline-offset:7px;transition:text-decoration-color .3s ease}
.evento-vidro__acoes .ev-s:hover{text-decoration-color:transparent}
.evento-vidro__acoes .ev-s .bi{transition:transform .3s ease}.evento-vidro__acoes .ev-s:hover .bi{transform:translateX(4px)}
.evento-vidro__acoes a:focus-visible,.evento-vidro__cartaz:focus-visible{outline:2px solid #fff;outline-offset:3px}
.evento-vidro__cartaz{justify-self:center;display:block;padding:0;border:0;background:none;cursor:zoom-in;border-radius:16px;box-shadow:0 26px 50px -18px rgba(0,0,0,.7);transition:transform .3s ease;max-width:100%}
.evento-vidro__cartaz:hover{transform:translateY(-3px)}
.evento-vidro__cartaz img{display:block;width:auto;max-width:100%;max-height:460px;height:auto;border-radius:16px}
.evento-cartaz-janela{padding:0;border:0;background:transparent;max-width:94vw;max-height:94vh;overflow:visible}
.evento-cartaz-janela::backdrop{background:rgba(8,10,14,.86)}
.evento-cartaz-janela img{display:block;max-width:94vw;max-height:88vh;width:auto;height:auto;border-radius:12px;box-shadow:0 30px 80px rgba(0,0,0,.6);cursor:zoom-out}
.evento-cartaz-janela button{position:absolute;top:-14px;right:-14px;width:40px;height:40px;border-radius:50%;border:0;background:#fff;color:#11151B;font-size:22px;line-height:1;cursor:pointer;box-shadow:0 6px 18px rgba(0,0,0,.35)}
@media(max-width:760px){
  .evento-vidro{grid-template-columns:minmax(0,1fr);padding:22px;gap:20px}
  .evento-vidro__cartaz{order:-1}
  .evento-vidro__cartaz img{max-height:340px}
  .evento-cartaz-janela button{top:8px;right:8px}
}
/* 13/11/2026: ao lado do calendário (computador largo) o cartão estica até à altura do calendário; o cartaz passa para
   cima e cresce até ocupar o espaço que sobrava, com o texto por baixo (antes ficava espaço vazio em cima e em baixo) */
@media (min-width:1201px){
  .evento-vidro{display:flex;flex-direction:column;gap:18px;padding:26px 28px}
  .evento-vidro__info{gap:13px}
  .evento-vidro__cartaz{order:-1;flex:1 1 0;min-height:240px;width:100%;display:flex;justify-content:center;align-items:center;box-shadow:none;border-radius:0}
  .evento-vidro__cartaz img{height:100%;width:auto;max-width:100%;max-height:none;object-fit:contain;box-shadow:0 26px 50px -18px rgba(0,0,0,.7)}
  .evento-vidro__info{align-content:start}
}
@media (prefers-reduced-motion: reduce){.evento-vidro__cartaz,.evento-vidro__acoes .ev-s,.evento-vidro__acoes .ev-s .bi{transition:none}}
/* 15/12/2026 (Grândola): painel do evento escolhido no calendário; sem cartaz, a data em grande e a descrição enchem o cartão */
.evento-vidro__texto{margin:0;color:#d5dde8;font-size:15px;line-height:1.65}
.evento-vidro.evento-vidro--sem-img{display:flex;flex-direction:column;justify-content:flex-start;background:radial-gradient(120% 80% at 100% 0%,color-mix(in srgb,var(--cor-principal) 70%,transparent) 0%,transparent 60%),linear-gradient(160deg,#20262c 0%,#11151B 100%)}
.evento-vidro--sem-img .evento-vidro__info{display:flex;flex-direction:column;gap:16px;flex:1}
.evento-vidro--sem-img .evento-vidro__acoes{margin-top:auto;padding-top:8px}
.evento-vidro__data{display:flex;align-items:center;gap:18px;padding:18px 22px;border-radius:22px;background:#1f262d;background:color-mix(in srgb,var(--cor-principal) 22%,#161b21);border:1px solid rgba(255,255,255,.14);width:max-content;max-width:100%}
.evento-vidro__data strong{font-size:64px;line-height:.9;font-weight:800;color:#f6d987;font-variant-numeric:tabular-nums;letter-spacing:-2px}
.evento-vidro__data span{display:grid;gap:4px;color:#e6ebf3;font-size:15px;line-height:1.2}
.evento-vidro__data .evento-vidro__mes{font-size:19px;font-weight:700;color:#fff;text-transform:capitalize}
.evento-vidro h2:focus{outline:none}
.evento-vidro h2:focus-visible{outline:2px solid #fff;outline-offset:4px;border-radius:6px}
.agenda-day-insane.has-event{cursor:pointer}
.agenda-day-insane.is-selecionado{box-shadow:0 0 0 3px var(--cor-secundaria,#C9A227),0 14px 30px rgba(17,21,27,.25)}
.agenda-day-insane.sem-tooltip .agenda-tooltip-insane{opacity:0!important;pointer-events:none!important}
@media(max-width:760px){.evento-vidro__data strong{font-size:48px}.evento-vidro__data{padding:14px 18px}}
</style>

<div class="eventos-page-insane">

    <section class="eventos-hero-insane">
        <div class="container">
            <div class="eventos-hero-inner">
                <span class="eventos-kicker"><?= te('eventos.hero.kicker') ?></span>
                <h1><?= te('eventos.hero.titulo') ?></h1>
                <p><?= te('eventos.hero.texto') ?></p>
            </div>
        </div>
    </section>

    <section class="container eventos-main">

        <div class="agenda-top-grid-insane">

            <?php /* 13/11/2026: «vidro sobre o cartaz»; 15/12/2026: o evento escolhido no calendário aparece aqui */ ?>
            <?= painelEvento($eventoSel, $proximoEvento ?: null) ?>
            <dialog class="evento-cartaz-janela" id="eventoCartazJanela" aria-label="Cartaz do evento">
                <img src="data:," alt="">
                <button type="button" aria-label="Fechar" data-cartaz-fechar>&times;</button>
            </dialog>
            <?php foreach ($eventosMes as $ev): ?>
                <template id="painel-ev-<?= (int)$ev['id'] ?>"><?= painelEvento($ev, $proximoEvento ?: null) ?></template>
            <?php endforeach; ?>

            <article class="agenda-month-insane" id="agenda">
                <div class="agenda-month-head-insane">
                    <a href="?mes=<?= $mesAnterior ?>&ano=<?= $anoAnterior ?>#agenda">‹</a>
                    <div class="agenda-month-title">
                        <strong><?= $nomesMeses[$mes] ?> <?= $ano ?></strong>
                        <small><?= count($eventosMes) ?> <?= te('eventos.calendario.contagem') ?></small>
                    </div>
                    <a href="?mes=<?= $mesSeguinte ?>&ano=<?= $anoSeguinte ?>#agenda">›</a>
                </div>

                <div class="agenda-weekdays-insane">
                    <span>Seg</span><span>Ter</span><span>Qua</span><span>Qui</span><span>Sex</span><span>Sáb</span><span>Dom</span>
                </div>

                <div class="agenda-calendar-insane">
                    <?php for ($i = 1; $i < $inicioSemana; $i++): ?>
                        <div class="agenda-day-insane empty"></div>
                    <?php endfor; ?>

                    <?php for ($dia = 1; $dia <= $diasNoMes; $dia++): ?>
                        <?php
                        $temEventos = !empty($eventosPorDia[$dia]);
                        $isHoje = date('Y-m-d') === date('Y-m-d', strtotime("$ano-$mes-$dia"));
                        ?>

                        <?php $diaSel = $temEventos && $eventoSel && in_array((int)$eventoSel['id'], array_map(fn($x) => (int)$x['id'], $eventosPorDia[$dia]), true); ?>
                        <div class="agenda-day-insane <?= $temEventos ? 'has-event' : '' ?> <?= $isHoje ? 'today' : '' ?><?= $diaSel ? ' is-selecionado' : '' ?>"<?= $temEventos ? ' data-ev1="' . (int)$eventosPorDia[$dia][0]['id'] . '"' : '' ?>>
                            <strong><?= $dia ?></strong>

                            <?php if ($temEventos): ?>
                                <span class="event-dot-insane"></span>
                                <div class="agenda-tooltip-insane">
                                    <span class="negrito"><?= te('eventos.calendario.dia') ?></span>

                                    <?php foreach ($eventosPorDia[$dia] as $ev): ?>
                                        <a class="tooltip-event-card" href="/evento.php?id=<?= (int)$ev['id'] ?>" data-ev="<?= (int)$ev['id'] ?>">
                                            <?php if (!empty($ev['imagem'])): ?>
                                                <img class="tooltip-event-img" src="/assets/img/<?= htmlspecialchars($ev['imagem']) ?>" alt="<?= htmlspecialchars($ev['titulo'] ?? 'Evento') ?>" style="object-position:<?= (int)($ev['imagem_foco_x'] ?? 50) ?>% <?= (int)($ev['imagem_foco_y'] ?? 50) ?>%">
                                            <?php endif; ?>

                                            <strong><?= htmlspecialchars($ev['titulo'] ?? 'Evento sem título') ?></strong>
                                            <small><?= date(eventoDiaInteiro($ev) ? 'd/m/Y' : 'd/m/Y H:i', strtotime($ev['data_evento'])) ?></small>

                                            <?php if (!empty($ev['descricao'])): ?>
                                                <p><?= htmlspecialchars(mb_substr(textoSimples($ev['descricao']), 0, 90)) ?>...</p>
                                            <?php endif; ?>
                                            <span class="tooltip-event-cta"><?= te('eventos.calendario.ver') ?> <i class="bi bi-arrow-right"></i></span>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endfor; ?>
                </div>
            </article>
        </div>

        <section class="eventos-list-section" id="eventos-lista">
            <div class="eventos-section-head">
                <div>
                    <span class="eventos-kicker"><?= te('eventos.lista.kicker') ?></span>
                    <h2><?= te('eventos.lista.titulo') ?></h2>
                </div>
                <a href="/eventos.php" class="eventos-all-btn"><?= te('eventos.lista.link') ?></a>
            </div>

            <?php if (!empty($eventosDesdeMes)): ?>
                <div class="eventos-grid-insane">
                    <?php foreach ($eventosDesdeMes as $e): ?>
                        <a class="evento-card-insane" href="/evento.php?id=<?= (int)$e['id'] ?>">
                            <div class="evento-card-img">
                                <?php if (!empty($e['imagem'])): ?>
                                    <img src="/assets/img/<?= htmlspecialchars($e['imagem']) ?>" alt="<?= htmlspecialchars($e['titulo']) ?>" style="object-position:<?= (int)($e['imagem_foco_x'] ?? 50) ?>% <?= (int)($e['imagem_foco_y'] ?? 50) ?>%">
                                <?php else: ?>
                                    <div class="evento-feature-noimg"><i class="bi bi-calendar-event-fill"></i></div>
                                <?php endif; ?>

                                <div class="evento-card-date">
                                    <strong><?= date('d', strtotime($e['data_evento'])) ?></strong>
                                    <span><?= strtoupper(mb_substr($nomesMeses[(int)date('m', strtotime($e['data_evento']))], 0, 3)) ?></span>
                                </div>
                            </div>

                            <div class="evento-card-body">
                                <h3><?= htmlspecialchars($e['titulo']) ?></h3>
                                <small><i class="bi bi-calendar-event-fill"></i> <?= date(eventoDiaInteiro($e) ? 'd/m/Y' : 'd/m/Y H:i', strtotime($e['data_evento'])) ?></small>
                                <p><?= htmlspecialchars(mb_substr(textoSimples($e['descricao'] ?? ''), 0, 130)) ?><?= mb_strlen(strip_tags($e['descricao'] ?? '')) > 130 ? '...' : '' ?></p>
                                <span class="evento-badge"><?= !empty($e['categoria']) ? htmlspecialchars($e['categoria']) : 'Evento' ?></span>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="eventos-empty"><?= te('eventos.lista.vazio') ?></div>
            <?php endif; ?>
        </section>
    </section>
</div>

<script>
// Contagem decrescente de todos os painéis (também dos que entram depois de escolher um evento no calendário)
function eventosAtualizarContagens(raiz) {
    (raiz || document).querySelectorAll(".evento-countdown[data-evento]").forEach(function (el) {
        const distancia = new Date(el.dataset.evento.replace(" ", "T")).getTime() - Date.now();
        if (distancia <= 0) { el.textContent = "O evento já começou"; return; }
        const dias = Math.floor(distancia / 86400000), horas = Math.floor((distancia / 3600000) % 24), minutos = Math.floor((distancia / 60000) % 60);
        el.textContent = "Faltam " + dias + (dias === 1 ? " dia, " : " dias, ") + horas + "h " + minutos + "min";
    });
}
document.addEventListener("DOMContentLoaded", function () {
    eventosAtualizarContagens();
    setInterval(eventosAtualizarContagens, 60000);
});

// 13/11/2026: o cartaz abre em grande (fecha com Esc, no ×, ou ao clicar); 15/12/2026: delegado, serve qualquer painel
document.addEventListener("DOMContentLoaded", function () {
    const janela = document.getElementById("eventoCartazJanela");
    if (!janela || typeof janela.showModal !== "function") return;
    const img = janela.querySelector("img");
    document.addEventListener("click", function (e) {
        const b = e.target.closest("[data-cartaz-abrir]");
        if (!b) return;
        img.src = b.dataset.src; img.alt = b.dataset.alt || "";
        janela.showModal();
    });
    janela.addEventListener("click", function () { janela.close(); });
});

// 15/12/2026: clique (botão esquerdo) num evento do calendário → aparece no painel da esquerda, sem sair da página.
// Ctrl/Cmd/Shift-clique e o botão do meio continuam a abrir a página do evento.
document.addEventListener("DOMContentLoaded", function () {
    const grade = document.querySelector(".agenda-calendar-insane");
    if (!grade) return;
    const reduzir = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    function mostrar(id, doTeclado, dia) {
        const t = document.getElementById("painel-ev-" + id);
        const atual = document.querySelector(".evento-feature-insane");
        if (!t || !atual) return false;
        const novo = t.content.firstElementChild.cloneNode(true);
        atual.replaceWith(novo);
        eventosAtualizarContagens(novo);
        grade.querySelectorAll(".is-selecionado").forEach(function (d) { d.classList.remove("is-selecionado"); });
        if (dia) { dia.classList.add("is-selecionado", "sem-tooltip"); dia.addEventListener("mouseleave", function () { dia.classList.remove("sem-tooltip"); }, { once: true }); }
        const u = new URL(location.href);
        u.searchParams.set("evento", id); u.hash = "";
        history.replaceState(null, "", u);
        // desce/sobe até ao painel, descontando o cabeçalho fixo (que de outro modo o tapa nos telemóveis)
        const cab = document.querySelector(".site-header");
        const topoLivre = cab ? Math.max(0, cab.getBoundingClientRect().bottom) + 12 : 12;
        const r = novo.getBoundingClientRect();
        if (r.top < topoLivre || r.top > window.innerHeight * 0.6) {
            window.scrollTo({ top: window.scrollY + r.top - topoLivre, behavior: reduzir ? "auto" : "smooth" });
        }
        if (doTeclado) novo.querySelector("h2").focus({ preventScroll: true });
        return true;
    }
    grade.addEventListener("click", function (e) {
        if (e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
        const dia = e.target.closest(".agenda-day-insane.has-event");
        const cartao = e.target.closest(".tooltip-event-card");
        if (cartao) {
            if (mostrar(cartao.dataset.ev, e.detail === 0, dia)) { e.preventDefault(); cartao.blur(); }
        } else if (dia) {
            mostrar(dia.dataset.ev1, false, dia);
        }
    });
});
</script>

<?php require_once "includes/footer.php"; ?>
