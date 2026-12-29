<?php
require_once __DIR__ . "/../includes/protecao_sessao.php";
cookieDeSessao();
if (session_status() === PHP_SESSION_NONE) session_start();
cabecalhosDeSessao();
require_once __DIR__ . "/../includes/db.php";
require_once __DIR__ . "/../includes/seguranca.php";   // limite de tentativas e nova sessão no login (09/12/2026)
if (!empty($_SESSION['dpo_user_id'])) { header("Location: index.php"); exit; }
$erro='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    $email=trim($_POST['email']??''); $password=$_POST['password']??'';
    $stmt=$pdo->prepare("SELECT * FROM dpo_utilizadores WHERE email=? AND ativo=1 LIMIT 1");
    $bloqueio=loginBloqueado($pdo,'dpo',$email); $user=false;
    if($bloqueio===''){ $stmt->execute([$email]); $user=$stmt->fetch(PDO::FETCH_ASSOC); }
    if($bloqueio==='' && $user && password_verify($password,$user['password'])){loginCerto($pdo,'dpo',$email);$_SESSION['dpo_user_id']=$user['id'];$_SESSION['dpo_user_nome']=$user['nome'];$_SESSION['dpo_user_email']=$user['email'];header("Location: index.php");exit;} else { if($bloqueio==='') loginFalhou($pdo,'dpo',$email); $erro=$bloqueio ?: "Dados de acesso inválidos."; }
}
?><!DOCTYPE html><html lang="pt"><head><meta charset="UTF-8"><title>Login DPO</title><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"><style>body{margin:0;min-height:100vh;display:grid;place-items:center;background:linear-gradient(135deg,#242A30,#11151B);font-family:Arial}.card{width:min(440px,92vw);background:white;border-radius:30px;padding:34px;box-shadow:0 30px 90px rgba(0,0,0,.28)}.logo{width:70px;height:70px;border-radius:24px;background:#242A30;color:#C8A02E;display:grid;place-items:center;font-size:34px;margin-bottom:18px}h1{margin:0 0 8px;color:#11151B}p{color:#64748b}label{display:block;font-weight:900;color:#11151B;margin:14px 0 7px}input{width:100%;box-sizing:border-box;border:1px solid #dbe4ee;background:#f8fafc;border-radius:16px;min-height:52px;padding:0 14px;font-weight:800}button{width:100%;border:0;background:#C8A02E;color:#11151B;border-radius:16px;padding:16px;margin-top:20px;font-weight:900;font-size:16px;cursor:pointer}.erro{background:#fee2e2;color:#991b1b;border-radius:15px;padding:13px;font-weight:900;margin-bottom:15px}</style></head><body><div class="card"><div class="logo"><i class="bi bi-shield"></i></div><h1>DPO / Proteção de Dados</h1><p>Área reservada e independente.</p><?php if($erro): ?><div class="erro"><?= htmlspecialchars($erro) ?></div><?php endif; ?><form method="POST"><label>Email</label><input type="email" name="email" required><label>Password</label><input type="password" name="password" required><button>Entrar</button></form></div></body></html>