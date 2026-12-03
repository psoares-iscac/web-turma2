<?php
// Aragem Admin · inc/sessao.php
// Inicia a sessão do admin, separada de qualquer sessão do site público,
// e define os endereços base do admin e do site.
//
// Endereços base (as páginas estão em pastas diferentes: admin/ e admin/passo-a-passo/passoN/,
// por isso as ligações não podem ser relativas à página):
//   ADMIN_URL → endereço da pasta admin/, ex.: "/admin/"   (para ligações, CSS, redirecionamentos)
//   RAIZ_URL  → endereço da raiz do Aragem, ex.: "/"        (para as imagens em uploads/)
// Calculam-se comparando a pasta do admin no disco com a pasta onde o servidor foi arrancado
// (DOCUMENT_ROOT). Por isso o servidor tem de ser arrancado na raiz do Aragem.
//
// Sessão:
// - Nome próprio: o cookie chama-se "aragem_admin" e não "PHPSESSID".
// - Caminho limitado a ADMIN_URL: o browser só envia o cookie para páginas do admin
//   (incluindo as subpastas do passo a passo).
// - httponly: o JavaScript da página não consegue ler o cookie.

$pastaAdmin     = realpath(__DIR__ . '/..');
$pastaServidor  = realpath($_SERVER['DOCUMENT_ROOT']);
$caminhoAdmin   = str_replace('\\', '/', substr($pastaAdmin, strlen($pastaServidor))); // "\admin" no Windows → "/admin"

define('ADMIN_URL', rtrim($caminhoAdmin, '/') . '/');
define('RAIZ_URL', rtrim(str_replace('\\', '/', dirname(ADMIN_URL)), '/') . '/');

session_name('aragem_admin');
session_set_cookie_params([
    'path'     => ADMIN_URL,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();
