<?php
/**
 * Privacidade do assistente do site (29/12/2026, CORE): tapa os dados pessoais que o visitante escreve antes de a
 * pergunta seguir para a Google, e repõe-nos na resposta.
 *
 * - Com ANON_CHAVE em includes/ia_config.php usa o anonimizador da GesGov, no mesmo servidor (127.0.0.1:8765). Se ele não
 *   responder, a pergunta NÃO segue (chatTapar() devolve null).
 * - Sem ANON_CHAVE (a Atalaia, noutro servidor) usa chatTaparLocal(): números, contactos, moradas e o que tem forma de nome.
 *   Apanha menos nomes do que o serviço.
 *
 * O que já está publicado no site (o nome do Presidente, o telefone da Junta, um café) fica à vista: é público e sem isso
 * o assistente não sabia responder.
 */

/** Só letras e algarismos, sem acentos, com um espaço entre palavras e nas pontas. */
function chatNormalizar(string $texto): string
{
    $t = strtr(mb_strtolower($texto, 'UTF-8'), [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'í' => 'i', 'ì' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n',
    ]);
    return ' ' . trim((string)preg_replace('/[^a-z0-9]+/', ' ', $t)) . ' ';
}

/** Os bocados da pergunta (2 a 8 palavras, ou uma com @) que estão, iguais, no que o site já publica. */
function chatPublicos(string $pergunta, string $contexto): array
{
    $publicado = chatNormalizar($contexto);
    $palavras = preg_split('/\s+/u', trim($pergunta), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $res = [];
    for ($i = 0, $n = count($palavras); $i < $n; $i++) {
        for ($k = min(8, $n - $i); $k >= 1; $k--) {
            $bocado = trim(implode(' ', array_slice($palavras, $i, $k)), " \t.,;:!?()«»\"'");
            $forma = chatNormalizar($bocado);
            if ($k === 1 && strpos($bocado, '@') === false && !preg_match('/^\+?\d{9,}$/', $bocado)) continue;
            if (strlen(trim($forma)) >= 5 && strpos($publicado, $forma) !== false) {
                $res[$bocado] = true;
            }
        }
    }
    return array_map('strval', array_keys($res));
}

/** Um pedido ao anonimizador; null se falhar. */
function chatPedirAnonimizador(string $rota, array $corpo): ?array
{
    $c = curl_init((defined('ANON_URL') ? ANON_URL : 'http://127.0.0.1:8765') . $rota);
    curl_setopt_array($c, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($corpo, JSON_INVALID_UTF8_SUBSTITUTE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Anon-Chave: ' . ANON_CHAVE],
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_PROXY => '',
    ]);
    $r = curl_exec($c);
    $codigo = curl_getinfo($c, CURLINFO_HTTP_CODE);
    curl_close($c);
    $dados = $codigo === 200 ? json_decode((string)$r, true) : null;
    if (!is_array($dados)) {
        error_log('chat_ia: anonimizador falhou em ' . $rota . ' (HTTP ' . $codigo . ')');   // nunca o texto
        return null;
    }
    return $dados;
}

/**
 * A pergunta pronta a enviar e a função que repõe os dados na resposta; null = não enviar.
 *
 * @return array{texto: string, repor: callable(string): string}|null
 */
function chatTapar(string $pergunta, string $contexto): ?array
{
    // os browsers mandam sempre UTF-8; noutra codificação as expressões com acentos falhavam e a pergunta seguia destapada
    if (!mb_check_encoding($pergunta, 'UTF-8')) {
        $pergunta = mb_convert_encoding($pergunta, 'UTF-8', 'Windows-1252');
    }
    $publicos = chatPublicos($pergunta, $contexto);
    if (!defined('ANON_CHAVE') || ANON_CHAVE === '') {
        return chatTaparLocal($pergunta, $publicos);
    }
    // limiar «baixa»: ninguém revê, por isso tapa-se também o que é duvidoso (volta igual na resposta)
    $r = chatPedirAnonimizador('/anonimizar', ['texto' => $pergunta, 'opcoes' => ['limiar' => 'baixa', 'manter' => $publicos]]);
    if (!is_string($r['texto'] ?? null) || !is_string($r['sessao'] ?? null)) {
        return null;
    }
    $sessao = $r['sessao'];
    return ['texto' => $r['texto'], 'repor' => static function (string $resposta) use ($sessao): string {
        $v = strpos($resposta, '_') !== false ? chatPedirAnonimizador('/reidentificar', ['sessao' => $sessao, 'texto' => $resposta]) : null;
        chatPedirAnonimizador('/terminar', ['sessao' => $sessao]);
        return is_string($v['texto'] ?? null) ? $v['texto'] : $resposta;
    }];
}

/** Sem o serviço: por formatos e pela forma dos nomes. Na dúvida tapa; se uma expressão falhar, null (não enviar). */
function chatTaparLocal(string $pergunta, array $publicos): ?array
{
    $publicas = array_map('chatNormalizar', $publicos);
    $tabela = [];
    $marca = static function (string $dado, string $tipo) use (&$tabela, $publicas): string {
        if (in_array(chatNormalizar($dado), $publicas, true)) return $dado;
        foreach ($tabela as $m => $d) if ($d === $dado) return $m;
        $n = count(array_filter(array_keys($tabela), static fn($m) => strpos($m, '[' . $tipo . '_') === 0)) + 1;
        $tabela["[{$tipo}_{$n}]"] = $dado;
        return "[{$tipo}_{$n}]";
    };
    // uma palavra de nome: «Quaresma», «d'Orey», «SILVA» (mas não «MB» nem «WAY»)
    $L = '(?:\p{Lu}[\p{L}\'’-]*\p{Ll}[\p{L}\'’-]*|\p{Lu}{4,})';
    $MES = '(?:janeiro|fevereiro|março|abril|maio|junho|julho|agosto|setembro|outubro|novembro|dezembro)';
    $regras = [
        ['/[\w.+-]+@[\w-]+(?:\.[\w-]+)+/u', 'EMAIL'],
        ['/\bPT\s?50(?:[\s.]?\d){21}\b/iu', 'IBAN'],
        ['/\b(?:rua|r\.|avenida|av\.?|travessa|largo|praceta|praça|estrada|beco|urbanização|bairro|quinta|monte)\s[^\n,.;?!]{2,60}?,?\s*(?:n\.?\s?[º°o]\s?)?\d{1,4}\b(?:\s?[A-Z]\b)?(?:,?\s*\d{4}-\d{3})?/iu', 'MORADA'],
        ['/\b\d{4}-\d{3}\b/u', 'CODIGO_POSTAL'],
        ['/\b\d{1,2}[\/.-]\d{1,2}[\/.-](?:19\d{2}|200\d|201\d)\b/u', 'DATA_NASCIMENTO'],
        ["/\\b\\d{1,2}º?\\s(?:de\\s)?$MES\\s(?:de\\s)?(?:19\\d{2}|200\\d|201\\d)\\b/iu", 'DATA_NASCIMENTO'],
        ['/\b(?:\d{2}[- ]?[A-Z]{2}[- ]?\d{2}|[A-Z]{2}[- ]\d{2}[- ][A-Z]{2}|\d{2}-\d{2}-[A-Z]{2}|[A-Z]{2}-\d{2}-\d{2})\b/u', 'MATRICULA'],
        ['/(?<![\w,.])\+?\d(?:[\s.\-]?\d){5,20}(?![\d])(?:\s?[A-Z]{2}\d\b)?/u', 'NUMERO'],
        // o nome escrito em minúsculas a seguir a «chamo-me»
        ['/(?<=chamo-me |chamo me |nome é |nome e )[\p{L}\'’-]{3,}(?:\s(?!(?:e|que|para|com|preciso|quero|tenho|moro|vivo|sou|do|da|de)\s)[\p{L}\'’-]{3,}){0,4}/iu', 'PESSOA'],
        ['/(?<=joaquim |jose |josé |maria |manuel |antonio |antónio |ana |joao |joão |carlos |rui |pedro |paulo |luis |luís |francisco )(?!(?:e|que|para|com|do|da|de|no|na|em|tem|vai|foi|não|nao)\b)[\p{L}]{4,}/u', 'PESSOA'],
        // depois de «chamo-me», «o Sr.», «a minha vizinha»…
        ['/(?<=chamo-me |nome é |nome e |sou o |sou a |Sr\. |Sra\. |Dr\. |Dra\. |senhor |senhora |vizinho |vizinha |marido |mulher |filho |filha |mãe |pai |avó |avô |família |familia )' . "$L(?:\\s(?:d[aeo]s?\\s)?$L){0,5}/u", 'PESSOA'],
    ];
    $texto = $pergunta;
    foreach ($regras as [$re, $tipo]) {
        $texto = preg_replace_callback($re, static fn($m) => $marca($m[0], $tipo), $texto);
        if ($texto === null) return null;
    }
    // duas ou mais palavras seguidas com maiúscula que o site não publica
    $fora = ' o a os as um uma quando onde como qual quais quem quanto quantos porque sou ola bom boa muito e de da do para com em no na ja se que eu ';
    $texto = preg_replace_callback("/(?<![\\[\\p{L}])$L(?:\\s(?:d[aeo]s?\\s|e\\s)?$L){1,6}/u", static function ($m) use ($marca, $fora, $publicas) {
        $antes = '';
        $nome = $m[0];
        while (preg_match('/^(\S+\s+)(.+)$/us', $nome, $p) && strpos($fora, chatNormalizar($p[1])) !== false) {
            $antes .= $p[1];
            $nome = $p[2];
        }
        foreach ($publicas as $pub) {
            if (strpos($pub, chatNormalizar($nome)) !== false) return $m[0];
        }
        // «Câmara Municipal de…», «Segurança Social»: entidades, não pessoas
        if (preg_match('/^(?:Câmara|Junta|Assembleia|Segurança|Centro|Cartão|Autoridade|Loja|Espaço|União|Santa Casa|Serviço|Escola|Instituto|Livro|Guarda|Polícia|Bombeiros|Tribunal|Conservatória|Hospital|Casa|Portal|Balcão|Orçamento|Fundo|Programa|Ministério|Direção|Comissão|Conselho|Associação|Grupo|Clube|Rancho|Igreja|Capela)\b/u', $nome)) return $m[0];
        return strpos(trim($nome), ' ') === false ? $m[0] : $antes . $marca($nome, 'PESSOA');
    }, $texto);
    if ($texto === null) return null;

    return ['texto' => $texto, 'repor' => static fn(string $r): string => strtr($r, $tabela)];
}

/** A frase a juntar às instruções do modelo. */
function chatInstrucaoPrivacidade(): string
{
    return "Os dados pessoais do visitante chegam-te tapados por marcadores entre parênteses retos, como [PESSOA_1] ou [NIF_1]. "
        . "Se precisares de os referir, escreve o marcador exatamente como está; nunca tentes adivinhar o que esconde nem peças ao visitante que o diga. "
        . "Se o visitante quiser tratar de um assunto pessoal, encaminha-o para a página certa do site ou para os contactos da Junta.\n\n";
}
