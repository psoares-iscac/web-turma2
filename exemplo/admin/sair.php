<?php
// Aragem Admin · sair.php
// Termina a sessão. Só aceita POST (botão "Terminar sessão" do painel).

require __DIR__ . '/inc/sessao.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . ADMIN_URL); // o painel é o index.php
    exit;
}

// Esvaziar a sessão, apagar o cookie e destruir a sessão no servidor.
$_SESSION = [];
$p = session_get_cookie_params();
setcookie(session_name(), '', time() - 3600, $p['path']);
session_destroy();

header('Location: entrar.php?saiu=1');
exit;
