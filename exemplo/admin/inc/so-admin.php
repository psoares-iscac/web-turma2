<?php
// Aragem Admin · inc/so-admin.php
// Vai no topo de todas as páginas protegidas.
// Se o login (os dois passos) não estiver concluído, manda para entrar.php.

require __DIR__ . '/sessao.php';

if (empty($_SESSION['admin'])) {
    header('Location: entrar.php');
    exit;
}
