<?php
/*
 * Tipos de documento da Freguesia e da Assembleia (Sistema › Tabelas, 16/12/2026). CORE.
 *
 * Até aqui as listas de tipos (Atas, Editais, Convocatórias…) estavam escritas no código, iguais para todas as Juntas.
 * Agora vivem na tabela documentos_tipos (migração 099), uma linha por tipo e por área ('freguesia' ou 'assembleia'),
 * e cada Junta gere-as em admin/tabelas.php: acrescentar, mudar o nome, ordenar, ocultar e apagar.
 * Os documentos continuam a guardar o nome do tipo na coluna `categoria` (texto); mudar o nome de um tipo muda-o
 * também nos documentos. A ordem da tabela é a ordem dos grupos nas páginas públicas.
 */

/** Nomes dos tipos de uma área, pela ordem definida. $soAtivos = só os que não estão ocultos. [] se a tabela não existir. */
function tiposDocumento(PDO $pdo, string $area, bool $soAtivos = true): array
{
    static $cache = [];
    $chave = $area . ($soAtivos ? ':1' : ':0');
    if (!isset($cache[$chave])) {
        try {
            $st = $pdo->prepare("SELECT nome FROM documentos_tipos WHERE area = ?" . ($soAtivos ? " AND ativo = 1" : "") . " ORDER BY ordem ASC, nome ASC");
            $st->execute([$area]);
            $cache[$chave] = $st->fetchAll(PDO::FETCH_COLUMN);
        } catch (Throwable $e) {
            $cache[$chave] = [];
        }
    }
    return $cache[$chave];
}

/** Posição de cada tipo (chave em minúsculas), para ordenar grupos e listas pela ordem da Junta. */
function tiposDocumentoPosicoes(PDO $pdo, string $area): array
{
    $pos = [];
    foreach (tiposDocumento($pdo, $area, false) as $i => $nome) {
        $pos[mb_strtolower(trim($nome))] = $i;
    }
    return $pos;
}

/** Ordena uma lista de nomes de tipo pela ordem da Junta; os que não estão na tabela vão para o fim, por ordem alfabética. */
function ordenarNomesPorTipo(PDO $pdo, string $area, array $nomes): array
{
    $pos = tiposDocumentoPosicoes($pdo, $area);
    usort($nomes, function ($a, $b) use ($pos) {
        $pa = $pos[mb_strtolower(trim((string)$a))] ?? PHP_INT_MAX;
        $pb = $pos[mb_strtolower(trim((string)$b))] ?? PHP_INT_MAX;
        return $pa <=> $pb ?: strnatcasecmp((string)$a, (string)$b);
    });
    return $nomes;
}

/** Ordena os grupos [tipo => documentos] pela ordem da Junta (substitui o ksort alfabético das páginas públicas). */
function ordenarGruposPorTipo(PDO $pdo, string $area, array $grupos): array
{
    $saida = [];
    foreach (ordenarNomesPorTipo($pdo, $area, array_keys($grupos)) as $nome) {
        $saida[$nome] = $grupos[$nome];
    }
    return $saida;
}
