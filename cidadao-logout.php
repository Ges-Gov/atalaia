<?php
require_once __DIR__ . '/includes/protecao_sessao.php'; cookieDeSessao();   // 29/12/2026
session_start();
unset($_SESSION['cidadao_id']);
unset($_SESSION['cidadao_nome']);

header("Location: cidadao-login.php");
exit;