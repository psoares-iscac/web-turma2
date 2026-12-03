<?php
// Aragem Admin · passo-a-passo/passo3/locais.php · Locais, passo 3: FOTOGRAFIA
//
// O passo 3 tem duas páginas e um ficheiro de funções:
//   locais.php  → esta: lista os locais e APAGA
//   local.php   → CRIAR e EDITAR, agora com a fotografia
//   fotos.php   → funções das fotografias (usadas pelas duas páginas)
//
// Em relação ao passo 2:
// - Primeira coluna com a miniatura da fotografia de cada local (ou um quadrado vazio).
//   É a versão -mini (400 × 300) que o fotos.php grava: pequena e leve, própria para listas.
// - Apagar um local apaga também a fotografia (apagarFoto). Sem isto o ficheiro ficava
//   esquecido na pasta. Só depois de o DELETE correr bem: se falhar (tem relatos), fica.
// - A tabela ganhou overflow-x-auto (com mais uma coluna pode não caber no ecrã).
//
// Do passo 2 (mantém-se):
// - Apagar é um POST para esta mesma página com acao=apagar + id, seguido de PRG.
// - Só se apagam locais sem relatos (FOREIGN KEY + PRAGMA foreign_keys = ON).
// - Confirmação numa caixa <dialog>; mensagens flash e flash_erro.

require __DIR__ . '/../../inc/so-admin.php';
require __DIR__ . '/fotos.php';

$paginaAtual = 'passo'; // acende "Passo a passo" no menu

$locais = [];
$erroBd = '';

try {
    require __DIR__ . '/../../inc/ligacao.php';
} catch (RuntimeException $e) {
    $erroBd = $e->getMessage(); // a base não existe
}

// --- 1. Ações (só POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $erroBd === '') {
    $acao = $_POST['acao'] ?? '';
    $id   = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    if ($acao === 'apagar') {
        $local = false; // fica false se o local não existir

        try {
            // Ir buscar o nome antes de apagar, para a mensagem (e para saber se existe).
            if ($id !== false) {
                $consulta = $bd->prepare('SELECT nome FROM locais WHERE id = :id');
                $consulta->execute(['id' => $id]);
                $local = $consulta->fetch();
            }

            if ($local === false) {
                $_SESSION['flash_erro'] = 'Local não encontrado. Pode já ter sido apagado.';
            } else {
                $consulta = $bd->prepare('DELETE FROM locais WHERE id = :id');
                $consulta->execute(['id' => $id]);
                apagarFoto($id); // só chega aqui se o DELETE correu bem
                $_SESSION['flash'] = 'Local "' . $local['nome'] . '" apagado.';
            }
        } catch (PDOException $e) {
            // 23000 = violação de uma restrição; aqui é a FOREIGN KEY: o local tem relatos.
            if ($e->getCode() === '23000') {
                $_SESSION['flash_erro'] = 'Não é possível apagar "' . $local['nome'] . '": tem relatos associados.';
            } else {
                $_SESSION['flash_erro'] = 'Não foi possível apagar o local. ' . $e->getMessage();
            }
        }
    }

    // PRG: volta a esta página em GET (seja qual for a ação, ou uma ação desconhecida).
    header('Location: locais.php');
    exit;
}

// --- 2. Mensagens deixadas pelo PRG. Lêem-se e apagam-se logo. ---
$flash     = $_SESSION['flash'] ?? '';
$flashErro = $_SESSION['flash_erro'] ?? '';
unset($_SESSION['flash'], $_SESSION['flash_erro']);

