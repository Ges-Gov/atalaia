<?php
/**
 * Abre uma fotografia enviada com uma ocorrência — só com sessão no backoffice e acesso às Ocorrências (o operador
 * só as das ocorrências que trata). As fotografias pedido_* em assets/img/ não abrem pelo site (09/12/2026).
 */
require_once "includes/auth.php";
require_once __DIR__ . "/../includes/seguranca.php";

$st = $pdo->prepare("SELECT i.imagem, p.id, p.operador_id FROM pedidos_imagens i JOIN pedidos_junta p ON p.id = i.pedido_id WHERE i.id = ?");
$st->execute([(int)($_GET['img'] ?? 0)]);
$f = $st->fetch(PDO::FETCH_ASSOC);
if (!$f || !adminPodeTratarPedido($pdo, $f)) {
    http_response_code(404);
    exit('Ficheiro não encontrado.');
}
enviarFicheiroPrivado(__DIR__ . '/../assets/img/' . basename((string)$f['imagem']), basename((string)$f['imagem']));
