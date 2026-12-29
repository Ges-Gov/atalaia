<?php
$adminPageTitle = "Ver Pedido";
$adminActive = "pedidos";
require_once "includes/header.php";
require_once "../includes/mail_helper.php";
require_once "../includes/texto_rico.php";   // 06/11/2026: respostas com formatação (só a Atalaia)
require_once "includes/ocorrencias_percurso.php";   // 20/11/2026: encaminhar, registar o que foi feito, quem fez cada passo

/* LOG OPERACIONAL */
function criarLogOperacional($pdo, $adminId, $pedidoId, $tipo, $mensagem)
{
    try {
        $stmt = $pdo->prepare("
            INSERT INTO logs_operacionais
            (admin_id, pedido_id, tipo, mensagem)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$adminId, $pedidoId, $tipo, $mensagem]);
    } catch (Exception $e) {}
}

$id = $_GET['id'] ?? null;

$stmt = $pdo->prepare("
    SELECT
        p.*,
        u.nome AS operador_nome,
        u.username AS operador_username
    FROM pedidos_junta p
    LEFT JOIN admin_utilizadores u
        ON u.id = p.operador_id
    WHERE p.id = ?
");
$stmt->execute([$id]);
$pedido = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$pedido) {
    die("Pedido não encontrado.");
}

// 20/11/2026: o operador só abre as ocorrências que lhe foram atribuídas ou em que colabora (antes abria qualquer ?id=)
if (!adminPodeTratarPedido($pdo, $pedido)) {
    adminSemPermissao('Esta ocorrência não lhe está atribuída',
        'Só pode abrir as ocorrências que lhe foram atribuídas ou em que foi indicado como colaborador. Se precisar desta, peça ao administrador da Junta.');
}

/* Pessoas da equipa que podem ser responsáveis ou colaboradoras (administradores e assistentes operacionais).
   20/11/2026: antes só os operadores podiam ser o responsável. */
$pessoasEquipa = percursoPessoas($pdo);
$operadores = [];
foreach ($pessoasEquipa as $pid => $pp) $operadores[] = ['id' => $pid, 'nome' => $pp['nome'], 'username' => $pp['nome']];

/* Aviso depois de encaminhar / registar trabalho (mostrado uma vez) */
$vpAviso = $_SESSION['vp_aviso'] ?? null;
unset($_SESSION['vp_aviso']);

/* Prioridades e Estados geridos (Configuração de Ocorrências) */
$prioridadesDb = $pdo->query("SELECT slug, designacao, cor FROM ocorrencias_prioridades WHERE ativo = 1 ORDER BY ordem ASC")->fetchAll(PDO::FETCH_ASSOC);
$estadosDb = $pdo->query("SELECT slug, designacao, cor, valor_percentual FROM ocorrencias_estados WHERE ativo = 1 ORDER BY ordem ASC")->fetchAll(PDO::FETCH_ASSOC);
$acoesDb = $pdo->query("SELECT designacao FROM ocorrencias_acoes WHERE ativo = 1 ORDER BY ordem ASC")->fetchAll(PDO::FETCH_COLUMN);
$entidadesExternas = $pdo->query("SELECT designacao, email FROM ocorrencias_entidades_externas WHERE ativo = 1 ORDER BY ordem ASC")->fetchAll(PDO::FETCH_ASSOC);

$origensLabel = [
    'website' => 'Website', 'telefone' => 'Telefone', 'balcao' => 'Balcão', 'oficio' => 'Ofício',
    'redes_sociais' => 'Redes Sociais', 'app_movel' => 'Aplicação Móvel', 'email' => 'Email', 'outro' => 'Outro',
];

/* Guardar tudo sobre a ocorrência — um único botão */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_ocorrencia'])) {
    $estadoAntigo = $pedido['estado'];
    $operadorIdAntigo = $pedido['operador_id'];

    /* 15/12/2026: a página passou a ter várias janelas pequenas (estado, dados, equipa), cada uma com só alguns
       campos. Um campo que não vem no formulário fica como estava — antes, um formulário parcial apagava o
       responsável, os colaboradores, as etiquetas e o «mapa público». */
    $veio = fn(string $campo) => array_key_exists($campo, $_POST);

    $novaCategoria = trim($_POST['categoria'] ?? '') ?: $pedido['categoria'];
    $novaSubcategoria = $veio('subcategoria') ? trim($_POST['subcategoria']) : (string)($pedido['subcategoria'] ?? '');
    $novoAssunto = trim($_POST['assunto'] ?? '') ?: $pedido['assunto'];
    $novaMensagem = trim($_POST['mensagem'] ?? '') ?: $pedido['mensagem'];

    $reclassificado = $novaCategoria !== $pedido['categoria']
        || $novaSubcategoria !== ($pedido['subcategoria'] ?? '')
        || $novoAssunto !== $pedido['assunto'];

    $prioridadesValidas = array_column($prioridadesDb, 'slug');
    $novaPrioridade = in_array($_POST['prioridade'] ?? '', $prioridadesValidas, true) ? $_POST['prioridade']
        : ($veio('prioridade') ? ($prioridadesValidas[0] ?? 'normal') : ($pedido['prioridade'] ?? ($prioridadesValidas[0] ?? 'normal')));
    $novaCompetencia = $veio('competencia') ? (trim($_POST['competencia']) ?: 'Junta de Freguesia') : ($pedido['competencia'] ?: 'Junta de Freguesia');
    $novaAcao = $veio('acao') ? (trim($_POST['acao']) ?: null) : ($pedido['acao'] ?? null);
    $novaOrigem = array_key_exists($_POST['origem'] ?? '', $origensLabel) ? $_POST['origem'] : $pedido['origem'];

    $estadosValidos = array_column($estadosDb, 'slug');
    $novoEstado = in_array($_POST['estado'] ?? '', $estadosValidos, true) ? $_POST['estado'] : $pedido['estado'];
    $novaResposta = isset($_POST['resposta']) ? textoRicoLimpar((string)$_POST['resposta']) : ($pedido['resposta'] ?? '');

    $estadosInternosValidos = ['por_tratar', 'em_tratamento', 'tratado'];
    $novoEstadoInterno = in_array($_POST['estado_interno'] ?? '', $estadosInternosValidos, true) ? $_POST['estado_interno']
        : ($veio('estado_interno') ? 'por_tratar' : ($pedido['estado_interno'] ?: 'por_tratar'));

    // a caixa «mapa público» só conta quando o formulário a mostra (campo escondido tem_publico)
    $novoPublico = $veio('tem_publico') ? (isset($_POST['publico']) ? 1 : 0) : (int)($pedido['publico'] ?? 0);

    $operadorId = $operadorIdAntigo;
    if (isAdminMaster() && $veio('operador_id')) {
        $operadorId = !empty($_POST['operador_id']) ? (int) $_POST['operador_id'] : null;
    }

    $pdo->prepare("
        UPDATE pedidos_junta
        SET categoria = ?, subcategoria = ?, assunto = ?, mensagem = ?,
            prioridade = ?, competencia = ?, acao = ?, origem = ?,
            estado = ?, resposta = ?, estado_interno = ?, publico = ?, operador_id = ?,
            atualizado_em = NOW()
        WHERE id = ?
    ")->execute([
        $novaCategoria, $novaSubcategoria !== '' ? $novaSubcategoria : null, $novoAssunto, $novaMensagem,
        $novaPrioridade, $novaCompetencia, $novaAcao, $novaOrigem,
        $novoEstado, $novaResposta, $novoEstadoInterno, $novoPublico, $operadorId,
        $id,
    ]);

    if ($veio('tem_tags')) {   // só o formulário que mostra as etiquetas as muda
        $pdo->prepare("DELETE FROM pedidos_tags WHERE pedido_id = ?")->execute([$id]);
        $tagsEscolhidas = array_map('intval', $_POST['tags'] ?? []);
        if (!empty($tagsEscolhidas)) {
            $stmtTag = $pdo->prepare("INSERT INTO pedidos_tags (pedido_id, tag_id) VALUES (?, ?)");
            foreach (array_unique($tagsEscolhidas) as $tagId) {
                $stmtTag->execute([$id, $tagId]);
            }
        }
    }

    if (isAdminMaster() && $veio('tem_funcionarios')) {   // só o formulário «Equipa» muda o responsável e os colaboradores
        $stAntes = $pdo->prepare("SELECT admin_id FROM pedidos_funcionarios WHERE pedido_id = ?");
        $stAntes->execute([$id]);
        $colaboradoresAntes = array_map('intval', $stAntes->fetchAll(PDO::FETCH_COLUMN));

        $pdo->prepare("DELETE FROM pedidos_funcionarios WHERE pedido_id = ?")->execute([$id]);
        $funcionariosEscolhidos = array_values(array_unique(array_map('intval', $_POST['funcionarios'] ?? [])));
        if (!empty($funcionariosEscolhidos)) {
            $stmtFunc = $pdo->prepare("INSERT INTO pedidos_funcionarios (pedido_id, admin_id) VALUES (?, ?)");
            foreach ($funcionariosEscolhidos as $funcId) {
                $stmtFunc->execute([$id, $funcId]);
            }
        }

        // 20/11/2026: entradas e saídas de colaboradores ficam no percurso
        $nomesDe = fn(array $ids) => implode(', ', array_map(fn($i) => $pessoasEquipa[$i]['nome'] ?? percursoNome($pdo, $i), $ids));
        $entraram = array_diff($funcionariosEscolhidos, $colaboradoresAntes);
        $sairam = array_diff($colaboradoresAntes, $funcionariosEscolhidos);
        if ($entraram) percursoRegistar($pdo, (int)$id, 'colaboradores', 'Colaboradores acrescentados', $nomesDe($entraram));
        if ($sairam) percursoRegistar($pdo, (int)$id, 'colaboradores', 'Colaboradores retirados', $nomesDe($sairam));

        if ((int) $operadorId !== (int) $operadorIdAntigo) {
            $nomeOperador = $operadorId ? ($pessoasEquipa[(int)$operadorId]['nome'] ?? percursoNome($pdo, (int)$operadorId)) : '';
            criarLogOperacional($pdo, $adminId, $id, 'atribuicao_operador', 'Responsável: ' . ($nomeOperador ?: 'nenhum'));
            if ($operadorId) {
                percursoRegistar($pdo, (int)$id, 'atribuicao', 'Responsável: ' . $nomeOperador, null, (int)$operadorId, $nomeOperador);
            } else {
                percursoRegistar($pdo, (int)$id, 'atribuicao', 'Ocorrência sem responsável');
            }
        }
    }

    criarLogOperacional($pdo, $adminId, $id, 'guardar_ocorrencia', 'Ocorrência atualizada por ' . $adminNome);

    if ($reclassificado) {
        percursoRegistar($pdo, (int)$id, 'reclassificacao', 'Ocorrência reclassificada',
            'Categoria/assunto ajustados. Consulte «Dados Originais» para ver o que foi submetido primeiro.');
    }

    if ($novoEstado !== $estadoAntigo) {
        criarLogOperacional($pdo, $adminId, $id, 'estado_ocorrencia', 'Estado alterado para: ' . strtoupper(str_replace('_', ' ', $novoEstado)));

        // o título fica igual ao de antes: a consulta pública do pedido (consultar-pedido.php) lê-o
        percursoRegistar($pdo, (int)$id, 'estado', 'Estado alterado para ' . str_replace('_', ' ', $novoEstado));

        if (!empty($pedido['email'])) {
            $html = "
                <h2>Atualização do pedido</h2>
                <p>Olá " . htmlspecialchars((string)$pedido['nome']) . ",</p>
                <p>O estado do seu pedido foi atualizado:</p>
                <p><strong>" . htmlspecialchars((string)$novoAssunto) . "</strong></p>
                <p><strong>Novo estado:</strong> " . strtoupper(str_replace('_', ' ', $novoEstado)) . "</p>
            ";
            enviarEmailSistema($pedido['email'], "Atualização do pedido", $html);
        }
    }

    $_SESSION['vp_aviso'] = ['tipo' => 'ok', 'texto' => $novoEstado !== $estadoAntigo
        ? 'Estado mudado para «' . ($estadosDb[array_search($novoEstado, array_column($estadosDb, 'slug'), true)]['designacao'] ?? $novoEstado) . '».' . (!empty($pedido['email']) ? ' O munícipe foi avisado por email.' : '')
        : 'Alterações guardadas.'];
    header("Location: ver_pedido.php?id=" . $id);
    exit;
}

