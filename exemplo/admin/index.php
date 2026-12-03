<?php
// Aragem Admin · index.php · Painel
// O início do admin: abrir /admin/ mostra esta página.
// É protegida como as outras: sem sessão, o so-admin.php manda para entrar.php.
//
// Por agora só confirma que o login funcionou;
//
// Disposição: painel lateral fixo (15rem) à esquerda + conteúdo à direita.
// Sem preocupações de responsividade (pensado para ecrã de computador).

require __DIR__ . '/inc/so-admin.php';

$paginaAtual = 'painel';
?>
<!DOCTYPE html>
<html lang="pt-PT">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Painel · Aragem Admin</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,700&family=IBM+Plex+Mono:wght@400;500&family=IBM+Plex+Sans:wght@400;500;600&display=swap">
  <link rel="stylesheet" href="<?= ADMIN_URL ?>css/output.css">
</head>

<body class="bg-fundo text-texto font-texto antialiased min-h-screen grid grid-cols-[15rem_1fr]">

  <?php require __DIR__ . '/inc/menu.php'; ?>

  <main class="px-10 py-10">
    <div class="max-w-6xl">
      <h1 class="font-titulo text-3xl font-bold tracking-tight">Painel</h1>
      <p class="mt-2 text-slate-600">Sessão iniciada. O conteúdo do painel vem no próximo passo.</p>
    </div>
  </main>

</body>

</html>