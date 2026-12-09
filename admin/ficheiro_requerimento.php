<?php
/**
 * Abre um anexo de um requerimento (fotografias do Cartão de Cidadão, PDF gerado, documentos) — só com sessão no
 * backoffice e acesso aos Requerimentos. A pasta assets/docs/requerimentos/ não abre pelo site (09/12/2026).
 */
require_once "includes/auth.php";
require_once __DIR__ . "/../includes/seguranca.php";

$st = $pdo->prepare("SELECT ficheiro, nome_original FROM requerimentos_ficheiros WHERE id = ? AND requerimento_id = ?");
$st->execute([(int)($_GET['f'] ?? 0), (int)($_GET['id'] ?? 0)]);
$f = $st->fetch(PDO::FETCH_ASSOC);
if (!$f) {
    http_response_code(404);
    exit('Ficheiro não encontrado.');
}
enviarFicheiroPrivado(__DIR__ . '/../assets/docs/requerimentos/' . basename((string)$f['ficheiro']), (string)($f['nome_original'] ?: $f['ficheiro']));