/* ---- Percurso (20/11/2026): encaminhar a outra pessoa e registar o que foi feito ---- */
if (empty($_SESSION['pedidos_admin_token'])) $_SESSION['pedidos_admin_token'] = bin2hex(random_bytes(16));
$vpToken = $_SESSION['pedidos_admin_token'];
$vpVoltar = function (string $tipo, string $texto, array $valores = []) use ($id) {
    $_SESSION['vp_aviso'] = ['tipo' => $tipo, 'texto' => $texto, 'valores' => $valores];
    header("Location: ver_pedido.php?id=" . (int)$id . "#percurso");
    exit;
};

// Fotografias grandes demais: o PHP descarta o pedido inteiro e o $_POST chega vazio
if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    $vpVoltar('erro', 'As fotografias são grandes demais para enviar de uma vez (limite do servidor: ' . ini_get('post_max_size') . '). Envie menos fotografias de cada vez.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['encaminhar_ocorrencia'])) {
    $paraId = (int)($_POST['para_id'] ?? 0);
    $motivo = trim((string)($_POST['motivo'] ?? ''));
    $valores = ['para_id' => $paraId, 'motivo' => $motivo];
    if (!hash_equals($vpToken, (string)($_POST['token'] ?? ''))) {
        $vpVoltar('erro', 'A página esteve aberta muito tempo. Volte a encaminhar.', $valores);
    } elseif (!isset($pessoasEquipa[$paraId])) {
        $vpVoltar('erro', 'Escolha a pessoa a quem quer encaminhar a ocorrência.', $valores);
    } elseif ($paraId === (int)$adminId) {
        $vpVoltar('erro', 'Escolha outra pessoa: não pode encaminhar a ocorrência para si próprio.', $valores);
    } elseif ($motivo === '') {
        $vpVoltar('erro', 'Escreva o que é preciso fazer, ou porque encaminha a ocorrência.', $valores);
    }
    $paraNome = $pessoasEquipa[$paraId]['nome'];
    $anterior = (int)($pedido['operador_id'] ?? 0);
    $pdo->prepare("UPDATE pedidos_junta SET operador_id = ?, atualizado_em = NOW() WHERE id = ?")->execute([$paraId, $id]);
    // quem tinha a ocorrência continua a vê-la, como colaborador
    if ($anterior && $anterior !== $paraId) {
        $pdo->prepare("INSERT INTO pedidos_funcionarios (pedido_id, admin_id) SELECT ?, ? FROM DUAL
                       WHERE NOT EXISTS (SELECT 1 FROM pedidos_funcionarios WHERE pedido_id = ? AND admin_id = ?)")
            ->execute([$id, $anterior, $id, $anterior]);
    }
    percursoRegistar($pdo, (int)$id, 'encaminhamento', 'Encaminhada para ' . $paraNome, $motivo, $paraId, $paraNome);
    criarLogOperacional($pdo, $adminId, $id, 'atribuicao_operador', 'Encaminhada para ' . $paraNome . ' por ' . $adminNome);
    $vpVoltar('ok', 'Ocorrência encaminhada para ' . $paraNome . '.'
        . (isOperador() && $anterior === (int)$adminId ? ' Continua a vê-la, como colaborador.' : ''));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['registar_trabalho'])) {
    $texto = trim((string)($_POST['trabalho'] ?? ''));
    if (!hash_equals($vpToken, (string)($_POST['token'] ?? ''))) {
        $vpVoltar('erro', 'A página esteve aberta muito tempo. Volte a registar.', ['trabalho' => $texto]);
    } elseif ($texto === '') {
        $vpVoltar('erro', 'Escreva o que foi feito (as fotografias são opcionais).', ['trabalho' => $texto]);
    }
    $tid = percursoRegistar($pdo, (int)$id, 'intervencao', 'Trabalho registado', $texto);
    [$nFotos, $errosFotos] = $tid ? percursoGuardarFotos($pdo, (int)$id, $tid, $_FILES['fotos'] ?? []) : [0, []];
    if ($pedido['estado_interno'] === 'por_tratar') {
        $pdo->prepare("UPDATE pedidos_junta SET estado_interno = 'em_tratamento', atualizado_em = NOW() WHERE id = ?")->execute([$id]);
    }
    criarLogOperacional($pdo, $adminId, $id, 'intervencao', 'Trabalho registado por ' . $adminNome);
    $msg = 'Trabalho registado' . ($nFotos ? ', com ' . $nFotos . ($nFotos === 1 ? ' fotografia' : ' fotografias') : '') . '.';
    $vpVoltar($errosFotos ? 'erro' : 'ok', $msg . ($errosFotos ? ' ' . implode(' ', $errosFotos) : ''));
}

