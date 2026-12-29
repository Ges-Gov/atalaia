<?php
if (session_status() === PHP_SESSION_NONE) {
    require_once __DIR__ . '/protecao_sessao.php'; cookieDeSessao();   // 29/12/2026
    session_start();
}

if (!isset($_SESSION['cidadao_id'])) {
    header("Location: /cidadao-login.php");
    exit;
}