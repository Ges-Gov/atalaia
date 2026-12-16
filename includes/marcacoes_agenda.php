<?php
/**
 * Agenda das marcações de atendimento (16/12/2026) — CORE.
 *
 * Antes as horas (09h00–16h00) e os assuntos estavam fixos no marcacoes.php, iguais em todas as Juntas, e o
 * formulário aceitava sábados, domingos e feriados. Agora:
 *   - os dias e as horas vêm do «Horário de atendimento» que a Junta publica (backoffice › Contactos;
 *     configuracoes_site.horario, lido por horarioJunta() em includes/hoje.php), de meia em meia hora até
 *     meia hora antes de fechar. Sem horário que o site perceba, ficam as horas antigas, de segunda a sexta;
 *   - os feriados nacionais ficam fechados;
 *   - os assuntos são uma lista que a Junta muda em Junta Virtual › Marcações e requisições
 *     (textos_site, chave marcacoes.assuntos_lista, um por linha; vazio = a lista original).
 * As requisições de espaços e equipamento não seguem estas regras (podem ser ao fim de semana).
 */
require_once __DIR__ . '/hoje.php';

const MARCACOES_INTERVALO = 30;   // minutos entre duas horas de atendimento
const MARCACOES_ASSUNTOS_CHAVE = 'marcacoes.assuntos_lista';
const MARCACOES_ASSUNTOS_ORIGINAIS = ['Recursos Humanos', 'Urbanismo e Habitação', 'Comunicação e Informação', 'Bem-estar Animal',
    'Proteção Civil', 'Educação', 'Saúde', 'Turismo', 'Desporto', 'Outros Assuntos'];

/** ['dias' => [1..7], 'intervalos' => [[ini, fim] em minutos], 'publicado' => o horário da Junta foi reconhecido?] */
function marcacoesHorario(): array
{
    static $h = null;
    if ($h === null) {
        $lido = horarioJunta();
        $h = $lido ? $lido + ['publicado' => true]
                   : ['dias' => [1, 2, 3, 4, 5], 'intervalos' => [[540, 720], [840, 990]], 'publicado' => false];
        // vários horários no mesmo texto (duas secretarias, dois serviços): junta os períodos que se sobrepõem
        $juntos = [];
        foreach ($h['intervalos'] as [$a, $b]) {
            $u = count($juntos) - 1;
            if ($u >= 0 && $a <= $juntos[$u][1]) $juntos[$u][1] = max($juntos[$u][1], $b); else $juntos[] = [$a, $b];
        }
        $h['intervalos'] = $juntos;
    }
    return $h;
}

/** Horas que se podem escolher: ['09:00', '09:30', …] */
function marcacoesHoras(): array
{
    $horas = [];
    foreach (marcacoesHorario()['intervalos'] as [$a, $b]) {
        for ($t = $a; $t + MARCACOES_INTERVALO <= $b; $t += MARCACOES_INTERVALO) $horas[] = sprintf('%02d:%02d', intdiv($t, 60), $t % 60);
    }
    return array_values(array_unique($horas));
}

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

/** «de segunda a sexta-feira» / «de segunda-feira a sábado» / «todos os dias» / «à segunda, à quarta…» */
function marcacoesDiasTexto(?array $dias = null): string
{
    $dias = $dias ?? marcacoesHorario()['dias'];
    sort($dias);
    if ($dias === [1, 2, 3, 4, 5, 6, 7]) return 'todos os dias';
    if ($dias === [1, 2, 3, 4, 5]) return 'de segunda a sexta-feira';
    if ($dias === [1, 2, 3, 4, 5, 6]) return 'de segunda-feira a sábado';
    $nomes = [1 => 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado', 'domingo'];
    $l = array_map(fn($d) => $nomes[$d], $dias);
    return count($l) > 1 ? implode(', ', array_slice($l, 0, -1)) . ' e ' . end($l) : (string)($l[0] ?? '');
}

/** «das 9h00 às 12h30 e das 13h30 às 17h00» */
function marcacoesHorasTexto(): string
{
    $h = fn(int $m): string => sprintf('%dh%02d', intdiv($m, 60), $m % 60);
    $partes = array_map(fn($i) => 'das ' . $h($i[0]) . ' às ' . $h($i[1]), marcacoesHorario()['intervalos']);
    return count($partes) > 1 ? implode(', ', array_slice($partes, 0, -1)) . ' e ' . end($partes) : (string)($partes[0] ?? '');
}

/** '' se a Junta atende nesse dia; senão a frase que diz o que fazer. $data = 'AAAA-MM-DD'. */
function marcacoesDiaFechado(string $data): string
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $data);
    if (!$d) return 'Escolha o dia no calendário.';
    $feriados = feriadosNacionais((int)$d->format('Y'));
    if (isset($feriados[$data])) return 'O dia ' . $d->format('d/m') . ' é feriado (' . $feriados[$data] . '). Escolha outro dia.';
    if (!in_array((int)$d->format('N'), marcacoesHorario()['dias'], true)) {
        $nomes = [1 => 'à segunda-feira', 'à terça-feira', 'à quarta-feira', 'à quinta-feira', 'à sexta-feira', 'ao sábado', 'ao domingo'];
        return 'A Junta não tem atendimento ' . $nomes[(int)$d->format('N')] . '. Escolha um dia ' . marcacoesDiasTexto() . '.';
    }
    return '';
}

/** Assuntos do atendimento: os que a Junta escreveu no backoffice, ou a lista original. */
function marcacoesAssuntos(): array
{
    global $pdo;
    static $lista = null;
    if ($lista === null) {
        $texto = '';
        try {
            $st = $pdo->prepare("SELECT valor FROM textos_site WHERE chave = ?");
            $st->execute([MARCACOES_ASSUNTOS_CHAVE]);
            $texto = (string)$st->fetchColumn();
        } catch (Throwable $e) { /* sem a tabela: lista original */ }
        $lista = marcacoesAssuntosDoTexto($texto) ?: MARCACOES_ASSUNTOS_ORIGINAIS;
    }
    return $lista;
}

/** Texto (um por linha) → lista limpa: sem linhas vazias nem repetidas, no máximo 40 de 100 carateres. */
function marcacoesAssuntosDoTexto(string $texto): array
{
    $lista = [];
    foreach (preg_split('/\R/u', $texto) as $linha) {
        $linha = mb_substr(trim(preg_replace('/\s+/u', ' ', $linha)), 0, 100);
        if ($linha !== '' && !in_array(mb_strtolower($linha), array_map('mb_strtolower', $lista), true)) $lista[] = $linha;
    }
    return array_slice($lista, 0, 40);
}

/** Dados para o JavaScript do formulário: dias abertos, feriados deste ano e do próximo, hoje e a hora atual. */
function marcacoesDadosJs(): array
{
    $agora = new DateTimeImmutable('now', new DateTimeZone('Europe/Lisbon'));
    $ano = (int)$agora->format('Y');
    return [
        'dias' => marcacoesHorario()['dias'],
        'diasTexto' => marcacoesDiasTexto(),
        'feriados' => feriadosNacionais($ano) + feriadosNacionais($ano + 1),
        'hoje' => $agora->format('Y-m-d'),
        'agora' => $agora->format('H:i'),
    ];
}
