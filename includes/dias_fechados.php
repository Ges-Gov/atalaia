<?php
/**
 * Dias em que a Junta não atende (29/12/2026) — CORE.
 *
 * Antes só as marcações online conheciam os feriados: na página inicial e nos Contactos o indicador dizia «Aberto agora» no
 * Natal e no Ano Novo. Agora há uma só lista, usada pelo indicador, pelas marcações, pelos Contactos e pelo assistente:
 *   - os feriados nacionais, calculados para qualquer ano;
 *   - os dias que a Junta indica no backoffice (Contactos › Dias em que a Junta está fechada): feriado municipal, tolerância de
 *     ponto, férias. Guardados em textos_site, chave atendimento.dias_fechados, em JSON:
 *     [{"de":"2027-06-13","ate":"2027-06-13","motivo":"Feriado municipal","anual":true}, …]
 *     anual: false = só desta vez; true = todos os anos na mesma data; "pascoa" = todos os anos à mesma distância da Páscoa
 *     (segunda-feira de Páscoa, Quinta-feira da Ascensão, Carnaval).
 *   O feriado municipal de cada freguesia veio na migração 103 (*_seed, uma por site); a Junta pode mudá-lo ou apagá-lo.
 */

const DIAS_FECHADOS_CHAVE = 'atendimento.dias_fechados';
const DIAS_FECHADOS_MAXIMO = 60;   // linhas
const DIAS_FECHADOS_PERIODO = 62;  // dias seguidos numa linha

/** Domingo de Páscoa (algoritmo de Meeus/Jones/Butcher; não precisa da extensão calendar do PHP). */
function marcacoesPascoa(int $ano): DateTimeImmutable
{
    $a = $ano % 19; $b = intdiv($ano, 100); $c = $ano % 100; $d = intdiv($b, 4); $e = $b % 4;
    $f = intdiv($b + 8, 25); $g = intdiv($b - $f + 1, 3); $h = (19 * $a + $b - $d - $g + 15) % 30;
    $i = intdiv($c, 4); $k = $c % 4; $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7; $m = intdiv($a + 11 * $h + 22 * $l, 451);
    $mes = intdiv($h + $l - 7 * $m + 114, 31); $dia = (($h + $l - 7 * $m + 114) % 31) + 1;
    return new DateTimeImmutable(sprintf('%04d-%02d-%02d', $ano, $mes, $dia));
}

/** Feriados nacionais obrigatórios (Código do Trabalho, art. 234.º): ['2026-12-25' => 'Natal', …] */
function feriadosNacionais(int $ano): array
{
    $p = marcacoesPascoa($ano);
    $f = [
        "$ano-01-01" => 'Ano Novo', "$ano-04-25" => 'Dia da Liberdade', "$ano-05-01" => 'Dia do Trabalhador',
        "$ano-06-10" => 'Dia de Portugal', "$ano-08-15" => 'Assunção de Nossa Senhora', "$ano-10-05" => 'Implantação da República',
        "$ano-11-01" => 'Dia de Todos os Santos', "$ano-12-01" => 'Restauração da Independência',
        "$ano-12-08" => 'Imaculada Conceição', "$ano-12-25" => 'Natal',
        $p->modify('-2 days')->format('Y-m-d') => 'Sexta-feira Santa',
        $p->format('Y-m-d') => 'Páscoa',
        $p->modify('+60 days')->format('Y-m-d') => 'Corpo de Deus',
    ];
    ksort($f);
    return $f;
}

/** 'AAAA-MM-DD' que existe mesmo no calendário, ou null */
function dataValida(string $v): ?DateTimeImmutable
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v);
    return $d && $d->format('Y-m-d') === $v ? $d : null;
}

/** As linhas que a Junta escreveu no backoffice. */
function diasFechadosDaJunta(): array
{
    global $pdo;
    static $linhas = null;
    if ($linhas !== null) return $linhas;
    $linhas = [];
    try {
        $st = $pdo->prepare("SELECT valor FROM textos_site WHERE chave = ?");
        $st->execute([DIAS_FECHADOS_CHAVE]);
        foreach ((array)json_decode((string)$st->fetchColumn(), true) as $l) {
            if (is_array($l) && dataValida((string)($l['de'] ?? '')) && dataValida((string)($l['ate'] ?? ''))) {
                $linhas[] = ['de' => $l['de'], 'ate' => $l['ate'], 'motivo' => (string)($l['motivo'] ?? ''), 'anual' => ($l['anual'] ?? false) === 'pascoa' ? 'pascoa' : !empty($l['anual'])];
            }
        }
    } catch (Throwable $e) { /* sem a tabela: só os feriados nacionais */ }
    return $linhas;
}

