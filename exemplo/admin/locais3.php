<?php
// Aragem Admin · locais3.php · Locais, fase 3: EDITAR
//
// Em relação a locais2.php:
// - Coluna "Ações" com uma ligação "Editar" em cada linha → local-editar3.php?id=…
//   (o id vai no endereço porque abrir a página de edição é só LER: é um GET).
// - A mensagem flash também pode vir de local-editar3.php ("Local … atualizado.").
//
// Das fases anteriores (mantém-se):
// - "+ Novo local" → local-novo3.php; mensagem flash lida e apagada logo.
// - LEFT JOIN + COUNT(r.id): os locais sem relatos também aparecem (com 0).
// - Coordenadas do mar são opcionais (NULL): mostra-se "—".
//
// Ainda não há apagar (fase 4).

require __DIR__ . '/inc/so-admin.php';

$paginaAtual = 'locais3';

$locais = [];
$erroBd = '';

// Mensagem deixada por outra página (PRG). Lê-se e apaga-se logo.
$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);

try {
    require __DIR__ . '/inc/ligacao.php';

    $sql = 'SELECT l.id, l.codigo, l.nome, l.descricao,
                   l.latitude, l.longitude, l.mar_latitude, l.mar_longitude,
                   COUNT(r.id) AS total_relatos
            FROM locais l
            LEFT JOIN relatos r ON r.local_id = l.id
            GROUP BY l.id
            ORDER BY l.nome';
    $locais = $bd->query($sql)->fetchAll();
} catch (RuntimeException | PDOException $e) {
    $erroBd = 'Não foi possível ler a base de dados. ' . $e->getMessage();
}

// Coordenada com 2 casas decimais e vírgula; NULL → travessão.
function coordenada(?float $valor): string
{
    return $valor === null ? '—' : number_format($valor, 2, ',', '');
}
?>
<!DOCTYPE html>
<html lang="pt-PT">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Locais · Aragem Admin</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,700&family=IBM+Plex+Mono:wght@400;500&family=IBM+Plex+Sans:wght@400;500;600&display=swap">
  <link rel="stylesheet" href="css/output.css">
</head>
<body class="bg-fundo text-texto font-texto antialiased min-h-screen grid grid-cols-[15rem_1fr]">

  <?php require __DIR__ . '/inc/menu.php'; ?>

  <main class="px-10 py-10">
    <div class="max-w-6xl">

      <p class="text-xs uppercase tracking-widest text-slate-500">Fase 3 · Editar</p>
      <div class="flex items-center justify-between gap-4">
        <h1 class="font-titulo text-3xl font-bold tracking-tight">Locais</h1>
        <a href="local-novo3.php" class="rounded bg-marca px-4 py-2 text-sm font-medium text-white hover:bg-marca-escura focus:outline-none focus-visible:ring-2 focus-visible:ring-foco focus-visible:ring-offset-2">
          + Novo local
        </a>
      </div>

      <?php if ($flash !== ''): ?>
        <p class="mt-6 rounded border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">
          <?= htmlspecialchars($flash) ?>
        </p>
      <?php endif; ?>

      <?php if ($erroBd !== ''): ?>
        <p class="mt-6 rounded border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
          <?= htmlspecialchars($erroBd) ?>
        </p>

      <?php elseif (count($locais) === 0): ?>
        <p class="mt-6 text-slate-600">Ainda não há locais.</p>

      <?php else: ?>
        <p class="mt-1 text-slate-600"><?= count($locais) ?> locais</p>

        <div class="mt-6 overflow-hidden rounded-lg border border-slate-200 bg-white">
          <table class="w-full text-sm">
            <thead class="whitespace-nowrap bg-slate-50 text-left text-xs uppercase tracking-wider text-slate-500">
              <tr>
                <th scope="col" class="px-4 py-3 font-medium">Nome</th>
                <th scope="col" class="px-4 py-3 font-medium">Código</th>
                <th scope="col" class="px-4 py-3 font-medium">Descrição</th>
                <th scope="col" class="px-4 py-3 font-medium text-right">Terra (lat, long)</th>
                <th scope="col" class="px-4 py-3 font-medium text-right">Mar (lat, long)</th>
                <th scope="col" class="px-4 py-3 font-medium text-right">Relatos</th>
                <th scope="col" class="px-4 py-3 font-medium"><span class="sr-only">Ações</span></th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
              <?php foreach ($locais as $local): ?>
                <tr class="hover:bg-slate-50">
                  <td class="px-4 py-3 font-medium"><?= htmlspecialchars($local['nome']) ?></td>
                  <td class="px-4 py-3 font-mono text-slate-600"><?= htmlspecialchars($local['codigo']) ?></td>
                  <td class="px-4 py-3 text-slate-600"><?= htmlspecialchars($local['descricao']) ?></td>
                  <td class="whitespace-nowrap px-4 py-3 text-right font-mono">
                    <?= coordenada($local['latitude']) ?>, <?= coordenada($local['longitude']) ?>
                  </td>
                  <td class="whitespace-nowrap px-4 py-3 text-right font-mono text-slate-600">
                    <?php if ($local['mar_latitude'] === null): ?>
                      —
                    <?php else: ?>
                      <?= coordenada($local['mar_latitude']) ?>, <?= coordenada($local['mar_longitude']) ?>
                    <?php endif; ?>
                  </td>
                  <td class="px-4 py-3 text-right"><?= $local['total_relatos'] ?></td>
                  <td class="px-4 py-3 text-right">
                    <a href="local-editar3.php?id=<?= $local['id'] ?>" class="text-marca hover:underline">
                      Editar<span class="sr-only"> <?= htmlspecialchars($local['nome']) ?></span>
                    </a>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>

    </div>
  </main>

</body>
</html>
