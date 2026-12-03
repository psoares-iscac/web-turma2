<?php
// Aragem Admin · passo-a-passo/index.php · Passo a passo
//
// Lista dos passos do CRUD de Locais, para a aula.
// Cada passo está numa pasta própria (passo1/, passo2/, …) e é uma versão completa e a
// funcionar. Os ficheiros não têm números no nome: o número é o da pasta.
// Os passos que ainda não existem aparecem a cinzento.

require __DIR__ . '/../inc/so-admin.php';

$paginaAtual = 'passo';

// Lista dos passos: título, o que se aprende, e a página de entrada (null = ainda não existe).
$passos = [
    1 => ['Listar e criar',  'SELECT com LEFT JOIN e COUNT · formulário, validação, INSERT · PRG', 'locais.php'],
    2 => ['Editar e apagar', 'criar e editar na mesma página · UPDATE · 404 · DELETE · FOREIGN KEY · <dialog>', 'locais.php'],
    3 => ['Fotografia',      'upload · $_FILES · tipo real com getimagesize · GD: versão grande e miniatura · EXIF', 'locais.php'],
    4 => ['Galeria',         'tabela fotos (1:N) · capa com CHECK e índice parcial · uma ou várias de uma vez · transações', 'galeria.php'],
    5 => ['Arquivar',        'soft delete · coluna arquivado_em · IS NULL · uma lista, arquivados no fim', 'locais.php'],
];
?>
<!DOCTYPE html>
<html lang="pt-PT">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Passo a passo · Aragem Admin</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,700&family=IBM+Plex+Mono:wght@400;500&family=IBM+Plex+Sans:wght@400;500;600&display=swap">
  <link rel="stylesheet" href="<?= ADMIN_URL ?>css/output.css">
</head>
<body class="bg-fundo text-texto font-texto antialiased min-h-screen grid grid-cols-[15rem_1fr]">

  <?php require __DIR__ . '/../inc/menu.php'; ?>

  <main class="px-10 py-10">
    <div class="max-w-4xl">

      <p class="text-xs uppercase tracking-widest text-slate-500">Para a aula</p>
      <h1 class="font-titulo text-3xl font-bold tracking-tight">Passo a passo · Locais</h1>
      <p class="mt-2 text-slate-600">
        Cada passo é uma versão completa e a funcionar. O seguinte acrescenta uma coisa.
      </p>

      <ol class="mt-8 grid grid-cols-2 gap-4">
        <?php foreach ($passos as $numero => [$titulo, $conteudos, $pagina]): ?>
          <li>
            <?php if ($pagina !== null): ?>
              <a href="passo<?= $numero ?>/<?= $pagina ?>"
                 class="block h-full rounded-lg border border-slate-200 bg-white p-4 hover:border-marca focus:outline-none focus-visible:ring-2 focus-visible:ring-foco">
                <span class="block font-titulo text-lg font-bold"><?= $numero ?> · <?= htmlspecialchars($titulo) ?></span>
                <span class="mt-1 block text-sm text-slate-600"><?= htmlspecialchars($conteudos) ?></span>
                <span class="mt-2 block text-sm text-marca">Abrir →</span>
              </a>
            <?php else: ?>
              <div class="h-full rounded-lg border border-dashed border-slate-300 p-4 text-slate-400">
                <span class="block font-titulo text-lg font-bold"><?= $numero ?> · <?= htmlspecialchars($titulo) ?></span>
                <span class="mt-1 block text-sm"><?= htmlspecialchars($conteudos) ?></span>
                <span class="mt-2 block text-sm">A seguir</span>
              </div>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ol>

    </div>
  </main>

</body>
</html>
