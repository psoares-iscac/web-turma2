<?php
// Aragem Admin · passo-a-passo/passo1/locais.php · Locais, passo 1: LISTAR E CRIAR
//
// O passo 1 tem duas páginas:
//   locais.php      → esta: lista os locais
//   local-novo.php  → formulário para criar um local
//
// Esta página:
// - Liga à base (inc/ligacao.php) dentro de try/catch: se falhar, mostra um aviso.
// - Lista todos os locais com o número de relatos de cada um:
//     LEFT JOIN  → os locais sem relatos também aparecem (com 0);
//     COUNT(r.id) e não COUNT(*) → num local sem relatos, r.id é NULL e conta 0.
// - Coordenadas do mar são opcionais (NULL): mostra-se "—".
// - Botão "+ Novo local" → local-novo.php.
// - Mensagem flash: local-novo.php guarda em $_SESSION['flash'] o texto
//   "Local … criado." e redireciona para aqui; esta página mostra-o UMA vez e apaga-o.
//
// Ainda não há editar nem apagar (passo 2).

require __DIR__ . '/../../inc/so-admin.php';

$paginaAtual = 'passo'; // acende "Passo a passo" no menu

$locais = [];
$erroBd = '';

// Mensagem deixada por outra página (PRG). Lê-se e apaga-se logo.
$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);

try {
    require __DIR__ . '/../../inc/ligacao.php';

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
  <link rel="stylesheet" href="<?= ADMIN_URL ?>css/output.css">
</head>
<body class="bg-fundo text-texto font-texto antialiased min-h-screen grid grid-cols-[15rem_1fr]">

  <?php require __DIR__ . '/../../inc/menu.php'; ?>

  <main class="px-10 py-10">
    <div class="max-w-6xl">

      <p class="text-xs uppercase tracking-widest text-slate-500"><a href="<?= ADMIN_URL ?>passo-a-passo/" class="hover:underline">Passo a passo</a> · Passo 1 · Listar e criar</p>
      <div class="flex items-center justify-between gap-4">
        <h1 class="font-titulo text-3xl font-bold tracking-tight">Locais</h1>
        <a href="local-novo.php" class="rounded bg-marca px-4 py-2 text-sm font-medium text-white hover:bg-marca-escura focus:outline-none focus-visible:ring-2 focus-visible:ring-foco focus-visible:ring-offset-2">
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
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wider text-slate-500">
              <tr>
                <th scope="col" class="px-4 py-3 font-medium">Nome</th>
                <th scope="col" class="px-4 py-3 font-medium">Código</th>
                <th scope="col" class="px-4 py-3 font-medium">Descrição</th>
                <th scope="col" class="px-4 py-3 font-medium text-right">Terra (lat, long)</th>
                <th scope="col" class="px-4 py-3 font-medium text-right">Mar (lat, long)</th>
                <th scope="col" class="px-4 py-3 font-medium text-right">Relatos</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
              <?php foreach ($locais as $local): ?>
                <tr class="hover:bg-slate-50">
                  <td class="px-4 py-3 font-medium"><?= htmlspecialchars($local['nome']) ?></td>
                  <td class="px-4 py-3 font-mono text-slate-600"><?= htmlspecialchars($local['codigo']) ?></td>
                  <td class="px-4 py-3 text-slate-600"><?= htmlspecialchars($local['descricao']) ?></td>
                  <td class="px-4 py-3 text-right font-mono">
                    <?= coordenada($local['latitude']) ?>, <?= coordenada($local['longitude']) ?>
                  </td>
                  <td class="px-4 py-3 text-right font-mono text-slate-600">
                    <?php if ($local['mar_latitude'] === null): ?>
                      —
                    <?php else: ?>
                      <?= coordenada($local['mar_latitude']) ?>, <?= coordenada($local['mar_longitude']) ?>
                    <?php endif; ?>
                  </td>
                  <td class="px-4 py-3 text-right"><?= $local['total_relatos'] ?></td>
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
