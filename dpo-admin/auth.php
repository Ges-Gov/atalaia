<?php
require_once __DIR__ . "/../includes/protecao_sessao.php";
protegerSessao();   // antes da sessão: um pedido recusado não a pode trocar por outra
cookieDeSessao();
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . "/../includes/db.php";
if (empty($_SESSION['dpo_user_id'])) { header("Location: login.php"); exit; }
$dpoUserNome = $_SESSION['dpo_user_nome'] ?? 'DPO';
$dpoUserEmail = $_SESSION['dpo_user_email'] ?? '';
?>