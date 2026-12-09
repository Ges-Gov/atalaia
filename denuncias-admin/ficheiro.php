<?php
/** Abre um anexo de uma denúncia — só com sessão no backoffice das denúncias (09/12/2026). */
require_once __DIR__ . "/auth.php";
require_once __DIR__ . "/../includes/seguranca.php";

$st = $pdo->prepare("SELECT ficheiro, ficheiro_original FROM denuncias_anexos WHERE id = ?");
$st->execute([(int)($_GET['a'] ?? 0)]);
$a = $st->fetch(PDO::FETCH_ASSOC);
$nome = (string)($a['ficheiro'] ?? '');
if ($nome === '') {
    http_response_code(404);
    exit('Ficheiro não encontrado.');
}
enviarFicheiroPrivado(__DIR__ . '/../uploads/denuncias/' . basename($nome), (string)($a['ficheiro_original'] ?: $nome));