// --- 3. Lista ---
if ($erroBd === '') {
    try {
        $sql = 'SELECT l.id, l.codigo, l.nome, l.descricao,
                       l.latitude, l.longitude, l.mar_latitude, l.mar_longitude,
                       COUNT(r.id) AS total_relatos
                FROM locais l
                LEFT JOIN relatos r ON r.local_id = l.id
                GROUP BY l.id
                ORDER BY l.nome';
        $locais = $bd->query($sql)->fetchAll();
    } catch (PDOException $e) {
        $erroBd = 'Não foi possível ler a base de dados. ' . $e->getMessage();
    }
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

      <p class="text-xs uppercase tracking-widest text-slate-500"><a href="<?= ADMIN_URL ?>passo-a-passo/" class="hover:underline">Passo a passo</a> · Passo 3 · Fotografia</p>
      <div class="flex items-center justify-between gap-4">
        <h1 class="font-titulo text-3xl font-bold tracking-tight">Locais</h1>
        <a href="local.php" class="rounded bg-marca px-4 py-2 text-sm font-medium text-white hover:bg-marca-escura focus:outline-none focus-visible:ring-2 focus-visible:ring-foco focus-visible:ring-offset-2">
          + Novo local
        </a>
      </div>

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
        <p class="mt-1 text-slate-600"><?= count($locais) ?> locais</p>

        <!-- overflow-x-auto: se a tabela não couber, ganha barra de deslocamento em vez de sair do ecrã -->
        <div class="mt-6 overflow-x-auto rounded-lg border border-slate-200 bg-white">
          <table class="w-full text-sm">
            <thead class="whitespace-nowrap bg-slate-50 text-left text-xs uppercase tracking-wider text-slate-500">
              <tr>
                <th scope="col" class="px-3 py-3 font-medium"><span class="sr-only">Fotografia</span></th>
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
                  <td class="py-2 pl-3">
                    <?php $foto = urlFoto($local['id'], '-mini'); ?>
                    <?php if ($foto !== null): ?>
                      <!-- max-w-none: sem isto a imagem encolhia com a coluna (o Tailwind põe max-width: 100%) -->
                      <img src="<?= htmlspecialchars($foto) ?>" alt="" class="h-10 w-14 max-w-none rounded object-cover">
                    <?php else: ?>
                      <div class="h-10 w-14 rounded bg-slate-100" title="Sem fotografia"></div>
                    <?php endif; ?>
                  </td>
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
                  <td class="whitespace-nowrap px-4 py-3 text-right">
                    <div class="flex items-center justify-end gap-4">
                      <a href="local.php?id=<?= $local['id'] ?>" class="text-marca hover:underline">
                        Editar<span class="sr-only"> <?= htmlspecialchars($local['nome']) ?></span>
                      </a>

                      <!-- Invólucro da 2.ª ação: é ELE que tem a largura fixa (w-28), seja qual for
                           o conteúdo. Assim "Editar" fica sempre na mesma posição, e o form e o span
                           não precisam de classes de disposição. -->
                      <div class="w-28 text-left">
                        <?php if ((int) $local['total_relatos'] === 0): ?>
                          <!-- Apagar é uma alteração: formulário POST (para esta mesma página), nunca uma ligação -->
                          <form action="locais.php" method="post" data-apagar="<?= htmlspecialchars($local['nome']) ?>">
                            <input type="hidden" name="acao" value="apagar">
                            <input type="hidden" name="id" value="<?= $local['id'] ?>">
                            <button type="submit" class="text-red-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-foco">
                              Apagar<span class="sr-only"> <?= htmlspecialchars($local['nome']) ?></span>
                            </button>
                          </form>
                        <?php else: ?>
                          <span class="text-slate-400" title="Só se podem apagar locais sem relatos">
                            Tem <?= $local['total_relatos'] ?> <?= (int) $local['total_relatos'] === 1 ? 'relato' : 'relatos' ?>
                          </span>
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

  <!-- Caixa de confirmação. Fica escondida até o script a abrir com showModal(). -->
  <dialog id="confirmar-apagar" aria-labelledby="confirmar-titulo"
          class="w-full max-w-md rounded-lg p-0 text-texto shadow-xl backdrop:bg-slate-900/60">
    <div class="p-6">
      <h2 id="confirmar-titulo" class="font-titulo text-xl font-bold">Apagar local</h2>
      <p class="mt-2 text-slate-600">
        Vai apagar <strong data-nome class="font-medium text-texto"></strong>.
        Esta ação não pode ser desfeita.
      </p>
    </div>
    <div class="flex justify-end gap-3 rounded-b-lg bg-slate-50 px-6 py-4">
      <!-- autofocus: o foco começa em Cancelar, a opção segura -->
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
    // Confirmação antes de apagar, com a caixa <dialog> em vez do confirm() do browser.
    const caixa = document.querySelector('#confirmar-apagar');
    let formularioAEspera = null; // o formulário de apagar em que se carregou

    // 1. Carregar em "Apagar" numa linha: não envia logo; abre a caixa.
    document.querySelectorAll('form[data-apagar]').forEach(function (formulario) {
      formulario.addEventListener('submit', function (evento) {
        evento.preventDefault();
        formularioAEspera = formulario;
        caixa.querySelector('[data-nome]').textContent = formulario.dataset.apagar;
        caixa.showModal();
      });
    });

    // 2. "Apagar" na caixa: envia o formulário que ficou à espera.
    //    submit() não volta a disparar o evento submit, por isso a caixa não reabre.
    caixa.querySelector('[data-confirmar]').addEventListener('click', function () {
      caixa.close();
      formularioAEspera.submit();
    });

    // 3. "Cancelar": só fecha. (A tecla Esc também fecha: o <dialog> já faz isso.)
    caixa.querySelector('[data-cancelar]').addEventListener('click', function () {
      caixa.close();
    });
  </script>

</body>
</html>
