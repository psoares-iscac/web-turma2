<?php
// Aragem Admin · locais.php · Locais (versão final)
//
// Junta o que se fez nos passos 1 a 5. Os Locais têm três páginas e um ficheiro de funções:
//   locais.php     → esta: lista + ações da lista (apagar, arquivar, reativar)
//   local.php      → criar e editar os dados de um local
//   galeria.php    → as fotografias de cada local (o passo 4): carregar uma ou várias, capa, apagar
//   inc/fotos.php  → funções das fotografias (usadas pela galeria e por esta página)
// Nesta lista, a miniatura da capa e o número de fotografias levam à galeria do local.
//
// Esta página, de cima a baixo:
//   1. Ligar à base.
//   2. Ações (POST, com o campo "acao") → mensagem na sessão → PRG:
//        arquivar  → arquivado_em = data e hora atuais (sem confirmação: desfaz-se)
//        reativar  → arquivado_em = NULL
//        apagar    → DELETE, só para locais SEM relatos (com confirmação <dialog>: é definitivo)
//   3. Mostrar (GET): uma só lista, com os ativos primeiro e os arquivados no fim, a cinzento.
//
// Apagar um local:
//   - a FOREIGN KEY dos relatos recusa-o se tiver relatos (PRAGMA foreign_keys = ON);
//   - as linhas das fotografias vão com ele (fotos.local_id … ON DELETE CASCADE);
//   - os FICHEIROS das fotografias apaga-os o PHP, depois de o DELETE correr bem
//     (a base não sabe que os ficheiros existem).
//   Para locais com relatos, a alternativa é arquivar.
//
// Base de dados: precisa da tabela fotos (php bd/criar-fotos.php)
// e da coluna locais.arquivado_em (php bd/criar-arquivo.php).

require __DIR__ . '/inc/so-admin.php';
require __DIR__ . '/inc/fotos.php';

$paginaAtual = 'locais'; // acende "Locais" no menu

$fotosUrl = RAIZ_URL . 'uploads/fotos/'; // no browser


// =============================================================================
// 1. LIGAR À BASE
// =============================================================================

$erroBd = '';
$locais = [];

try {
    require __DIR__ . '/inc/ligacao.php';
} catch (RuntimeException $e) {
    $erroBd = $e->getMessage(); // a base não existe
}