/* Marcar mensagens do cidadão como lidas pelo admin */
$pdo->prepare("
    UPDATE pedido_mensagens
    SET lida = 1
    WHERE pedido_id = ?
    AND autor_tipo = 'cidadao'
")->execute([$id]);

/* Mensagem admin (chat) */
if (isset($_POST['mensagem_admin'])) {
    $mensagem = textoRicoLimpar(trim($_POST['mensagem_admin']));

    if ($mensagem !== '') {
        $stmtMsg = $pdo->prepare("
            INSERT INTO pedido_mensagens
            (pedido_id, cidadao_id, autor_tipo, autor_nome, mensagem, lida)
            VALUES (?, ?, 'admin', 'Junta de Freguesia', ?, 0)
        ");
        $stmtMsg->execute([$id, $pedido['cidadao_id'], $mensagem]);

        criarLogOperacional($pdo, $adminId, $id, 'chat_admin', 'Nova resposta no chat da ocorrência');

        if (!empty($pedido['email'])) {
            $html = "
                <h2>Nova resposta da Junta</h2>
                <p><strong>Pedido:</strong> " . htmlspecialchars((string)$pedido['codigo']) . "</p>
                <p><strong>Assunto:</strong> " . htmlspecialchars((string)$pedido['assunto']) . "</p>
                <p><strong>Mensagem:</strong></p>
                <div>" . textoRicoHtml($mensagem) . "</div>
                <br>
                <p>Consulte o pedido no Balcão Virtual.</p>
            ";
            enviarEmailSistema($pedido['email'], "Nova resposta ao seu pedido", $html);
        }
        $_SESSION['vp_aviso'] = ['tipo' => 'ok', 'texto' => 'Resposta enviada.' . (!empty($pedido['email']) ? ' O munícipe vê-a no site e recebe-a por email.' : ' O munícipe vê-a ao consultar o pedido no site.')];

        echo "<script>window.location.href='ver_pedido.php?id=" . (int) $id . "';</script>";
        exit;
    }
}

/* Nota interna (privada, nunca visível ao cidadão) — substitui o antigo
   "Tratamento interno", que era a mesma coisa com outro nome. */
if (isset($_POST['nova_nota_interna'])) {
    $notaInterna = trim($_POST['nota_interna'] ?? '');

    if ($notaInterna !== '') {
        $pdo->prepare("
            INSERT INTO pedidos_notas_internas (pedido_id, admin_id, autor_nome, nota)
            VALUES (?, ?, ?, ?)
        ")->execute([$id, $adminId, $adminNome, $notaInterna]);
        $_SESSION['vp_aviso'] = ['tipo' => 'ok', 'texto' => 'Nota interna guardada. Só a equipa a vê.'];
    }

    header("Location: ver_pedido.php?id=" . $id);
    exit;
}

/* Email para entidade externa (ex.: Câmara Municipal) */
if (isset($_POST['enviar_email_externo'])) {
    $destinatarioExterno = trim($_POST['destinatario_externo'] ?? '');
    $assuntoExterno = trim($_POST['assunto_externo'] ?? '');
    $corpoExterno = trim($_POST['corpo_externo'] ?? '');

    if ($destinatarioExterno !== '' && emailValido($destinatarioExterno) && $assuntoExterno !== '' && $corpoExterno !== '') {
        $htmlExterno = nl2br(htmlspecialchars($corpoExterno));

        enviarEmailSistema($destinatarioExterno, $assuntoExterno, $htmlExterno);

        $pdo->prepare("
            INSERT INTO pedidos_emails_externos (pedido_id, destinatario, assunto, corpo, enviado_por_nome)
            VALUES (?, ?, ?, ?, ?)
        ")->execute([$id, $destinatarioExterno, $assuntoExterno, $corpoExterno, $adminNome]);

        percursoRegistar($pdo, (int)$id, 'email_externo', 'Ocorrência enviada para entidade externa', 'Enviado para ' . $destinatarioExterno);
        $_SESSION['vp_aviso'] = ['tipo' => 'ok', 'texto' => 'Email enviado para ' . $destinatarioExterno . '.'];
    } else {
        $_SESSION['vp_aviso'] = ['tipo' => 'erro', 'texto' => 'O email não foi enviado: indique um endereço válido (ex.: nome@entidade.pt), o assunto e a mensagem.',
            'valores' => ['destinatario_externo' => $destinatarioExterno, 'assunto_externo' => $assuntoExterno, 'corpo_externo' => $corpoExterno]];
    }

    header("Location: ver_pedido.php?id=" . $id);
    exit;
}

/* Imagens */
$stmtImgs = $pdo->prepare("SELECT * FROM pedidos_imagens WHERE pedido_id = ? ORDER BY id ASC");
$stmtImgs->execute([$id]);
$imagens = $stmtImgs->fetchAll(PDO::FETCH_ASSOC);

/* Categorias/subcategorias (para reclassificar a ocorrência) */
$categoriasOcorrencia = $pdo->query("
    SELECT id, designacao FROM ocorrencias_categorias WHERE ativo = 1 ORDER BY ordem ASC, designacao ASC
")->fetchAll(PDO::FETCH_ASSOC);

$assuntosPorCategoria = [];
$stmtAssuntosVer = $pdo->query("
    SELECT a.designacao, c.designacao AS categoria
    FROM ocorrencias_assuntos a
    JOIN ocorrencias_categorias c ON c.id = a.categoria_id
    WHERE a.ativo = 1
    ORDER BY a.ordem ASC, a.designacao ASC
");
foreach ($stmtAssuntosVer->fetchAll(PDO::FETCH_ASSOC) as $a) {
    $assuntosPorCategoria[$a['categoria']][] = $a['designacao'];
}

/* Tags: todas as disponíveis + as já associadas a este pedido */
$todasTags = $pdo->query("SELECT id, designacao FROM ocorrencias_tags WHERE ativo = 1 ORDER BY ordem ASC, designacao ASC")->fetchAll(PDO::FETCH_ASSOC);

$stmtTagsPedido = $pdo->prepare("SELECT tag_id FROM pedidos_tags WHERE pedido_id = ?");
$stmtTagsPedido->execute([$id]);
$tagsDoPedido = $stmtTagsPedido->fetchAll(PDO::FETCH_COLUMN);

/* Funcionários colaboradores: todos os utilizadores ativos + os já atribuídos */
$todosFuncionarios = $pdo->query("
    SELECT id, nome, username FROM admin_utilizadores
    WHERE tipo IN ('admin', 'operador') AND ativo = 1
    ORDER BY nome ASC
")->fetchAll(PDO::FETCH_ASSOC);

$stmtFuncPedido = $pdo->prepare("SELECT admin_id FROM pedidos_funcionarios WHERE pedido_id = ?");
$stmtFuncPedido->execute([$id]);
$funcionariosDoPedido = $stmtFuncPedido->fetchAll(PDO::FETCH_COLUMN);

/* Histórico de Resolução (timeline automática de eventos-chave) */
$stmtTimeline = $pdo->prepare("SELECT * FROM pedido_timeline WHERE pedido_id = ? ORDER BY criado_em DESC, id DESC");
$stmtTimeline->execute([$id]);
$timeline = $stmtTimeline->fetchAll(PDO::FETCH_ASSOC);
$timelineFotos = percursoFotos($pdo, (int)$id);

/* Quem está com a ocorrência agora */
$responsavelNome = !empty($pedido['operador_id']) ? ($pessoasEquipa[(int)$pedido['operador_id']]['nome'] ?? percursoNome($pdo, (int)$pedido['operador_id'])) : '';
$colaboradoresNomes = array_values(array_filter(array_map(fn($c) => $pessoasEquipa[(int)$c]['nome'] ?? percursoNome($pdo, (int)$c),
    array_diff(array_map('intval', $funcionariosDoPedido), [(int)($pedido['operador_id'] ?? 0)]))));
// Ao devolver: por omissão, a última pessoa que encaminhou a ocorrência para quem a tem agora
$devolverPara = 0;
foreach ($timeline as $ev) {
    if (($ev['tipo'] ?? '') === 'encaminhamento' && (int)($ev['para_id'] ?? 0) === (int)$adminId && !empty($ev['autor_id'])) { $devolverPara = (int)$ev['autor_id']; break; }
}

/* Notas internas — "Tratamentos Internos" e "Notas Internas" eram duas
   secções para exatamente a mesma coisa (privadas, nunca visíveis ao
   cidadão, sem nenhuma diferença de permissões nem de uso no resto do
   código) — confundia quem usava. Juntas numa só lista, ordenada por
   data; as entradas antigas de pedidos_tratamentos continuam a aparecer
   (não se perde histórico), só deixam de se poder criar mais assim —
   novas entradas vão sempre para pedidos_notas_internas. */
$stmtNotasInternas = $pdo->prepare("
    SELECT * FROM (
        SELECT id, admin_id, autor_nome, nota, criado_em FROM pedidos_tratamentos WHERE pedido_id = ?
        UNION ALL
        SELECT id, admin_id, autor_nome, nota, criado_em FROM pedidos_notas_internas WHERE pedido_id = ?
    ) t
    ORDER BY criado_em DESC, id DESC
");
$stmtNotasInternas->execute([$id, $id]);
$notasInternas = $stmtNotasInternas->fetchAll(PDO::FETCH_ASSOC);

/* Emails para entidades externas */
$stmtEmailsExternos = $pdo->prepare("SELECT * FROM pedidos_emails_externos WHERE pedido_id = ? ORDER BY criado_em DESC, id DESC");
$stmtEmailsExternos->execute([$id]);
$emailsExternos = $stmtEmailsExternos->fetchAll(PDO::FETCH_ASSOC);

/* Chat */
$stmtMsgs = $pdo->prepare("
    SELECT * FROM pedido_mensagens
    WHERE pedido_id = ?
    ORDER BY criado_em ASC
");
$stmtMsgs->execute([$id]);
$mensagens = $stmtMsgs->fetchAll(PDO::FETCH_ASSOC);

/* Estado — rótulo, cor e % para a barra de progresso (da BD, com recurso fixo se a BD estiver vazia) */
$estadosInfoFallback = [
    'pendente'    => ['label' => 'Pendente',    'cor' => '#f59f00', 'percent' => 15],
    'em_analise'  => ['label' => 'Em análise',  'cor' => '#2563eb', 'percent' => 55],
    'resolvido'   => ['label' => 'Resolvido',   'cor' => '#2b8a3e', 'percent' => 100],
    'arquivado'   => ['label' => 'Arquivado',   'cor' => '#6b7280', 'percent' => 100],
];
$estadosInfo = [];
foreach ($estadosDb as $e) {
    $estadosInfo[$e['slug']] = ['label' => $e['designacao'], 'cor' => $e['cor'], 'percent' => (int) $e['valor_percentual']];
}
if (empty($estadosInfo)) {
    $estadosInfo = $estadosInfoFallback;
}
$estadoInfo = $estadosInfo[$pedido['estado']] ?? reset($estadosInfo);

$estadosInternosLabel = ['por_tratar' => 'Por tratar', 'em_tratamento' => 'Em tratamento', 'tratado' => 'Tratado'];

$temCoordenadas = !empty($pedido['latitude']) && !empty($pedido['longitude']);
/* ==========================================================================
   15/12/2026 — página da ocorrência simplificada (proposta A do Filipe):
   barra de estado em cima + quatro cartões por tema (O pedido, Quem trata,
   Trabalho no terreno, Mensagens). Cada cartão mostra os 2 registos mais
   recentes do seu tema; o resto abre por baixo do cartão (só esse cresce).
   As ações abrem em janelas (<dialog>), cada uma grava só os seus campos.
   ========================================================================== */
$ordemEstados = array_keys($estadosInfo);
$idxEstado = array_search($pedido['estado'], $ordemEstados, true);
if ($idxEstado === false) $idxEstado = 0;
$proximoEstado = $ordemEstados[$idxEstado + 1] ?? null;

$prioridadeAtual = null;
foreach ($prioridadesDb as $pr) { if ($pr['slug'] === ($pedido['prioridade'] ?? '')) { $prioridadeAtual = $pr; break; } }

/* Rótulo bonito para «Estado alterado para em analise» (o título fica assim na BD porque a consulta pública o lê) */
$vpTituloEstado = function (string $titulo) use ($estadosInfo) {
    foreach ($estadosInfo as $slug => $info) {
        if (strcasecmp($titulo, 'Estado alterado para ' . str_replace('_', ' ', $slug)) === 0) return 'Estado: ' . $info['label'];
    }
    return $titulo;
};

/* Histórico de cada cartão */
$vpGrupoDoTipo = ['criacao' => 'pedido', 'reclassificacao' => 'pedido', 'estado' => 'pedido',
    'atribuicao' => 'equipa', 'encaminhamento' => 'equipa', 'colaboradores' => 'equipa',
    'intervencao' => 'trabalho', 'email_externo' => null];   // o email já aparece nas Mensagens, com o texto
$hist = ['pedido' => [], 'equipa' => [], 'trabalho' => [], 'mensagens' => []];
foreach ($timeline as $ev) {
    $g = array_key_exists($ev['tipo'], $vpGrupoDoTipo) ? $vpGrupoDoTipo[$ev['tipo']] : 'pedido';
    if ($g === null) continue;
    $desc = trim((string)($ev['descricao'] ?? ''));
    $hist[$g][] = ['ts' => strtotime($ev['criado_em']), 'titulo' => $ev['tipo'] === 'estado' ? $vpTituloEstado((string)$ev['titulo']) : (string)$ev['titulo'],
        'quem' => (string)($ev['autor_nome'] ?? ''), 'para' => (string)($ev['para_nome'] ?? ''),
        'html' => $desc !== '' ? nl2br(htmlspecialchars($desc)) : '', 'fotos' => $timelineFotos[(int)$ev['id']] ?? [], 'tag' => null];
}
foreach ($mensagens as $m) {
    $doAdmin = $m['autor_tipo'] !== 'cidadao';
    $hist['mensagens'][] = ['ts' => strtotime($m['criado_em']), 'titulo' => '', 'quem' => (string)$m['autor_nome'], 'para' => '',
        'html' => $doAdmin ? textoRicoHtml($m['mensagem']) : nl2br(htmlspecialchars((string)$m['mensagem'])), 'fotos' => [],
        'tag' => $doAdmin ? ['Resposta ao munícipe', 'resposta'] : ['Mensagem do munícipe', 'municipe']];
}
foreach ($notasInternas as $nt) {
    $hist['mensagens'][] = ['ts' => strtotime($nt['criado_em']), 'titulo' => '', 'quem' => (string)$nt['autor_nome'], 'para' => '',
        'html' => nl2br(htmlspecialchars((string)$nt['nota'])), 'fotos' => [], 'tag' => ['Nota interna', 'nota']];
}
foreach ($emailsExternos as $em) {
    $hist['mensagens'][] = ['ts' => strtotime($em['criado_em']), 'titulo' => 'Para ' . $em['destinatario'] . ' · ' . $em['assunto'],
        'quem' => (string)($em['enviado_por_nome'] ?? ''), 'para' => '', 'html' => nl2br(htmlspecialchars((string)$em['corpo'])), 'fotos' => [],
        'tag' => ['Email a entidade', 'email']];
}
usort($hist['mensagens'], fn($a, $b) => $b['ts'] <=> $a['ts']);
$ultimoTrabalho = $hist['trabalho'][0] ?? null;
$hist['trabalho'] = array_slice($hist['trabalho'], 1);   // o último já aparece em destaque no cartão

function vpIniciais($nome) {
    $partes = preg_split('/\s+/', trim((string)$nome));
    if (!$partes || $partes[0] === '') return '?';
    $ini = mb_substr($partes[0], 0, 1) . (count($partes) > 1 ? mb_substr(end($partes), 0, 1) : '');
    return mb_strtoupper($ini);
}
function vpQuando(int $ts): string {
    $hoje = strtotime('today');
    if ($ts >= $hoje) return 'hoje, ' . date('H:i', $ts);
    if ($ts >= $hoje - 86400) return 'ontem, ' . date('H:i', $ts);
    return date('d/m/Y H:i', $ts);
}
function vpItem(array $h): string {
    $o = '<li class="vp-h">';
    if ($h['tag']) $o .= '<span class="vp-tag vp-tag--' . $h['tag'][1] . '">' . htmlspecialchars($h['tag'][0]) . '</span>';
    if ($h['titulo'] !== '') $o .= '<span class="vp-h__titulo">' . htmlspecialchars($h['titulo']) . '</span>';
    if ($h['html'] !== '') $o .= '<div class="vp-h__texto">' . $h['html'] . '</div>';
    if ($h['fotos']) {
        $o .= '<span class="vp-h__fotos">';
        foreach ($h['fotos'] as $k => $fu) {
            $o .= '<a href="' . htmlspecialchars($fu) . '" target="_blank" rel="noopener"><img src="' . htmlspecialchars($fu) . '" alt="Fotografia ' . ($k + 1) . ' do trabalho registado (abre numa nova janela)" loading="lazy"></a>';
        }
        $o .= '</span>';
    }
    $quem = $h['quem'] !== '' ? htmlspecialchars($h['quem']) : '';
    if ($h['para'] !== '') $quem .= ($quem !== '' ? ' → ' : 'Para ') . htmlspecialchars($h['para']);
    $o .= '<span class="vp-h__meta">' . ($quem !== '' ? $quem . ' · ' : '') . vpQuando($h['ts']) . '</span>';
    return $o . '</li>';
}
/* Corpo (2 mais recentes), botão e o resto, para cada cartão */
$vpN = 2;
$vpCartaoHist = function (string $chave, string $vazio) use (&$hist, $vpN) {
    $itens = $hist[$chave];
    $primeiros = array_slice($itens, 0, $vpN);
    $resto = array_slice($itens, $vpN);
    $corpo = $primeiros ? '<ol class="vp-hist">' . implode('', array_map('vpItem', $primeiros)) . '</ol>' : '<p class="vp-vazio">' . htmlspecialchars($vazio) . '</p>';
    $extra = $resto ? '<ol class="vp-hist">' . implode('', array_map('vpItem', $resto)) . '</ol>' : '';
    return [$corpo, $extra, count($resto)];
};
[$hPedido, $xPedido, $nPedido] = $vpCartaoHist('pedido', 'Sem alterações registadas.');
[$hEquipa, $xEquipa, $nEquipa] = $vpCartaoHist('equipa', 'Ainda ninguém pegou nesta ocorrência.');
[$hTrab, $xTrab, $nTrab] = $vpCartaoHist('trabalho', 'Sem trabalhos anteriores.');
[$hMsg, $xMsg, $nMsg] = $vpCartaoHist('mensagens', 'Ainda não há mensagens.');

/* Dados originais: só interessa mostrar se alguma coisa mudou */
$vpOriginalMudou = false;
foreach (['nome', 'email', 'telefone', 'categoria', 'assunto', 'mensagem', 'localizacao'] as $c) {
    if (array_key_exists($c . '_original', $pedido) && $pedido[$c . '_original'] !== null && (string)$pedido[$c . '_original'] !== (string)($pedido[$c] ?? '')) { $vpOriginalMudou = true; break; }
}

$emailEntidadeAtual = '';
foreach ($entidadesExternas as $ent) {
    if ($ent['designacao'] === ($pedido['competencia'] ?? '') && !empty($ent['email'])) { $emailEntidadeAtual = $ent['email']; break; }
}

$vpValores = $vpAviso['valores'] ?? [];
$vpAbrir = '';   // depois de um erro, volta a abrir a janela com o que foi escrito
if (($vpAviso['tipo'] ?? '') === 'erro') {
    if (array_key_exists('motivo', $vpValores)) $vpAbrir = 'vpDlgEncaminhar';
    elseif (array_key_exists('trabalho', $vpValores)) $vpAbrir = 'vpDlgTrabalho';
    elseif (array_key_exists('corpo_externo', $vpValores)) $vpAbrir = 'vpDlgEntidade';
}
$nMsgMunicipe = count(array_filter($mensagens, fn($m) => $m['autor_tipo'] === 'cidadao'));
?>

<style>
/* Ocorrência — barra de estado + 4 cartões (15/12/2026). Cores só por variáveis. */
.vp-topo { display: flex; flex-wrap: wrap; gap: 12px 24px; align-items: flex-end; justify-content: space-between; margin: 0 0 18px; }
.vp-topo h2 { margin: 0; font-size: 1.5rem; letter-spacing: -.01em; }
.vp-topo__meta { margin: 6px 0 0; color: #475569; font-size: 14.5px; }
.vp-aviso { display: flex; gap: 10px; align-items: flex-start; border-radius: 12px; padding: 12px 14px; margin: 0 0 18px; font-weight: 600; }
.vp-aviso--ok { background: #dcfce7; color: #14532d; }
.vp-aviso--erro { background: #fee2e2; color: #7f1d1d; }

.vp-estado { background: #fff; border: 1px solid var(--adm-borda, #e4e8ee); border-radius: 16px; padding: 20px 24px; margin: 0 0 20px; display: flex; flex-wrap: wrap; align-items: center; gap: 18px 32px; }
.vp-passos { list-style: none; margin: 0; padding: 0; display: flex; flex: 1 1 520px; min-width: 0; }
.vp-passo { flex: 1; display: flex; flex-direction: column; gap: 8px; min-width: 0; }
.vp-passo__linha { display: flex; align-items: center; }
.vp-passo__bola { flex: none; width: 30px; height: 30px; border-radius: 50%; border: 2px solid #cbd5e1; background: #fff; color: #475569; display: inline-flex; align-items: center; justify-content: center; font-size: 13px; font-weight: 700; box-sizing: border-box; }
.vp-passo__traco { flex: 1; height: 3px; margin: 0 8px; border-radius: 2px; background: #e5e7eb; }
.vp-passo:last-child .vp-passo__traco { visibility: hidden; }
.vp-passo__nome { font-size: 14px; color: #475569; overflow-wrap: anywhere; }
.vp-passo--feito .vp-passo__bola { background: var(--cor-principal); border-color: var(--cor-principal); color: #fff; }
.vp-passo--feito .vp-passo__traco { background: var(--cor-principal); }
.vp-passo--atual .vp-passo__bola { border-color: var(--cor-principal); color: var(--cor-principal); }
.vp-passo--atual .vp-passo__nome, .vp-passo--feito .vp-passo__nome { color: var(--adm-texto, #1b2430); }
.vp-passo--atual .vp-passo__nome { font-weight: 700; }
.vp-estado__lado { display: flex; flex-direction: column; gap: 8px; align-items: flex-end; }
.vp-estado__resumo { font-size: 13.5px; color: #475569; text-align: right; }
.vp-estado__botoes { display: flex; flex-wrap: wrap; gap: 8px; justify-content: flex-end; }
.vp-estado__botoes form { margin: 0; padding: 0; background: none; box-shadow: none; border: 0; }

/* Grelha: linhas 1fr (corpo dos cartões, todos da mesma altura) e auto (histórico aberto, só debaixo do seu cartão) */
.vp-cartoes { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); grid-template-rows: 1fr auto 1fr auto; column-gap: 20px; row-gap: 0; }
.vp-c1 { grid-area: 1 / 1; } .vp-c2 { grid-area: 1 / 2; } .vp-x1 { grid-area: 2 / 1; } .vp-x2 { grid-area: 2 / 2; }
.vp-c3 { grid-area: 3 / 1; } .vp-c4 { grid-area: 3 / 2; } .vp-x3 { grid-area: 4 / 1; } .vp-x4 { grid-area: 4 / 2; }
.vp-x1, .vp-x2 { padding-bottom: 20px; }
@media (max-width: 1100px) {
    .vp-cartoes { grid-template-columns: minmax(0, 1fr); grid-template-rows: none; }
    .vp-cartoes > * { grid-area: auto; }
    .vp-x1, .vp-x2, .vp-x3 { padding-bottom: 20px; }
}
.vp-cartao { background: #fff; border: 1px solid var(--adm-borda, #e4e8ee); border-radius: 16px; padding: 22px 22px 0; display: flex; flex-direction: column; gap: 14px; min-width: 0; }
.vp-cartao--aberto { border-radius: 16px 16px 0 0; }
.vp-cartao__cab { display: flex; align-items: center; gap: 12px; }
.vp-cartao__icone { flex: none; width: 40px; height: 40px; border-radius: 10px; display: inline-flex; align-items: center; justify-content: center; font-size: 18px; background: color-mix(in srgb, var(--cor-principal) 12%, #fff); color: var(--cor-principal); }
.vp-cartao__cab h3 { margin: 0; font-size: 17px; flex: 1; }
.vp-ligacao { background: none; border: 0; padding: 4px 2px; min-height: 44px; font: inherit; font-size: 14px; font-weight: 600; color: var(--cor-principal); text-decoration: underline; text-underline-offset: 3px; cursor: pointer; }
.vp-caixa { padding: 14px 16px; border-radius: 12px; background: var(--adm-superficie-2, #f8fafc); }
.vp-descricao { margin: 0; font-size: 15px; line-height: 1.55; display: -webkit-box; -webkit-line-clamp: 4; -webkit-box-orient: vertical; overflow: hidden; overflow-wrap: anywhere; }
.vp-descricao--toda { display: block; }
.vp-dados { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px 16px; margin: 0; font-size: 14px; }
.vp-dados dt { font-size: 13.5px; color: #475569; }
.vp-dados dd { margin: 0; overflow-wrap: anywhere; }
.vp-fotos { display: flex; flex-wrap: wrap; gap: 8px; }
.vp-fotos img, .vp-h__fotos img { width: 84px; height: 63px; object-fit: cover; border-radius: 8px; border: 1px solid var(--adm-borda, #e4e8ee); display: block; }
#vpMapaOcorrencia { width: 100%; height: 100%; min-height: 150px; border-radius: 12px; }
.vp-local--mapa { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 16px; }
.vp-local--mapa .vp-dados { grid-template-columns: minmax(0, 1fr); }
.vp-pessoa { display: flex; align-items: center; gap: 12px; }
.vp-avatar { flex: none; width: 42px; height: 42px; border-radius: 50%; background: var(--cor-principal); color: #fff; display: inline-flex; align-items: center; justify-content: center; font-weight: 700; font-size: 14px; }
.vp-pessoa__nome { font-weight: 700; font-size: 15px; }
.vp-pessoa__sub { font-size: 13.5px; color: #475569; }
.vp-chip { display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px; border-radius: 999px; background: var(--adm-superficie-2, #f1f5f9); font-size: 13.5px; font-weight: 600; white-space: nowrap; }
.vp-chip__cor { width: 9px; height: 9px; border-radius: 50%; }
.vp-acoes { display: flex; flex-wrap: wrap; gap: 8px; }
.vp-rotulo { margin: 0 0 2px; font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: #475569; }
.vp-hist { list-style: none; margin: 0; padding: 0; }
.vp-h { display: flex; flex-direction: column; gap: 3px; padding: 10px 0; border-top: 1px solid #eef0f3; align-items: flex-start; }
.vp-h__titulo { font-size: 14.5px; line-height: 1.4; font-weight: 600; }
.vp-h__texto { font-size: 14.5px; line-height: 1.5; overflow-wrap: anywhere; }
.vp-h__texto p { margin: 0 0 4px; } .vp-h__texto ul, .vp-h__texto ol { margin: 4px 0 4px 20px; padding: 0; }
.vp-h__fotos { display: flex; flex-wrap: wrap; gap: 6px; margin: 4px 0; }
.vp-h__meta { font-size: 13.5px; color: #475569; }
.vp-tag { font-size: 13px; font-weight: 700; padding: 2px 9px; border-radius: 999px; background: #f1f5f9; color: #334155; }
.vp-tag--resposta { background: color-mix(in srgb, var(--cor-principal) 14%, #fff); color: color-mix(in srgb, var(--cor-principal) 70%, #000); }
.vp-tag--nota { background: #fef3c7; color: #78350f; }
.vp-tag--email { background: #e0eaff; color: #1e3a8a; }
.vp-vazio { margin: 0; padding: 10px 0; border-top: 1px solid #eef0f3; font-size: 14px; color: #475569; }
.vp-cartao__mais { margin: auto -22px 0; min-height: 48px; border: 0; border-top: 1px solid var(--adm-borda, #e4e8ee); border-radius: 0 0 16px 16px; background: var(--adm-superficie-2, #f8fafc); color: var(--adm-texto, #1b2430); font: inherit; font-size: 14px; font-weight: 600; display: flex; align-items: center; justify-content: center; gap: 8px; cursor: pointer; }
.vp-cartao__mais[aria-expanded="true"] { border-radius: 0; }
.vp-cartao__mais[aria-expanded="true"] .bi { transform: rotate(180deg); }
p.vp-cartao__mais { cursor: default; color: #475569; font-weight: 500; margin-bottom: 0; }
.vp-extra { background: #fff; border: 1px solid var(--adm-borda, #e4e8ee); border-top: 0; border-radius: 0 0 16px 16px; padding: 0 22px 12px; }
.vp-novidade { margin: 0; padding: 10px 12px; border-radius: 10px; background: #e0eaff; color: #1e3a8a; font-size: 14px; font-weight: 600; }
.vp-novidade[hidden] { display: none; }
.vp-escrever { font-size: 13.5px; color: #475569; min-height: 1.2em; }

/* Alvos de toque de 44 px (ACESSIBILIDADE.md) */
.vp-estado .adm-botao, .vp-cartoes .adm-botao, .vp-janela .adm-botao, .vp-topo .adm-botao { min-height: 44px; justify-content: center; text-align: center; }

/* Janelas */
.vp-janela { border: 0; border-radius: 18px; padding: 0; width: min(640px, calc(100vw - 32px)); max-height: calc(100vh - 48px); box-shadow: 0 24px 60px rgb(16 24 40 / .3); }
.vp-janela::backdrop { background: rgb(15 23 42 / .5); }
.vp-janela form { margin: 0; padding: 24px; display: flex; flex-direction: column; gap: 6px; background: #fff; box-shadow: none; border: 0; }
.vp-janela h2, .admin-main .vp-janela form > h2 { margin: 0 0 4px; padding-top: 0; border-top: 0; font-size: 1.25rem; }   /* sem a linha de secção dos formulários (admin-ui.css) */
.vp-janela__ajuda { margin: 0 0 10px; font-size: 14px; color: #475569; }
.vp-janela label { font-weight: 600; margin-top: 8px; }
.vp-janela__fim { display: flex; flex-wrap: wrap; gap: 8px; justify-content: flex-end; margin-top: 16px; }
.vp-janela .vp-duas { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 14px; }
.vp-janela .vp-duas > div { display: flex; flex-direction: column; }
.vp-janela fieldset { border: 0; padding: 0; margin: 10px 0 0; }
.vp-janela legend { font-weight: 600; padding: 0; }
.vp-escolhas { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 8px; }
.vp-escolha { position: relative; margin: 0 !important; }
.vp-escolha input { position: absolute; opacity: 0; width: 0; height: 0; }
.vp-escolha span { display: inline-flex; align-items: center; min-height: 38px; padding: 0 14px; border-radius: 999px; border: 1px solid #cbd5e1; background: #f8fafc; font-weight: 600; font-size: 14px; color: #334155; cursor: pointer; }
.vp-escolha input:checked + span { background: var(--cor-principal); border-color: var(--cor-principal); color: #fff; }
.vp-escolha input:focus-visible + span { outline: 2px solid var(--cor-principal); outline-offset: 2px; }
.vp-original { margin-top: 14px; font-size: 14px; }
.vp-original summary { cursor: pointer; font-weight: 600; color: var(--cor-principal); }
.vp-original dl { display: grid; grid-template-columns: max-content 1fr; gap: 6px 14px; margin: 10px 0 0; }
.vp-original dt { color: #475569; }
.vp-original dd { margin: 0; overflow-wrap: anywhere; }
@media (max-width: 640px) {
    .vp-janela .vp-duas, .vp-dados, .vp-local--mapa { grid-template-columns: minmax(0, 1fr); }
    .vp-estado { padding: 18px 16px; }
    .vp-estado__lado { align-items: stretch; width: 100%; }
    .vp-estado__resumo { text-align: left; }
    .vp-estado__botoes > *, .vp-estado__botoes form .adm-botao { flex: 1 1 100%; width: 100%; }
    .vp-cartao { padding: 18px 16px 0; }
    .vp-cartao__mais { margin: auto -16px 0; }
    .vp-extra { padding: 0 16px 12px; }
}
</style>

<div class="vp-topo">
    <div>
        <h2><?= htmlspecialchars($pedido['assunto']) ?></h2>
        <p class="vp-topo__meta">
            <?= htmlspecialchars($pedido['codigo'] ?? ('#' . $id)) ?> · <?= htmlspecialchars($pedido['categoria']) ?><?= !empty($pedido['subcategoria']) ? ' › ' . htmlspecialchars($pedido['subcategoria']) : '' ?>
            · recebida <?= htmlspecialchars(vpQuando(strtotime($pedido['criado_em']))) ?>, <?= htmlspecialchars(mb_strtolower($origensLabel[$pedido['origem'] ?? 'website'] ?? 'Website')) ?>
        </p>
    </div>
    <a class="adm-botao adm-botao--suave" href="pedidos.php"><i class="bi bi-arrow-left" aria-hidden="true"></i> Voltar às ocorrências</a>
</div>

<?php if ($vpAviso): ?>
    <div class="vp-aviso vp-aviso--<?= $vpAviso['tipo'] === 'ok' ? 'ok' : 'erro' ?>" role="<?= $vpAviso['tipo'] === 'ok' ? 'status' : 'alert' ?>">
        <i class="bi <?= $vpAviso['tipo'] === 'ok' ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?>" aria-hidden="true"></i>
        <span><?= htmlspecialchars($vpAviso['texto']) ?></span>
    </div>
<?php endif; ?>

<section class="vp-estado" aria-labelledby="vpEstadoTitulo">
    <h3 id="vpEstadoTitulo" class="adm-sr">Estado da ocorrência</h3>
    <ol class="vp-passos">
        <?php $n = 0; foreach ($estadosInfo as $slug => $info): $n++;
            $classe = $n - 1 < $idxEstado ? 'vp-passo--feito' : ($n - 1 === $idxEstado ? 'vp-passo--atual' : ''); ?>
            <li class="vp-passo <?= $classe ?>"<?= $n - 1 === $idxEstado ? ' aria-current="step"' : '' ?>>
                <span class="vp-passo__linha">
                    <span class="vp-passo__bola" aria-hidden="true"><?php if ($n - 1 < $idxEstado): ?><i class="bi bi-check-lg"></i><?php else: ?><?= $n ?><?php endif; ?></span>
                    <span class="vp-passo__traco" aria-hidden="true"></span>
                </span>
                <span class="vp-passo__nome"><?= htmlspecialchars($info['label']) ?><?= $n - 1 < $idxEstado ? '<span class="adm-sr"> (feito)</span>' : ($n - 1 === $idxEstado ? '<span class="adm-sr"> (estado atual)</span>' : '') ?></span>
            </li>
        <?php endforeach; ?>
    </ol>
    <div class="vp-estado__lado">
        <div class="vp-estado__resumo">
            <?= $responsavelNome !== '' ? 'Com ' . htmlspecialchars($responsavelNome) : 'Ainda sem responsável' ?>
            · interno: <?= htmlspecialchars($estadosInternosLabel[$pedido['estado_interno'] ?? 'por_tratar'] ?? 'Por tratar') ?>
        </div>
        <div class="vp-estado__botoes">
            <button type="button" class="adm-botao adm-botao--suave" data-vp-abrir="vpDlgEstado">Mudar estado ou resposta</button>
            <?php if ($proximoEstado): ?>
                <form method="POST" data-sem-aviso>
                    <input type="hidden" name="guardar_ocorrencia" value="1">
                    <input type="hidden" name="estado" value="<?= htmlspecialchars($proximoEstado) ?>">
                    <button type="submit" class="adm-botao">Passar a «<?= htmlspecialchars($estadosInfo[$proximoEstado]['label']) ?>»</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</section>

<div class="vp-cartoes" id="percurso">
    <!-- 1. O pedido -->
    <section class="vp-cartao vp-c1" aria-labelledby="vpT1" data-vp-cartao="1">
        <div class="vp-cartao__cab">
            <span class="vp-cartao__icone" aria-hidden="true"><i class="bi bi-geo-alt"></i></span>
            <h3 id="vpT1">O pedido</h3>
            <button type="button" class="vp-ligacao" data-vp-abrir="vpDlgDados">Corrigir dados</button>
        </div>
        <div class="vp-caixa">
            <p class="vp-descricao" id="vpDescricao"><?= nl2br(htmlspecialchars($pedido['mensagem'])) ?></p>
            <?php if (mb_strlen((string)$pedido['mensagem']) > 320): ?>
                <button type="button" class="vp-ligacao" aria-controls="vpDescricao" aria-expanded="false" data-vp-ler>Ler tudo</button>
            <?php endif; ?>
        </div>
        <div class="vp-local<?= $temCoordenadas ? ' vp-local--mapa' : '' ?>">
        <dl class="vp-dados">
            <div><dt>Munícipe</dt><dd><?= htmlspecialchars($pedido['nome'] ?: '—') ?></dd></div>
            <div><dt>Contacto</dt><dd><?= htmlspecialchars(trim(($pedido['email'] ?? '') . ((!empty($pedido['email']) && !empty($pedido['telefone'])) ? ' · ' : '') . ($pedido['telefone'] ?? '')) ?: '—') ?></dd></div>
            <div><dt>Local</dt><dd><?= htmlspecialchars($pedido['localizacao'] ?: ($temCoordenadas ? 'Marcado no mapa' : '—')) ?></dd></div>
            <div><dt>Prioridade</dt><dd><?php if ($prioridadeAtual): ?><span class="vp-chip"><span class="vp-chip__cor" style="background:<?= htmlspecialchars($prioridadeAtual['cor'] ?: '#94a3b8') ?>" aria-hidden="true"></span><?= htmlspecialchars($prioridadeAtual['designacao']) ?></span><?php else: ?>—<?php endif; ?></dd></div>
        </dl>
        <?php if ($temCoordenadas): ?><div id="vpMapaOcorrencia" role="img" aria-label="Mapa com o local da ocorrência"></div><?php endif; ?>
        </div>
        <?php if (!empty($imagens)): ?>
            <div class="vp-fotos">
                <?php foreach ($imagens as $k => $img): ?>
                    <a href="ficheiro_pedido.php?img=<?= (int)$img['id'] ?>" target="_blank" rel="noopener"><img src="ficheiro_pedido.php?img=<?= (int)$img['id'] ?>" alt="Fotografia <?= $k + 1 ?> enviada com a ocorrência (abre numa nova janela)"></a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <div>
            <h4 class="vp-rotulo">Registo, classificação e estado</h4>
            <?= $hPedido ?>
        </div>
        <?php if ($nPedido): ?>
            <button type="button" class="vp-cartao__mais" aria-expanded="false" aria-controls="vpX1" data-vp-mais="1" data-n="<?= $nPedido ?>">Ver o histórico completo (mais <?= $nPedido ?>) <i class="bi bi-chevron-down" aria-hidden="true"></i></button>
        <?php else: ?><p class="vp-cartao__mais">Não há mais registos</p><?php endif; ?>
    </section>
    <div class="vp-x1"><div class="vp-extra" id="vpX1" hidden><?= $xPedido ?></div></div>

    <!-- 2. Quem trata -->
    <section class="vp-cartao vp-c2" aria-labelledby="vpT2" data-vp-cartao="2">
        <div class="vp-cartao__cab">
            <span class="vp-cartao__icone" aria-hidden="true"><i class="bi bi-people"></i></span>
            <h3 id="vpT2">Quem trata</h3>
        </div>
        <div class="vp-caixa vp-pessoa">
            <span class="vp-avatar" aria-hidden="true"><?= htmlspecialchars($responsavelNome !== '' ? vpIniciais($responsavelNome) : '?') ?></span>
            <div>
                <div class="vp-pessoa__nome"><?= $responsavelNome !== '' ? htmlspecialchars($responsavelNome) . ((int)$pedido['operador_id'] === (int)$adminId ? ' (a sua conta)' : '') : 'Ainda sem responsável' ?></div>
                <div class="vp-pessoa__sub"><?= $colaboradoresNomes ? 'Com ' . htmlspecialchars(implode(', ', $colaboradoresNomes)) : 'Sem colaboradores' ?></div>
                <?php if (($pedido['competencia'] ?? '') !== '' && $pedido['competencia'] !== 'Junta de Freguesia'): ?><div class="vp-pessoa__sub">Competência: <?= htmlspecialchars($pedido['competencia']) ?></div><?php endif; ?>
            </div>
        </div>
        <div class="vp-acoes">
            <button type="button" class="adm-botao" data-vp-abrir="vpDlgEncaminhar"><i class="bi bi-arrow-right-circle" aria-hidden="true"></i> Encaminhar a outra pessoa</button>
            <?php if (isAdminMaster()): ?><button type="button" class="adm-botao adm-botao--suave" data-vp-abrir="vpDlgEquipa">Mudar responsável ou colaboradores</button><?php endif; ?>
        </div>
        <div>
            <h4 class="vp-rotulo">Por quem passou</h4>
            <?= $hEquipa ?>
        </div>
        <?php if ($nEquipa): ?>
            <button type="button" class="vp-cartao__mais" aria-expanded="false" aria-controls="vpX2" data-vp-mais="2" data-n="<?= $nEquipa ?>">Ver o histórico completo (mais <?= $nEquipa ?>) <i class="bi bi-chevron-down" aria-hidden="true"></i></button>
        <?php else: ?><p class="vp-cartao__mais">Não há mais registos</p><?php endif; ?>
    </section>
    <div class="vp-x2"><div class="vp-extra" id="vpX2" hidden><?= $xEquipa ?></div></div>

    <!-- 3. Trabalho no terreno -->
    <section class="vp-cartao vp-c3" aria-labelledby="vpT3" data-vp-cartao="3">
        <div class="vp-cartao__cab">
            <span class="vp-cartao__icone" aria-hidden="true"><i class="bi bi-tools"></i></span>
            <h3 id="vpT3">Trabalho no terreno</h3>
        </div>
        <div class="vp-caixa">
            <?php if ($ultimoTrabalho): ?>
                <div class="vp-h__meta">Último trabalho · <?= htmlspecialchars($ultimoTrabalho['quem'] ?: '—') ?> · <?= vpQuando($ultimoTrabalho['ts']) ?></div>
                <?php if ($ultimoTrabalho['html'] !== ''): ?><div class="vp-h__texto" style="margin-top:6px"><?= $ultimoTrabalho['html'] ?></div><?php endif; ?>
                <?php if ($ultimoTrabalho['fotos']): ?>
                    <div class="vp-fotos" style="margin-top:8px">
                        <?php foreach ($ultimoTrabalho['fotos'] as $k => $fu): ?>
                            <a href="<?= htmlspecialchars($fu) ?>" target="_blank" rel="noopener"><img src="<?= htmlspecialchars($fu) ?>" alt="Fotografia <?= $k + 1 ?> do último trabalho (abre numa nova janela)" loading="lazy"></a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <p style="margin:0;color:#475569">Ainda não há trabalho registado nesta ocorrência.</p>
            <?php endif; ?>
        </div>
        <div class="vp-acoes">
            <button type="button" class="adm-botao" data-vp-abrir="vpDlgTrabalho"><i class="bi bi-check2-circle" aria-hidden="true"></i> Registar o que foi feito</button>
        </div>
        <div>
            <h4 class="vp-rotulo">Trabalhos anteriores</h4>
            <?= $hTrab ?>
        </div>
        <?php if ($nTrab): ?>
            <button type="button" class="vp-cartao__mais" aria-expanded="false" aria-controls="vpX3" data-vp-mais="3" data-n="<?= $nTrab ?>">Ver o histórico completo (mais <?= $nTrab ?>) <i class="bi bi-chevron-down" aria-hidden="true"></i></button>
        <?php else: ?><p class="vp-cartao__mais">Não há mais registos</p><?php endif; ?>
    </section>
    <div class="vp-x3"><div class="vp-extra" id="vpX3" hidden><?= $xTrab ?></div></div>

    <!-- 4. Mensagens -->
    <section class="vp-cartao vp-c4" aria-labelledby="vpT4" data-vp-cartao="4">
        <div class="vp-cartao__cab">
            <span class="vp-cartao__icone" aria-hidden="true"><i class="bi bi-chat-dots"></i></span>
            <h3 id="vpT4">Mensagens</h3>
            <?php if (isGesGov()): ?>
                <form method="post" action="limpar_chat_pedido.php" style="margin:0;padding:0;background:none;box-shadow:none;border:0"
                      onsubmit="return confirm('ATENÇÃO: apaga PARA SEMPRE todas as mensagens desta conversa com o munícipe. Não pode ser revertido.\n\nLimpar a conversa?')">
                    <input type="hidden" name="token" value="<?= htmlspecialchars($vpToken) ?>">
                    <input type="hidden" name="id" value="<?= (int)$id ?>">
                    <button type="submit" class="vp-ligacao" style="color:#b91c1c">Limpar conversa (GesGov)</button>
                </form>
            <?php endif; ?>
        </div>
        <div class="vp-acoes">
            <button type="button" class="adm-botao" data-vp-abrir="vpDlgMunicipe"><i class="bi bi-reply" aria-hidden="true"></i> Responder ao munícipe</button>
            <button type="button" class="adm-botao adm-botao--suave" data-vp-abrir="vpDlgEntidade">Email a entidade</button>
            <button type="button" class="adm-botao adm-botao--suave" data-vp-abrir="vpDlgNota">Nota interna</button>
        </div>
        <p class="vp-novidade" id="vpNovidade" role="status" hidden>Chegou uma mensagem nova do munícipe. <a href="ver_pedido.php?id=<?= (int)$id ?>#percurso">Atualizar a página</a></p>
        <div class="vp-escrever" id="typingStatus" aria-live="polite"></div>
        <div>
            <h4 class="vp-rotulo">Últimas mensagens</h4>
            <?= $hMsg ?>
        </div>
        <?php if ($nMsg): ?>
            <button type="button" class="vp-cartao__mais" aria-expanded="false" aria-controls="vpX4" data-vp-mais="4" data-n="<?= $nMsg ?>">Ver o histórico completo (mais <?= $nMsg ?>) <i class="bi bi-chevron-down" aria-hidden="true"></i></button>
        <?php else: ?><p class="vp-cartao__mais">Não há mais registos</p><?php endif; ?>
    </section>
    <div class="vp-x4"><div class="vp-extra" id="vpX4" hidden><?= $xMsg ?></div></div>
</div>

<!-- ===== Janelas ===== -->
<dialog class="vp-janela" id="vpDlgEstado" aria-labelledby="vpDlgEstadoT">
    <form method="POST" data-sem-aviso>
        <input type="hidden" name="guardar_ocorrencia" value="1">
        <input type="hidden" name="tem_publico" value="1">
        <h2 id="vpDlgEstadoT">Estado e resposta pública</h2>
        <p class="vp-janela__ajuda">Se mudar o estado, o munícipe recebe um email a avisar.</p>
        <div class="vp-duas">
            <div>
                <label for="vpEstadoSel">Estado (o munícipe vê)</label>
                <select name="estado" id="vpEstadoSel">
                    <?php foreach ($estadosInfo as $esSlug => $es): ?><option value="<?= htmlspecialchars($esSlug) ?>" <?= $pedido['estado'] === $esSlug ? 'selected' : '' ?>><?= htmlspecialchars($es['label']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="vpEstadoInt">Estado interno (só a equipa vê)</label>
                <select name="estado_interno" id="vpEstadoInt">
                    <?php foreach ($estadosInternosLabel as $val => $label): ?><option value="<?= $val ?>" <?= ($pedido['estado_interno'] ?? 'por_tratar') === $val ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?>
                </select>
            </div>
        </div>
        <label for="vpResposta">Resposta pública (aparece a quem consultar o pedido no site)</label>
        <textarea name="resposta" id="vpResposta" data-texto-rico><?= htmlspecialchars(textoRicoLimpar((string)($pedido['resposta'] ?? ''))) ?></textarea>
        <label><input type="checkbox" name="publico" value="1" <?= !empty($pedido['publico']) ? 'checked' : '' ?>> Mostrar esta ocorrência no mapa público</label>
        <div class="vp-janela__fim">
            <button type="button" class="adm-botao adm-botao--suave" data-vp-fechar>Cancelar</button>
            <button type="submit" class="adm-botao">Guardar</button>
        </div>
    </form>
</dialog>

<dialog class="vp-janela" id="vpDlgDados" aria-labelledby="vpDlgDadosT">
    <form method="POST" data-sem-aviso>
        <input type="hidden" name="guardar_ocorrencia" value="1">
        <input type="hidden" name="tem_tags" value="1">
        <h2 id="vpDlgDadosT">Corrigir os dados da ocorrência</h2>
        <p class="vp-janela__ajuda">O que o munícipe enviou da primeira vez fica sempre guardado.</p>
        <div class="vp-duas">
            <div>
                <label for="categoriaOcorrenciaEdit">Categoria</label>
                <select name="categoria" id="categoriaOcorrenciaEdit">
                    <?php foreach ($categoriasOcorrencia as $cat): ?><option value="<?= htmlspecialchars($cat['designacao']) ?>" <?= $pedido['categoria'] === $cat['designacao'] ? 'selected' : '' ?>><?= htmlspecialchars($cat['designacao']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="subcategoriaOcorrenciaEdit">Subcategoria (opcional)</label>
                <select name="subcategoria" id="subcategoriaOcorrenciaEdit"><option value="">Sem subcategoria</option></select>
            </div>
        </div>
        <label for="vpAssunto">Assunto</label>
        <input type="text" name="assunto" id="vpAssunto" value="<?= htmlspecialchars($pedido['assunto']) ?>">
        <label for="vpMensagem">Descrição</label>
        <textarea name="mensagem" id="vpMensagem" rows="4"><?= htmlspecialchars($pedido['mensagem']) ?></textarea>
        <div class="vp-duas">
            <div>
                <label for="vpPrioridade">Prioridade</label>
                <select name="prioridade" id="vpPrioridade">
                    <?php foreach ($prioridadesDb as $pr): ?><option value="<?= htmlspecialchars($pr['slug']) ?>" <?= ($pedido['prioridade'] ?? 'normal') === $pr['slug'] ? 'selected' : '' ?>><?= htmlspecialchars($pr['designacao']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="vpOrigem">Origem</label>
                <select name="origem" id="vpOrigem">
                    <?php foreach ($origensLabel as $val => $label): ?><option value="<?= $val ?>" <?= ($pedido['origem'] ?? 'website') === $val ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="vpCompetencia">Competência (entidade responsável)</label>
                <select name="competencia" id="vpCompetencia">
                    <?php foreach ($entidadesExternas as $ent): ?><option value="<?= htmlspecialchars($ent['designacao']) ?>" <?= ($pedido['competencia'] ?? 'Junta de Freguesia') === $ent['designacao'] ? 'selected' : '' ?>><?= htmlspecialchars($ent['designacao']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="vpAcao">Ação</label>
                <select name="acao" id="vpAcao">
                    <option value="">Sem ação definida</option>
                    <?php foreach ($acoesDb as $ac): ?><option value="<?= htmlspecialchars($ac) ?>" <?= ($pedido['acao'] ?? '') === $ac ? 'selected' : '' ?>><?= htmlspecialchars($ac) ?></option><?php endforeach; ?>
                </select>
            </div>
        </div>
        <?php if ($todasTags): ?>
            <fieldset>
                <legend>Etiquetas</legend>
                <div class="vp-escolhas">
                    <?php foreach ($todasTags as $tg): ?>
                        <label class="vp-escolha"><input type="checkbox" name="tags[]" value="<?= (int)$tg['id'] ?>" <?= in_array($tg['id'], $tagsDoPedido) ? 'checked' : '' ?>><span><?= htmlspecialchars($tg['designacao']) ?></span></label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
        <?php endif; ?>
        <?php if ($vpOriginalMudou): ?>
            <details class="vp-original">
                <summary>Ver o que o munícipe enviou da primeira vez</summary>
                <dl>
                    <dt>Nome</dt><dd><?= htmlspecialchars($pedido['nome_original'] ?? $pedido['nome']) ?></dd>
                    <dt>Email</dt><dd><?= htmlspecialchars($pedido['email_original'] ?? $pedido['email'] ?? '—') ?></dd>
                    <dt>Telefone</dt><dd><?= htmlspecialchars($pedido['telefone_original'] ?? $pedido['telefone'] ?? '—') ?></dd>
                    <dt>Categoria</dt><dd><?= htmlspecialchars($pedido['categoria_original'] ?? $pedido['categoria']) ?><?= !empty($pedido['subcategoria_original']) ? ' › ' . htmlspecialchars($pedido['subcategoria_original']) : '' ?></dd>
                    <dt>Assunto</dt><dd><?= htmlspecialchars($pedido['assunto_original'] ?? $pedido['assunto']) ?></dd>
                    <dt>Descrição</dt><dd><?= nl2br(htmlspecialchars($pedido['mensagem_original'] ?? $pedido['mensagem'])) ?></dd>
                    <dt>Local</dt><dd><?= htmlspecialchars($pedido['localizacao_original'] ?? $pedido['localizacao'] ?? '—') ?></dd>
                </dl>
            </details>
        <?php endif; ?>
        <div class="vp-janela__fim">
            <button type="button" class="adm-botao adm-botao--suave" data-vp-fechar>Cancelar</button>
            <button type="submit" class="adm-botao">Guardar</button>
        </div>
    </form>
</dialog>

<dialog class="vp-janela" id="vpDlgEncaminhar" aria-labelledby="vpDlgEncT">
    <form method="POST" data-sem-aviso>
        <input type="hidden" name="encaminhar_ocorrencia" value="1">
        <input type="hidden" name="token" value="<?= htmlspecialchars($vpToken) ?>">
        <h2 id="vpDlgEncT">Encaminhar a outra pessoa</h2>
        <p class="vp-janela__ajuda">A pessoa escolhida passa a ser a responsável. Quem tinha a ocorrência continua a vê-la, como colaborador.</p>
        <label for="vpParaId">Para quem (obrigatório)</label>
        <select name="para_id" id="vpParaId" required>
            <option value="">Escolha a pessoa</option>
            <?php $escolhido = (int)($vpValores['para_id'] ?? $devolverPara);
            foreach (['operador' => 'Assistentes operacionais', 'admin' => 'Administradores'] as $grupoTipo => $grupoNome):
                $doGrupo = array_filter($pessoasEquipa, fn($pp, $pid) => $pp['tipo'] === $grupoTipo && $pid !== (int)$adminId, ARRAY_FILTER_USE_BOTH);
                if (!$doGrupo) continue; ?>
                <optgroup label="<?= $grupoNome ?>">
                    <?php foreach ($doGrupo as $pid => $pp): ?>
                        <option value="<?= (int)$pid ?>" <?= $escolhido === $pid ? 'selected' : '' ?>><?= htmlspecialchars($pp['nome']) ?><?= $pid === $devolverPara ? ' (quem lhe enviou)' : '' ?></option>
                    <?php endforeach; ?>
                </optgroup>
            <?php endforeach; ?>
        </select>
        <label for="vpMotivo">O que é preciso fazer (obrigatório)</label>
        <textarea name="motivo" id="vpMotivo" required rows="3"><?= htmlspecialchars((string)($vpValores['motivo'] ?? '')) ?></textarea>
        <div class="vp-janela__fim">
            <button type="button" class="adm-botao adm-botao--suave" data-vp-fechar>Cancelar</button>
            <button type="submit" class="adm-botao"><i class="bi bi-send" aria-hidden="true"></i> Encaminhar</button>
        </div>
    </form>
</dialog>

<?php if (isAdminMaster()): ?>
<dialog class="vp-janela" id="vpDlgEquipa" aria-labelledby="vpDlgEquipaT">
    <form method="POST" data-sem-aviso>
        <input type="hidden" name="guardar_ocorrencia" value="1">
        <input type="hidden" name="tem_funcionarios" value="1">
        <h2 id="vpDlgEquipaT">Responsável e colaboradores</h2>
        <p class="vp-janela__ajuda">Os colaboradores também podem abrir e tratar a ocorrência. Para passar o trabalho a alguém com uma indicação, use antes «Encaminhar».</p>
        <label for="vpOperador">Responsável</label>
        <select name="operador_id" id="vpOperador">
            <option value="">Sem responsável</option>
            <?php foreach ($operadores as $op): ?><option value="<?= (int)$op['id'] ?>" <?= (int)($pedido['operador_id'] ?? 0) === (int)$op['id'] ? 'selected' : '' ?>><?= htmlspecialchars($op['nome'] ?: $op['username']) ?></option><?php endforeach; ?>
        </select>
        <fieldset>
            <legend>Colaboradores</legend>
            <div class="vp-escolhas">
                <?php foreach ($todosFuncionarios as $fu): ?>
                    <label class="vp-escolha"><input type="checkbox" name="funcionarios[]" value="<?= (int)$fu['id'] ?>" <?= in_array($fu['id'], $funcionariosDoPedido) ? 'checked' : '' ?>><span><?= htmlspecialchars($fu['nome'] ?: $fu['username']) ?></span></label>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <div class="vp-janela__fim">
            <button type="button" class="adm-botao adm-botao--suave" data-vp-fechar>Cancelar</button>
            <button type="submit" class="adm-botao">Guardar</button>
        </div>
    </form>
</dialog>
<?php endif; ?>

<dialog class="vp-janela" id="vpDlgTrabalho" aria-labelledby="vpDlgTrabT">
    <form method="POST" enctype="multipart/form-data" data-sem-aviso>
        <input type="hidden" name="registar_trabalho" value="1">
        <input type="hidden" name="token" value="<?= htmlspecialchars($vpToken) ?>">
        <h2 id="vpDlgTrabT">Registar o que foi feito</h2>
        <p class="vp-janela__ajuda">Fica no histórico com o seu nome e a data. Depois pode devolver a ocorrência a quem lha enviou.</p>
        <label for="vpTrabalho">O que foi feito (obrigatório)</label>
        <textarea name="trabalho" id="vpTrabalho" required rows="4"><?= htmlspecialchars((string)($vpValores['trabalho'] ?? '')) ?></textarea>
        <label for="vpFotos">Fotografias (opcional, até 6)</label>
        <input type="file" name="fotos[]" id="vpFotos" accept="image/jpeg,image/png,image/webp" multiple>
        <div class="vp-janela__fim">
            <button type="button" class="adm-botao adm-botao--suave" data-vp-fechar>Cancelar</button>
            <button type="submit" class="adm-botao"><i class="bi bi-check2-circle" aria-hidden="true"></i> Registar</button>
        </div>
    </form>
</dialog>

<dialog class="vp-janela" id="vpDlgMunicipe" aria-labelledby="vpDlgMunT">
    <form method="POST" data-sem-aviso>
        <h2 id="vpDlgMunT">Responder ao munícipe</h2>
        <p class="vp-janela__ajuda"><?= !empty($pedido['email']) ? 'O munícipe vê a resposta no site e recebe-a por email (' . htmlspecialchars($pedido['email']) . ').' : 'O munícipe vê a resposta quando consultar o pedido no site (não deixou email).' ?></p>
        <label for="msgInputAdmin">Resposta</label>
        <textarea id="msgInputAdmin" name="mensagem_admin" required data-texto-rico></textarea>
        <div class="vp-janela__fim">
            <button type="button" class="adm-botao adm-botao--suave" data-vp-fechar>Cancelar</button>
            <button type="submit" class="adm-botao"><i class="bi bi-send" aria-hidden="true"></i> Enviar resposta</button>
        </div>
    </form>
</dialog>

<dialog class="vp-janela" id="vpDlgEntidade" aria-labelledby="vpDlgEntT">
    <form method="POST" data-sem-aviso>
        <input type="hidden" name="enviar_email_externo" value="1">
        <h2 id="vpDlgEntT">Email a uma entidade</h2>
        <p class="vp-janela__ajuda">Por exemplo, à Câmara Municipal. O email fica registado nas mensagens desta ocorrência.</p>
        <label for="vpDest">Destinatário<?= $emailEntidadeAtual ? ' (email da competência atual)' : '' ?></label>
        <input type="email" name="destinatario_externo" id="vpDest" autocomplete="email" value="<?= htmlspecialchars((string)($vpValores['destinatario_externo'] ?? $emailEntidadeAtual)) ?>" required>
        <label for="vpAssExt">Assunto</label>
        <input type="text" name="assunto_externo" id="vpAssExt" value="<?= htmlspecialchars((string)($vpValores['assunto_externo'] ?? $pedido['assunto'])) ?>" required>
        <label for="vpCorpoExt">Mensagem</label>
        <textarea name="corpo_externo" id="vpCorpoExt" rows="5" required><?= htmlspecialchars((string)($vpValores['corpo_externo'] ?? $pedido['mensagem'])) ?></textarea>
        <div class="vp-janela__fim">
            <button type="button" class="adm-botao adm-botao--suave" data-vp-fechar>Cancelar</button>
            <button type="submit" class="adm-botao"><i class="bi bi-send" aria-hidden="true"></i> Enviar email</button>
        </div>
    </form>
</dialog>

<dialog class="vp-janela" id="vpDlgNota" aria-labelledby="vpDlgNotaT">
    <form method="POST" data-sem-aviso>
        <input type="hidden" name="nova_nota_interna" value="1">
        <h2 id="vpDlgNotaT">Nota interna</h2>
        <p class="vp-janela__ajuda">Só a equipa vê. O munícipe nunca a vê.</p>
        <label for="vpNota">Nota</label>
        <textarea name="nota_interna" id="vpNota" rows="4" required></textarea>
        <div class="vp-janela__fim">
            <button type="button" class="adm-botao adm-botao--suave" data-vp-fechar>Cancelar</button>
            <button type="submit" class="adm-botao">Guardar nota</button>
        </div>
    </form>
</dialog>

<?php if ($temCoordenadas): ?>
<link rel="stylesheet" href="https://unpkg.com/leaflet/dist/leaflet.css">
<script src="https://unpkg.com/leaflet/dist/leaflet.js"></script>
<script>
document.addEventListener("DOMContentLoaded", function () {
    const mapaDiv = document.getElementById('vpMapaOcorrencia');
    if (!mapaDiv || typeof L === 'undefined') return;
    const lat = <?= json_encode((float) $pedido['latitude']) ?>;
    const lng = <?= json_encode((float) $pedido['longitude']) ?>;
    const mapa = L.map('vpMapaOcorrencia', { scrollWheelZoom: false }).setView([lat, lng], 16);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '&copy; OpenStreetMap' }).addTo(mapa);
    L.marker([lat, lng]).addTo(mapa);
    setTimeout(function () { mapa.invalidateSize(); }, 300);
});
</script>
<?php endif; ?>

<script>
(function () {
    /* Janelas: abrir, fechar (Cancelar, Esc, clique fora) e devolver o foco ao botão que abriu */
    let quemAbriu = null;
    function abrir(id, origem) {
        const d = document.getElementById(id);
        if (!d || typeof d.showModal !== 'function') return;
        quemAbriu = origem || null;
        d.showModal();
    }
    document.querySelectorAll('[data-vp-abrir]').forEach(function (b) {
        b.addEventListener('click', function () { abrir(b.getAttribute('data-vp-abrir'), b); });
    });
    document.querySelectorAll('.vp-janela').forEach(function (d) {
        d.addEventListener('close', function () { if (quemAbriu) { quemAbriu.focus(); quemAbriu = null; } });
        d.addEventListener('click', function (e) { if (e.target === d) d.close(); });
        d.querySelectorAll('[data-vp-fechar]').forEach(function (b) { b.addEventListener('click', function () { d.close(); }); });
        const f = d.querySelector('form');
        if (f) f.addEventListener('submit', function () {
            const s = f.querySelector('button[type="submit"]');
            if (s) { s.disabled = true; s.textContent = 'A enviar…'; }
        });
    });
    const abrirLogo = <?= json_encode($vpAbrir) ?>;
    if (abrirLogo) abrir(abrirLogo, null);

    /* Histórico completo: abre por baixo do seu cartão; os outros ficam como estão */
    document.querySelectorAll('[data-vp-mais]').forEach(function (b) {
        const n = b.getAttribute('data-n');
        const extra = document.getElementById(b.getAttribute('aria-controls'));
        const cartao = b.closest('.vp-cartao');
        b.addEventListener('click', function () {
            const abrirAgora = b.getAttribute('aria-expanded') !== 'true';
            b.setAttribute('aria-expanded', abrirAgora ? 'true' : 'false');
            extra.hidden = !abrirAgora;
            cartao.classList.toggle('vp-cartao--aberto', abrirAgora);
            b.firstChild.nodeValue = abrirAgora ? 'Esconder o histórico ' : 'Ver o histórico completo (mais ' + n + ') ';
        });
    });

    /* «Ler tudo» na descrição longa */
    document.querySelectorAll('[data-vp-ler]').forEach(function (b) {
        const p = document.getElementById(b.getAttribute('aria-controls'));
        b.addEventListener('click', function () {
            const toda = p.classList.toggle('vp-descricao--toda');
            b.setAttribute('aria-expanded', toda ? 'true' : 'false');
            b.textContent = toda ? 'Ler menos' : 'Ler tudo';
        });
    });

    /* Subcategorias conforme a categoria */
    const assuntosPorCategoria = <?= json_encode($assuntosPorCategoria, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
    const subcategoriaAtual = <?= json_encode($pedido['subcategoria'] ?? '', JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
    const selCat = document.getElementById('categoriaOcorrenciaEdit');
    const selSub = document.getElementById('subcategoriaOcorrenciaEdit');
    function opcao(v, t) { const o = document.createElement('option'); o.value = v; o.textContent = t; return o; }
    function atualizarSub(manter) {
        const lista = assuntosPorCategoria[selCat.value] || [];
        selSub.replaceChildren(opcao('', 'Sem subcategoria'));
        lista.forEach(function (d) { selSub.appendChild(opcao(d, d)); });
        selSub.disabled = lista.length === 0;
        if (manter && lista.includes(subcategoriaAtual)) selSub.value = subcategoriaAtual;
    }
    if (selCat && selSub) { selCat.addEventListener('change', function () { atualizarSub(false); }); atualizarSub(true); }

    /* Conversa: avisa quando chega mensagem nova do munícipe e mostra quando está a escrever */
    const pedidoId = <?= (int)$id ?>;
    const msgMunicipeAgora = <?= (int)$nMsgMunicipe ?>;
    const novidade = document.getElementById('vpNovidade');
    const aEscrever = document.getElementById('typingStatus');
    function verMensagens() {
        fetch('../chat_fetch.php?pedido_id=' + pedidoId).then(function (r) { return r.text(); }).then(function (html) {
            const n = (html.match(/chat-msg cidadao/g) || []).length;
            if (n > msgMunicipeAgora && novidade) novidade.hidden = false;
        }).catch(function () {});
    }
    function verEscrever() {
        fetch('../typing_fetch.php?pedido_id=' + pedidoId + '&ver=admin').then(function (r) { return r.text(); }).then(function (t) {
            if (aEscrever) aEscrever.textContent = t;
        }).catch(function () {});
    }
    const caixaResposta = document.getElementById('msgInputAdmin');
    if (caixaResposta) caixaResposta.addEventListener('input', function () {
        fetch('../typing_update.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'pedido_id=' + pedidoId + '&tipo=admin' });
    });
    setInterval(verMensagens, 8000);
    setInterval(verEscrever, 3000);
})();
</script>

<?php textoRicoEditor(); ?>
<?php require_once "includes/footer.php"; ?>