/** Campos do backoffice → [linhas certas, erros]. Linhas todas vazias são ignoradas. */
function diasFechadosDoFormulario(array $de, array $ate, array $motivo, array $repete): array
{
    $linhas = []; $erros = [];
    foreach (array_keys($de) as $i) {
        $a = trim((string)$de[$i]); $b = trim((string)($ate[$i] ?? ''));
        $m = trim(preg_replace('/\s+/u', ' ', (string)($motivo[$i] ?? '')));
        if ($a === '' && $b === '' && $m === '') continue;
        $da = dataValida($a); $db = $b === '' ? $da : dataValida($b);
        $nome = $m !== '' ? "«{$m}»" : 'Uma das linhas';
        if (mb_strlen($m) > 60) { $erros[] = '«' . mb_substr($m, 0, 30) . '…»: encurte o motivo para 60 letras, no máximo.'; continue; }
        if (!$da) { $erros[] = "$nome: indique o primeiro dia."; continue; }
        if (!$db || $db < $da) { $erros[] = "$nome: o último dia tem de ser igual ou depois do primeiro."; continue; }
        if ($da->diff($db)->days >= DIAS_FECHADOS_PERIODO) { $erros[] = "$nome: o período não pode passar de dois meses. Confirme as datas."; continue; }
        $linhas[] = ['de' => $a, 'ate' => $db->format('Y-m-d'), 'motivo' => $m, 'anual' => ['data' => true, 'pascoa' => 'pascoa'][(string)($repete[$i] ?? '')] ?? false];
    }
    if (count($linhas) > DIAS_FECHADOS_MAXIMO) $erros[] = 'São linhas a mais (o máximo é ' . DIAS_FECHADOS_MAXIMO . '). Apague as que já passaram.';
    usort($linhas, fn($x, $y) => strcmp($x['de'], $y['de']));
    return [$linhas, $erros];
}

/** Todos os dias fechados de um ano: ['2027-01-01' => ['motivo' => 'Ano Novo', 'feriado' => true], …] */
function diasFechadosDoAno(int $ano): array
{
    static $cache = [];
    if (isset($cache[$ano])) return $cache[$ano];
    $dias = [];
    foreach (diasFechadosDaJunta() as $l) {
        $de = new DateTimeImmutable($l['de']);
        $n = $de->diff(new DateTimeImmutable($l['ate']))->days;
        // «todos os anos»: a partir do ano escrito; o ano anterior conta por causa dos períodos que passam o fim do ano
        $distancia = (int)marcacoesPascoa((int)$de->format('Y'))->diff($de)->format('%r%a');
        $inicios = [$de];
        if ($l['anual']) {
            $inicios = [];
            foreach ([$ano - 1, $ano] as $a) {
                if ($a < (int)$de->format('Y')) continue;
                if ($l['anual'] === 'pascoa') $inicios[] = marcacoesPascoa($a)->modify(sprintf('%+d days', $distancia));
                elseif (checkdate((int)$de->format('n'), (int)$de->format('j'), $a)) $inicios[] = $de->setDate($a, (int)$de->format('n'), (int)$de->format('j'));
            }
        }
        foreach ($inicios as $ini) {
            for ($i = 0; $i <= $n; $i++) {
                $d = $ini->modify("+$i days");
                if ((int)$d->format('Y') === $ano) $dias[$d->format('Y-m-d')] = ['motivo' => $l['motivo'], 'feriado' => mb_stripos($l['motivo'], 'feriado') !== false];
            }
        }
    }
    foreach (feriadosNacionais($ano) as $d => $m) $dias[$d] = ['motivo' => $m, 'feriado' => true];   // o nome do feriado ganha
    ksort($dias);
    return $cache[$ano] = $dias;
}

/** Fechado nesse dia? ['motivo' => 'Ano Novo', 'feriado' => true] ou null */
function diaFechado(DateTimeInterface $d): ?array
{
    return diasFechadosDoAno((int)$d->format('Y'))[$d->format('Y-m-d')] ?? null;
}

/** Os dias fechados de hoje até daqui a $n dias, no formato de diasFechadosDoAno() */
function diasFechadosProximos(int $n, ?DateTimeInterface $agora = null): array
{
    $hoje = $agora ?? new DateTimeImmutable('now', new DateTimeZone('Europe/Lisbon'));
    $fim = DateTimeImmutable::createFromInterface($hoje)->modify("+$n days");
    [$a, $b] = [$hoje->format('Y-m-d'), $fim->format('Y-m-d')];
    $dias = [];
    for ($ano = (int)$hoje->format('Y'); $ano <= (int)$fim->format('Y'); $ano++) $dias += diasFechadosDoAno($ano);
    return array_filter($dias, fn($d) => $d >= $a && $d <= $b, ARRAY_FILTER_USE_KEY);
}

/** «sexta-feira, 1 de janeiro (Ano Novo); de 4 a 8 de janeiro (Férias)» — dias seguidos com o mesmo motivo juntam-se */
function diasFechadosTexto(array $dias): string
{
    $meses = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
    $semana = [1 => 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado', 'domingo'];
    $grupos = [];
    foreach ($dias as $d => $f) {
        $u = count($grupos) - 1; $t = new DateTimeImmutable($d);
        // até 3 dias de intervalo: um fim de semana no meio das férias não parte o período
        if ($u >= 0 && $f['motivo'] === $grupos[$u]['motivo'] && $grupos[$u]['fim']->diff($t)->days <= 3) $grupos[$u]['fim'] = $t;
        else $grupos[] = ['ini' => $t, 'fim' => $t, 'motivo' => $f['motivo']];
    }
    return implode('; ', array_map(function ($g) use ($meses, $semana) {
        $dia = fn($t, $mes = true) => (int)$t->format('j') . ($mes ? ' de ' . $meses[(int)$t->format('n')] : '');
        $txt = $g['ini'] == $g['fim'] ? $semana[(int)$g['ini']->format('N')] . ', ' . $dia($g['ini'])
            : 'de ' . $dia($g['ini'], $g['ini']->format('n') !== $g['fim']->format('n')) . ' a ' . $dia($g['fim']);
        return $txt . ($g['motivo'] !== '' ? ' (' . $g['motivo'] . ')' : '');
    }, $grupos));
}
