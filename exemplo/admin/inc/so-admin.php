<?php
// Aragem Admin · inc/so-admin.php
// Vai no topo de todas as páginas protegidas.
// Se o login (os dois passos) não estiver concluído, manda para entrar.php.
// (Endereço absoluto, com ADMIN_URL: a página pode estar numa subpasta do passo a passo.)

require __DIR__ . '/sessao.php';

if (empty($_SESSION['admin'])) {
    header('Location: ' . ADMIN_URL . 'entrar.php');
    exit;
}
