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

$id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM eventos WHERE id = ?");
$stmt->execute([$id]);
$evento = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$evento) {
    die("Evento não encontrado.");
}

function uploadImagemEvento($campo, $imagemAtual = '') {
    if (empty($_FILES[$campo]['name'])) {
        return $imagemAtual;
    }

    $permitidas = ['jpg', 'jpeg', 'png', 'webp'];
    $ext = extensaoImagemEnviada($_FILES[$campo], $permitidas);   // pelo conteúdo: o «.jfif» do Facebook é JPEG e grava-se como «.jpg» (07/12/2026)

    if ($ext === null) {
        avisarImagemRecusada($_FILES[$campo]);
        return $imagemAtual;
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

    if (!empty($imagemAtual) && file_exists("../assets/img/" . $imagemAtual)) {
        apagarImagemNoFim("../assets/img/" . $imagemAtual);
    }

    return $imagem;
}

// Apagar uma fotografia do álbum deste evento
if (isset($_GET['apagar_foto'])) {
    apagarImagemDaGaleria($pdo, (int)$_GET['apagar_foto']);
    header("Location: editar_evento.php?id=" . $id);
    exit;
}

$valores = $evento + ['repetir' => 'nao', 'repeticoes' => 1];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$d, $erros] = eventoFormLer($_POST);

    if ($erros) {
        $valores = array_merge($evento, $_POST, $d);
    } else {
        $imagem = uploadImagemEvento('imagem', $evento['imagem']);

        $stmt = $pdo->prepare("UPDATE eventos SET titulo = ?, descricao = ?, data_evento = ?, data_fim = ?, imagem = ?, imagem_foco_x = ?, imagem_foco_y = ?, categoria = ?, local = ?, latitude = ?, longitude = ?, inscricoes_ativas = ?, inscricoes_vagas = ?, inscricoes_abre = ?, inscricoes_ate = ? WHERE id = ?");
        $stmt->execute([$d['titulo'], $d['descricao'], $d['data_evento'], $d['data_fim'], $imagem, $d['foco_x'], $d['foco_y'], $d['categoria'],
                        $d['local'], $d['latitude'], $d['longitude'], $d['inscricoes_ativas'], $d['inscricoes_vagas'], $d['inscricoes_abre'], $d['inscricoes_ate'], $id]);

        // Fotografias -> Galeria. Se o evento já tinha álbum, é reaproveitado e o nome
        // acompanha o novo título; se não tinha e há fotos novas, é criado agora.
        $temAlbum = $pdo->prepare("SELECT id FROM galeria_albuns WHERE origem = 'evento' AND origem_id = ?");
        $temAlbum->execute([$id]);
        $albumExistente = $temAlbum->fetchColumn();

        if (!empty($_FILES['fotos']['name'][0]) || $albumExistente) {
            $albumId = albumDaOrigem($pdo, 'evento', $id, $d['titulo']);

            if (!empty($_FILES['fotos']['name'][0])) {
                [$nFotos, $errosFotos] = guardarImagensNoAlbum($pdo, $albumId, $_FILES['fotos']);
            }
        }

        // Replicar: cria NOVAS cópias futuras a partir deste evento (não altera o atual), com as mesmas perguntas extra
        try {
            eventoCriarRepeticoes($pdo, $id, $d, $imagem);
        } catch (Exception $e) {
            // data inválida: só guarda as alterações
        }

        header("Location: eventos.php");
        exit;
    }
}

$adminPageTitle = "Editar Evento";
$adminActive = "eventos";
require_once "includes/header.php";

$stmtInsc = $pdo->prepare("SELECT COUNT(*) n, COALESCE(SUM(num_pessoas),0) pessoas, SUM(visto_em IS NULL) novas FROM eventos_inscricoes WHERE evento_id = ?");
try {
    $stmtInsc->execute([$id]);
} catch (PDOException $e) {   // antes da migração 096 (sem visto_em)
    $stmtInsc = $pdo->prepare("SELECT COUNT(*) n, COALESCE(SUM(num_pessoas),0) pessoas, 0 novas FROM eventos_inscricoes WHERE evento_id = ?");
    $stmtInsc->execute([$id]);
}
$stmtCampos = $pdo->prepare("SELECT label, tipo, obrigatorio FROM eventos_campos_extra WHERE evento_id = ? ORDER BY ordem, id");
$stmtCampos->execute([$id]);

eventoFormulario($valores, $erros, 'editar', [
    'id'         => $id,
    'campos'     => $stmtCampos->fetchAll(PDO::FETCH_ASSOC),
    'inscricoes' => $stmtInsc->fetch(PDO::FETCH_ASSOC),
    'fotos'      => imagensDaOrigem($pdo, 'evento', $id),
]);

require_once "includes/footer.php";
