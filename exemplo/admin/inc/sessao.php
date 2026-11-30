<?php
// Aragem Admin · inc/sessao.php
// Inicia a sessão do admin, separada de qualquer sessão do site público.
//
// - Nome próprio: o cookie chama-se "aragem_admin" e não "PHPSESSID".
// - Caminho limitado: o browser só envia o cookie para páginas dentro de admin/.
//   (dirname do script atual, ex.: /admin/entrar.php -> /admin)
// - httponly: o JavaScript da página não consegue ler o cookie.

session_name('aragem_admin');
session_set_cookie_params([
    'path'     => rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();