// =============================================================================
// 2. AÇÕES (POST) · no fim, sempre PRG: voltar a esta página em GET
// =============================================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $erroBd === '') {
    $acao = $_POST['acao'] ?? '';
    $id   = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    try {
        // O nome, para as mensagens (e para saber se o local existe).
        $local = false;
        if ($id !== false) {
            $consulta = $bd->prepare('SELECT nome FROM locais WHERE id = :id');
            $consulta->execute(['id' => $id]);
            $local = $consulta->fetch();
        }

        if ($local === false) {
            $_SESSION['flash_erro'] = 'Local não encontrado. Pode já ter sido apagado.';

        // --- Arquivar ---
        } elseif ($acao === 'arquivar') {
            // "AND arquivado_em IS NULL": se já estava arquivado, não substitui a data.
            $consulta = $bd->prepare("UPDATE locais SET arquivado_em = datetime('now', 'localtime')
                                      WHERE id = :id AND arquivado_em IS NULL");
            $consulta->execute(['id' => $id]);
            if ($consulta->rowCount() === 1) {
                $_SESSION['flash'] = 'Local "' . $local['nome'] . '" arquivado. Deixa de aparecer no site.';
            } else {
                $_SESSION['flash_erro'] = 'O local "' . $local['nome'] . '" já estava arquivado.';
            }

        // --- Reativar ---
        } elseif ($acao === 'reativar') {
            $consulta = $bd->prepare('UPDATE locais SET arquivado_em = NULL
                                      WHERE id = :id AND arquivado_em IS NOT NULL');
            $consulta->execute(['id' => $id]);
            if ($consulta->rowCount() === 1) {
                $_SESSION['flash'] = 'Local "' . $local['nome'] . '" reativado. Volta a aparecer no site.';
            } else {
                $_SESSION['flash_erro'] = 'O local "' . $local['nome'] . '" já estava ativo.';
            }

        // --- Apagar ---
        } elseif ($acao === 'apagar') {
            // Os ids das fotografias, ANTES de apagar: depois do DELETE as linhas já não existem
            // (vão com o local, pelo ON DELETE CASCADE) e não se saberia que ficheiros apagar.
            $consulta = $bd->prepare('SELECT id FROM fotos WHERE local_id = :id');
            $consulta->execute(['id' => $id]);
            $idsFotos = $consulta->fetchAll(PDO::FETCH_COLUMN); // só a 1.ª coluna: [3, 7, 8]

            try {
                $consulta = $bd->prepare('DELETE FROM locais WHERE id = :id');
                $consulta->execute(['id' => $id]);

                // Só chega aqui se o DELETE correu bem: agora os ficheiros.
                foreach ($idsFotos as $idFoto) {
                    apagarFicheirosFoto($idFoto);
                }
                $_SESSION['flash'] = 'Local "' . $local['nome'] . '" apagado'
                                   . (count($idsFotos) > 0 ? ', com ' . count($idsFotos) . ' fotografia(s).' : '.');
            } catch (PDOException $e) {
                // 23000 = violação de uma restrição; aqui é a FOREIGN KEY: o local tem relatos.
                if ($e->getCode() !== '23000') {
                    throw $e; // outro erro: vai para o catch de fora
                }
                $_SESSION['flash_erro'] = 'Não é possível apagar "' . $local['nome'] . '": tem relatos associados. Pode arquivá-lo.';
            }
        }
    } catch (PDOException $e) {
        $_SESSION['flash_erro'] = 'Erro na base de dados. ' . $e->getMessage();
    }

    header('Location: locais.php');
    exit;
}


// =============================================================================
// 3. MOSTRAR (GET)
// =============================================================================

$flash     = $_SESSION['flash'] ?? '';
$flashErro = $_SESSION['flash_erro'] ?? '';
unset($_SESSION['flash'], $_SESSION['flash_erro']);

$totais = ['ativos' => 0, 'arquivados' => 0];

if ($erroBd === '') {
    try {
        // Cada local com: número de relatos, número de fotografias e id da capa (NULL se não tiver).
        // Subconsultas (e não JOINs): dois LEFT JOIN (relatos e fotos) multiplicavam as contagens.
        // Ordem: os ativos primeiro (arquivado_em IS NOT NULL vale 0), depois os arquivados (1).
        $locais = $bd->query('SELECT l.id, l.codigo, l.nome, l.descricao,
                                     l.latitude, l.longitude, l.mar_latitude, l.mar_longitude, l.arquivado_em,
                                     (SELECT COUNT(*) FROM relatos r WHERE r.local_id = l.id) AS total_relatos,
                                     (SELECT COUNT(*) FROM fotos f WHERE f.local_id = l.id)   AS total_fotos,
                                     (SELECT f.id FROM fotos f WHERE f.local_id = l.id AND f.capa = 1) AS capa_id
                              FROM locais l
                              ORDER BY l.arquivado_em IS NOT NULL, l.nome')->fetchAll();

        $totais = $bd->query('SELECT COALESCE(SUM(arquivado_em IS NULL), 0)     AS ativos,
                                     COALESCE(SUM(arquivado_em IS NOT NULL), 0) AS arquivados
                              FROM locais')->fetch();
    } catch (PDOException $e) {
        if (str_contains($e->getMessage(), 'no such table: fotos')) {
            $erroBd = 'A tabela fotos ainda não existe. Na raiz do Aragem, corra: php bd/criar-fotos.php';
        } elseif (str_contains($e->getMessage(), 'no such column') && str_contains($e->getMessage(), 'arquivado_em')) {
            $erroBd = 'A coluna arquivado_em ainda não existe. Na raiz do Aragem, corra: php bd/criar-arquivo.php';
        } else {
            $erroBd = 'Não foi possível ler a base de dados. ' . $e->getMessage();
        }
    }
}

// Coordenada com 2 casas decimais e vírgula; NULL → travessão.
function coordenada(?float $valor): string
{
    return $valor === null ? '—' : number_format($valor, 2, ',', '');
}

$jaMostrouSeparador = false; // para escrever a linha "Arquivados" uma só vez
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

  <?php require __DIR__ . '/inc/menu.php'; ?>

  <main class="px-10 py-10">
    <div class="max-w-6xl">

      <div class="flex items-center justify-between gap-4">
        <h1 class="font-titulo text-3xl font-bold tracking-tight">Locais</h1>
        <a href="local.php" class="rounded bg-marca px-4 py-2 text-sm font-medium text-white hover:bg-marca-escura focus:outline-none focus-visible:ring-2 focus-visible:ring-foco focus-visible:ring-offset-2">
          + Novo local
        </a>
      </div>
      <?php if ($erroBd === ''): ?>
        <p class="mt-1 text-slate-600">
          <?= $totais['ativos'] ?> <?= $totais['ativos'] == 1 ? 'ativo' : 'ativos' ?> ·
          <?= $totais['arquivados'] ?> <?= $totais['arquivados'] == 1 ? 'arquivado' : 'arquivados' ?>
          <span class="text-slate-400">— os arquivados não aparecem no site, mas não foram apagados.</span>
        </p>
      <?php endif; ?>

      <?php if ($flash !== ''): ?>
        <p class="mt-6 rounded border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">
          <?= htmlspecialchars($flash) ?>
        </p>
      <?php endif; ?>
      <?php if ($flashErro !== ''): ?>
        <p class="mt-6 rounded border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
          <?= htmlspecialchars($flashErro) ?>
        </p>
      <?php endif; ?>
      <?php if ($erroBd !== ''): ?>
        <p class="mt-6 rounded border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
          <?= htmlspecialchars($erroBd) ?>
        </p>

      <?php elseif (count($locais) === 0): ?>
        <p class="mt-6 text-slate-600">Ainda não há locais.</p>

      <?php else: ?>
        <!-- overflow-x-auto: se a tabela não couber, ganha barra de deslocamento -->
        <div class="mt-6 overflow-x-auto rounded-lg border border-slate-200 bg-white">
          <table class="w-full text-sm">
            <thead class="whitespace-nowrap bg-slate-50 text-left text-xs uppercase tracking-wider text-slate-500">
              <tr>
                <th scope="col" class="px-3 py-3 font-medium"><span class="sr-only">Capa</span></th>
                <th scope="col" class="px-3 py-3 font-medium">Nome</th>
                <th scope="col" class="px-3 py-3 font-medium">Código</th>
                <th scope="col" class="px-3 py-3 font-medium text-right">Terra (lat, long)</th>
                <th scope="col" class="px-3 py-3 font-medium text-right">Mar (lat, long)</th>
                <th scope="col" class="px-3 py-3 font-medium text-right">Relatos</th>
                <th scope="col" class="px-3 py-3 font-medium text-right">Fotos</th>
                <th scope="col" class="px-3 py-3 font-medium"><span class="sr-only">Ações</span></th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
              <?php foreach ($locais as $local): ?>
                <?php
                  $arquivado  = ($local['arquivado_em'] !== null);
                  $comRelatos = ((int) $local['total_relatos'] > 0);
                ?>

                <?php if ($arquivado && !$jaMostrouSeparador): ?>
                  <?php $jaMostrouSeparador = true; ?>
                  <tr class="bg-slate-50">
                    <th scope="colgroup" colspan="8" class="px-3 py-2 text-left text-xs font-medium uppercase tracking-wider text-slate-500">
                      Arquivados
                    </th>
                  </tr>
                <?php endif; ?>

                <tr class="<?= $arquivado ? 'text-slate-400' : 'hover:bg-slate-50' ?>">
                  <td class="py-2 pl-3">
                    <!-- A miniatura da capa leva à galeria do local -->
                    <a href="galeria.php?id=<?= $local['id'] ?>" class="block" title="Fotografias de <?= htmlspecialchars($local['nome']) ?>">
                      <?php if ($local['capa_id'] !== null): ?>
                        <img src="<?= $fotosUrl . $local['capa_id'] ?>-mini.jpg" alt="" class="h-10 w-14 max-w-none rounded object-cover <?= $arquivado ? 'opacity-50' : '' ?>">
                      <?php else: ?>
                        <div class="h-10 w-14 rounded bg-slate-100" title="Sem fotografias"></div>
                      <?php endif; ?>
                    </a>
                  </td>
                  <td class="px-3 py-3">
                    <span class="font-medium"><?= htmlspecialchars($local['nome']) ?></span>
                    <span class="block text-xs <?= $arquivado ? '' : 'text-slate-500' ?>">
                      <?= $arquivado ? 'Arquivado a ' . date('d/m/Y', strtotime($local['arquivado_em'])) : htmlspecialchars($local['descricao']) ?>
                    </span>
                  </td>
                  <td class="px-3 py-3 font-mono <?= $arquivado ? '' : 'text-slate-600' ?>"><?= htmlspecialchars($local['codigo']) ?></td>
                  <td class="whitespace-nowrap px-3 py-3 text-right font-mono">
                    <?= coordenada($local['latitude']) ?>, <?= coordenada($local['longitude']) ?>
                  </td>
                  <td class="whitespace-nowrap px-3 py-3 text-right font-mono <?= $arquivado ? '' : 'text-slate-600' ?>">
                    <?= $local['mar_latitude'] === null ? '—' : coordenada($local['mar_latitude']) . ', ' . coordenada($local['mar_longitude']) ?>
                  </td>
                  <td class="px-3 py-3 text-right"><?= $local['total_relatos'] ?></td>
                  <td class="px-3 py-3 text-right">
                    <a href="galeria.php?id=<?= $local['id'] ?>" class="text-marca hover:underline">
                      <?= $local['total_fotos'] ?><span class="sr-only"> fotografias de <?= htmlspecialchars($local['nome']) ?></span>
                    </a>
                  </td>
                  <td class="whitespace-nowrap px-3 py-3">
                    <div class="flex items-center justify-end gap-4">
                      <a href="local.php?id=<?= $local['id'] ?>" class="text-marca hover:underline">
                        Editar<span class="sr-only"> <?= htmlspecialchars($local['nome']) ?></span>
                      </a>

                      <!-- Arquivar / Reativar: sem confirmação, desfaz-se com um clique -->
                      <form action="locais.php" method="post" class="w-16 text-left">
                        <input type="hidden" name="acao" value="<?= $arquivado ? 'reativar' : 'arquivar' ?>">
                        <input type="hidden" name="id" value="<?= $local['id'] ?>">
                        <button type="submit" class="text-marca hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-foco">
                          <?= $arquivado ? 'Reativar' : 'Arquivar' ?><span class="sr-only"> <?= htmlspecialchars($local['nome']) ?></span>
                        </button>
                      </form>

                      <!-- Apagar: só sem relatos; com confirmação (é definitivo) -->
                      <div class="w-14 text-left">
                        <?php if (!$comRelatos): ?>
                          <form action="locais.php" method="post" data-apagar="<?= htmlspecialchars($local['nome']) ?>">
                            <input type="hidden" name="acao" value="apagar">
                            <input type="hidden" name="id" value="<?= $local['id'] ?>">
                            <button type="submit" class="text-red-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-foco">
                              Apagar<span class="sr-only"> <?= htmlspecialchars($local['nome']) ?></span>
                            </button>
                          </form>
                        <?php else: ?>
                          <span class="text-slate-300" title="Tem relatos: não se pode apagar (pode arquivar)">—</span>
                        <?php endif; ?>
                      </div>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>

    </div>
  </main>

  <!-- Caixa de confirmação para apagar -->
  <dialog id="confirmar-apagar" aria-labelledby="confirmar-titulo"
          class="w-full max-w-md rounded-lg p-0 text-texto shadow-xl backdrop:bg-slate-900/60">
    <div class="p-6">
      <h2 id="confirmar-titulo" class="font-titulo text-xl font-bold">Apagar local</h2>
      <p class="mt-2 text-slate-600">
        Vai apagar <strong data-nome class="font-medium text-texto"></strong> e as suas fotografias.
        Esta ação não pode ser desfeita.
      </p>
    </div>
    <div class="flex justify-end gap-3 rounded-b-lg bg-slate-50 px-6 py-4">
      <button type="button" data-cancelar autofocus
              class="rounded border border-slate-300 bg-white px-4 py-2 text-sm font-medium hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-foco">
        Cancelar
      </button>
      <button type="button" data-confirmar
              class="rounded bg-red-700 px-4 py-2 text-sm font-medium text-white hover:bg-red-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-foco focus-visible:ring-offset-2">
        Apagar
      </button>
    </div>
  </dialog>

  <script>
    // Confirmação antes de apagar, com a caixa <dialog> (como no passo 2).
    const caixa = document.querySelector('#confirmar-apagar');
    let formularioAEspera = null;

    document.querySelectorAll('form[data-apagar]').forEach(function (formulario) {
      formulario.addEventListener('submit', function (evento) {
        evento.preventDefault();
        formularioAEspera = formulario;
        caixa.querySelector('[data-nome]').textContent = formulario.dataset.apagar;
        caixa.showModal();
      });
    });
    caixa.querySelector('[data-confirmar]').addEventListener('click', function () {
      caixa.close();
      formularioAEspera.submit();
    });
    caixa.querySelector('[data-cancelar]').addEventListener('click', function () {
      caixa.close();
    });
  </script>

</body>
</html>
