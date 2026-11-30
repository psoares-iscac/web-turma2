<?php
// Aragem Admin · inc/menu.php
// Painel lateral de opções, igual em todas as páginas protegidas.
//
// Antes do require, cada página diz quem é:
//   $paginaAtual = 'locais1';
//   require __DIR__ . '/inc/menu.php';
// e o menu destaca essa opção (classe diferente + aria-current="page").
// As páginas secundárias de uma fase (ex.: local-novo2.php) usam o valor da fase ('locais2').
//
// "Locais" é só o título do grupo: cada fase do CRUD tem a sua ligação.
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
        <a href="painel.php"
           class="block rounded px-3 py-2 <?= $paginaAtual === 'painel' ? $classeAtiva : $classeNormal ?>"
           <?= $paginaAtual === 'painel' ? 'aria-current="page"' : '' ?>>Painel</a>
      </li>

      <li class="mt-3">
        <span class="block px-3 pb-1 text-xs uppercase tracking-widest text-slate-500">Locais</span>
        <ul class="flex flex-col gap-1">
          <li>
            <a href="locais1.php"
               class="block rounded py-1.5 pl-6 pr-3 <?= $paginaAtual === 'locais1' ? $classeAtiva : $classeNormal ?>"
               <?= $paginaAtual === 'locais1' ? 'aria-current="page"' : '' ?>>1 · Listar</a>
          </li>
          <li>
            <a href="locais2.php"
               class="block rounded py-1.5 pl-6 pr-3 <?= $paginaAtual === 'locais2' ? $classeAtiva : $classeNormal ?>"
               <?= $paginaAtual === 'locais2' ? 'aria-current="page"' : '' ?>>2 · Criar</a>
          </li>
          <li>
            <a href="locais3.php"
               class="block rounded py-1.5 pl-6 pr-3 <?= $paginaAtual === 'locais3' ? $classeAtiva : $classeNormal ?>"
               <?= $paginaAtual === 'locais3' ? 'aria-current="page"' : '' ?>>3 · Editar</a>
          </li>
          <li>
            <a href="locais4.php"
               class="block rounded py-1.5 pl-6 pr-3 <?= $paginaAtual === 'locais4' ? $classeAtiva : $classeNormal ?>"
               <?= $paginaAtual === 'locais4' ? 'aria-current="page"' : '' ?>>4 · Apagar</a>
          </li>
          <li>
            <a href="locais5.php"
               class="block rounded py-1.5 pl-6 pr-3 <?= $paginaAtual === 'locais5' ? $classeAtiva : $classeNormal ?>"
               <?= $paginaAtual === 'locais5' ? 'aria-current="page"' : '' ?>>5 · Fotografia</a>
          </li>
          <li>
            <a href="locais6.php"
               class="block rounded py-1.5 pl-6 pr-3 <?= $paginaAtual === 'locais6' ? $classeAtiva : $classeNormal ?>"
               <?= $paginaAtual === 'locais6' ? 'aria-current="page"' : '' ?>>6 · Redimensionar</a>
          </li>
          <li>
            <a href="locais7.php"
               class="block rounded py-1.5 pl-6 pr-3 <?= $paginaAtual === 'locais7' ? $classeAtiva : $classeNormal ?>"
               <?= $paginaAtual === 'locais7' ? 'aria-current="page"' : '' ?>>7 · Galeria</a>
          </li>
          <li>
            <a href="locais8.php"
               class="block rounded py-1.5 pl-6 pr-3 <?= $paginaAtual === 'locais8' ? $classeAtiva : $classeNormal ?>"
               <?= $paginaAtual === 'locais8' ? 'aria-current="page"' : '' ?>>8 · Arquivar</a>
          </li>
        </ul>
      </li>

      <li class="mt-3"><span class="block rounded px-3 py-2 text-slate-500">Relatos <span class="text-xs">· em breve</span></span></li>
      <li><span class="block rounded px-3 py-2 text-slate-500">Utilizadores <span class="text-xs">· em breve</span></span></li>
    </ul>
  </nav>

  <!-- Terminar sessão é uma alteração: vai por POST, não por link -->
  <form action="sair.php" method="post" class="px-3 py-4 border-t border-escuro-realce">
    <button type="submit" class="w-full rounded px-3 py-2 text-left text-sm text-slate-300 hover:bg-escuro-realce hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-foco">
      Terminar sessão
    </button>
  </form>

</aside>
