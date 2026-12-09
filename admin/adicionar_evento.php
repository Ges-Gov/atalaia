<?php
require_once __DIR__ . "/../includes/imagem_upload.php";
require_once "includes/auth.php";
require_once "../includes/db.php";
require_once "../includes/galeria.php";
require_once "../includes/categorias.php";
require_once "../includes/eventos_campos.php";
require_once "includes/evento_formulario.php";

$errosFotos = [];
$erros = [];
$valores = ['repetir' => 'nao', 'repeticoes' => 1, 'foco_x' => 50, 'foco_y' => 50];

function uploadImagemEvento($campo) {
    if (empty($_FILES[$campo]['name'])) {
        return null;
    }

    $permitidas = ['jpg', 'jpeg', 'png', 'webp'];
    $ext = extensaoImagemEnviada($_FILES[$campo], $permitidas);   // pelo conteúdo: o «.jfif» do Facebook é JPEG e grava-se como «.jpg» (07/12/2026)

    if ($ext === null) {
        avisarImagemRecusada($_FILES[$campo]);
        return null;
    }

    if (!is_dir("../assets/img")) {
        mkdir("../assets/img", 0777, true);
    }

    $base = pathinfo($_FILES[$campo]['name'], PATHINFO_FILENAME);
    $base = preg_replace('/[^a-zA-Z0-9\-_]/', '-', $base);
    $base = trim($base, '-');

    if ($base === '') {
        $base = 'evento';
    }

    $imagem = 'evento-' . $base . '-' . time() . '.' . $ext;
    move_uploaded_file($_FILES[$campo]['tmp_name'], "../assets/img/" . $imagem);

    return $imagem;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$d, $erros] = eventoFormLer($_POST);

    if ($erros) {
        // volta tudo o que foi escrito (as imagens têm de ser escolhidas outra vez: o browser não as guarda)
        $valores = array_merge($_POST, $d, ['descricao' => $d['descricao']]);
    } else {
        $imagem = uploadImagemEvento('imagem');

        $stmt = $pdo->prepare("INSERT INTO eventos (titulo, descricao, data_evento, data_fim, imagem, imagem_foco_x, imagem_foco_y, categoria, local, latitude, longitude, inscricoes_ativas, inscricoes_vagas, inscricoes_abre, inscricoes_ate) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$d['titulo'], $d['descricao'], $d['data_evento'], $d['data_fim'], $imagem, $d['foco_x'], $d['foco_y'], $d['categoria'],
                        $d['local'], $d['latitude'], $d['longitude'], $d['inscricoes_ativas'], $d['inscricoes_vagas'], $d['inscricoes_abre'], $d['inscricoes_ate']]);
        $eventoId = (int)$pdo->lastInsertId();

        // Perguntas extra da inscrição, criadas já nesta página: campo_extra[n][label|tipo|opcoes|obrigatorio].
        // Uma «escolha» sem opções fica como texto curto (corrige-se depois em «Mudar as perguntas extra»).
        $insCampo = $pdo->prepare("INSERT INTO eventos_campos_extra (evento_id, label, tipo, opcoes, obrigatorio, ordem) VALUES (?, ?, ?, ?, ?, ?)");
        $ordemCampo = 1;
        foreach ((array)($_POST['campo_extra'] ?? []) as $linha) {
            if (!is_array($linha)) continue;
            [$label, $tipo, $opcoes, $erroCampo] = eventoCampoDefinicao($linha['label'] ?? '', $linha['tipo'] ?? '', $linha['opcoes'] ?? '');
            if ($label === '') continue;
            if ($erroCampo) $tipo = 'texto';
            $insCampo->execute([$eventoId, $label, $tipo, $opcoes, isset($linha['obrigatorio']) ? 1 : 0, $ordemCampo++]);
        }

        // Fotografias -> Galeria, num álbum com o título do evento (ligado ao evento base; as repetições partilham-no).
        if (!empty($_FILES['fotos']['name'][0])) {
            $albumId = albumDaOrigem($pdo, 'evento', $eventoId, $d['titulo']);
            [$nFotos, $errosFotos] = guardarImagensNoAlbum($pdo, $albumId, $_FILES['fotos']);
        }

        // Repetições: cópias reais do evento (todas as datas deslocadas), com as mesmas perguntas extra.
        try {
            eventoCriarRepeticoes($pdo, $eventoId, $d, $imagem);
        } catch (Exception $e) {
            // data inválida: fica só o evento base
        }

        header("Location: eventos.php?fb_novo=" . $eventoId);
        exit;
    }
}

$adminPageTitle = "Adicionar Evento";
$adminActive = "eventos";
require_once "includes/header.php";

eventoFormulario($valores, $erros, 'novo');

require_once "includes/footer.php";
