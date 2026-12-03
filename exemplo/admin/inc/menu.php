<?php
// Aragem Admin · inc/menu.php
// Painel lateral de opções, igual em todas as páginas protegidas.
//
// Antes do require, cada página diz quem é:
//   $paginaAtual = 'locais';
//   require __DIR__ . '/inc/menu.php';
// e o menu destaca essa opção (classe diferente + aria-current="page").
//   'painel' → Painel · 'locais' → Locais (locais.php, local.php e galeria.php)
//   'passo'  → Passo a passo (a página com a lista e todas as páginas dos passos)
//
// As ligações usam ADMIN_URL (definido em inc/sessao.php) porque o menu aparece em
// páginas de pastas diferentes: admin/ e admin/passo-a-passo/passoN/.
// As opções que ainda não têm página aparecem a cinzento, sem ligação.

$paginaAtual = $paginaAtual ?? '';

$classeAtiva  = 'bg-escuro-realce text-white font-medium';
$classeNormal = 'text-slate-300 hover:bg-escuro-realce hover:text-white';
?>
<aside class="sticky top-0 h-screen bg-escuro text-white flex flex-col">

  <div class="px-5 py-5 border-b border-escuro-realce">
    <span class="block font-titulo text-2xl font-bold tracking-tight">Aragem</span>
    <span class="block text-xs uppercase tracking-widest text-slate-400">administração</span>
  </div>

  <nav aria-label="Administração" class="flex-1 overflow-y-auto px-3 py-4">
    <ul class="flex flex-col gap-1 text-sm">
      <li>
        <a href="<?= ADMIN_URL ?>"
           class="block rounded px-3 py-2 <?= $paginaAtual === 'painel' ? $classeAtiva : $classeNormal ?>"
           <?= $paginaAtual === 'painel' ? 'aria-current="page"' : '' ?>>Painel</a>
      </li>
      <li>
        <a href="<?= ADMIN_URL ?>locais.php"
           class="block rounded px-3 py-2 <?= $paginaAtual === 'locais' ? $classeAtiva : $classeNormal ?>"
           <?= $paginaAtual === 'locais' ? 'aria-current="page"' : '' ?>>Locais</a>
      </li>
      <li><span class="block rounded px-3 py-2 text-slate-500">Relatos <span class="text-xs">· em breve</span></span></li>
      <li><span class="block rounded px-3 py-2 text-slate-500">Utilizadores <span class="text-xs">· em breve</span></span></li>

      <li class="mt-3 border-t border-escuro-realce pt-3">
        <a href="<?= ADMIN_URL ?>passo-a-passo/"
           class="block rounded px-3 py-2 <?= $paginaAtual === 'passo' ? $classeAtiva : $classeNormal ?>"
           <?= $paginaAtual === 'passo' ? 'aria-current="page"' : '' ?>>Passo a passo</a>
      </li>
    </ul>
  </nav>

  <!-- Terminar sessão é uma alteração: vai por POST, não por link -->
  <form action="<?= ADMIN_URL ?>sair.php" method="post" class="px-3 py-4 border-t border-escuro-realce">
    <button type="submit" class="w-full rounded px-3 py-2 text-left text-sm text-slate-300 hover:bg-escuro-realce hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-foco">
      Terminar sessão
    </button>
  </form>

</aside>
