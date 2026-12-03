<?php
// Aragem Admin · passo-a-passo/passo4/galeria.php · Locais, passo 4: GALERIA
//
// Várias fotografias por local. Este passo centra-se SÓ nas fotografias:
// não se criam, editam nem apagam locais 
// Dois ficheiros:
//   galeria.php → esta página, que se lê de cima a baixo:
//                   1. Ligar à base e saber que local está escolhido (?id=3).
//                   2. Ações (POST): carregar uma, carregar várias, tornar capa, apagar → PRG.
//                   3. Mostrar (GET): lista dos locais para escolher + galeria do local escolhido.
//   fotos.php   → as duas funções que tratam cada fotografia: carregarFoto() e gravarVersoes().
//
// Base de dados: tabela fotos (bd/fotos.sql). Se ainda não existir: php bd/criar-fotos.php
//   id        → dá o nome ao ficheiro: uploads/fotos/15.jpg e uploads/fotos/15-mini.jpg
//   local_id  → de que local é (REFERENCES locais ON DELETE CASCADE)
//   ordem     → posição na galeria (1, 2, 3…); as novas vão para o fim
//   capa      → 1 = é a capa do local. Regras garantidas pela BASE:
//                 CHECK (capa IN (0, 1))                    → só 0 ou 1
//                 índice UNIQUE (local_id) WHERE capa = 1   → no máximo uma capa por local
//   (legenda e criado_em existem na tabela mas não se usam neste passo.)
//
// Regras da capa (tratadas pelo PHP):
//   - a primeira fotografia de um local passa logo a ser a capa;
//   - "Tornar capa" tira a capa à atual e dá-a a esta (transação, ver abaixo);
//   - apagar a capa passa a capa à primeira fotografia que sobrar.
//
// Duas formas de carregar (para comparar na aula):
//   - Uma de cada vez:  <input type="file" name="foto">              → $_FILES['foto']
//   - Várias de uma vez: <input type="file" name="fotos[]" multiple> → $_FILES['fotos']
//     ATENÇÃO: com várias, o PHP NÃO dá uma lista de ficheiros, mas cada campo com uma lista:
//       $_FILES['fotos'] = [
//         'name'     => ['praia.jpg', 'serra.png'],
//         'tmp_name' => ['/tmp/phpA1', '/tmp/phpB2'],
//         'error'    => [0, 0],
//         'size'     => [812345, 456789],
//       ]
//     Para tratar cada ficheiro, junta-se a posição $i de cada lista (ver "carregar_varias").
//     As duas formas acabam a chamar a MESMA função, carregarFoto(), uma vez por ficheiro.
//
// Transações: várias alterações que têm de acontecer TODAS ou NENHUMA.
//   $bd->beginTransaction(); … $bd->commit();   → fica tudo gravado
//   $bd->rollBack();                             → desfaz tudo o que foi feito desde o begin
//   Usadas para: linha na base + ficheiros (carregar), trocar a capa, apagar a capa.
//
// Os endereços das imagens não precisam de ?v=… (ao contrário do passo 3): cada fotografia
// tem um id novo, por isso um nome de ficheiro nunca é reutilizado e a cache não engana.

require __DIR__ . '/../../inc/so-admin.php';
require __DIR__ . '/fotos.php'; // carregarFoto(), gravarVersoes() e as constantes (PASTA_FOTOS…)

$paginaAtual = 'passo'; // acende "Passo a passo" no menu

$fotosUrl = RAIZ_URL . 'uploads/fotos/'; // no browser


// =============================================================================
// 1. LIGAR À BASE e saber que local está escolhido (?id=3)
// =============================================================================

$erroBd = '';
$local  = null;   // o local escolhido
$locais = [];     // todos, para escolher
$fotos  = [];     // as fotografias do local escolhido

try {
  require __DIR__ . '/../../inc/ligacao.php';
} catch (RuntimeException $e) {
  $erroBd = $e->getMessage(); // a base não existe
}

$escolheu = isset($_GET['id']);
$id = $escolheu ? filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;

if ($erroBd === '' && $id !== false) {
  $consulta = $bd->prepare('SELECT id, nome, codigo FROM locais WHERE id = :id');
  $consulta->execute(['id' => $id]);
  $local = $consulta->fetch() ?: null;
}

$naoEncontrado = ($escolheu && $erroBd === '' && $local === null);
if ($naoEncontrado) {
  http_response_code(404);
}


// =============================================================================
// 2. AÇÕES (POST) · no fim, sempre PRG: voltar a esta página em GET
// =============================================================================

if ($local !== null && $_SERVER['REQUEST_METHOD'] === 'POST') {
  $acao   = $_POST['acao'] ?? '';
  $fotoId = filter_var($_POST['foto'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

  try {
    // Envio maior do que o post_max_size do php.ini (8 MB por omissão): o PHP deita fora
    // TUDO, até o campo "acao". Fácil de acontecer com várias fotografias de uma vez.
    if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
      $_SESSION['flash_erro'] = 'O envio é demasiado grande e o servidor recusou-o (máximo '
        . ini_get('post_max_size') . ' no total). Carregue menos fotografias de cada vez.';

      // --- Carregar UMA fotografia ---
    } elseif ($acao === 'carregar_uma') {
      $ficheiro = $_FILES['foto'] ?? ['error' => UPLOAD_ERR_NO_FILE];

      if ($ficheiro['error'] === UPLOAD_ERR_NO_FILE) {
        $_SESSION['flash_erro'] = 'Escolha uma fotografia.';
      } else {
        $resultado = carregarFoto($bd, $local['id'], $ficheiro);
        if (is_int($resultado)) {
          $_SESSION['flash'] = 'Fotografia carregada: uploads/fotos/' . $resultado . '.jpg'
            . ' (miniatura: uploads/fotos/' . $resultado . '-mini.jpg).';
        } else {
          $_SESSION['flash_erro'] = $ficheiro['name'] . ': ' . $resultado;
        }
      }

      // --- Carregar VÁRIAS fotografias de uma vez ---
    } elseif ($acao === 'carregar_varias') {
      $campo      = $_FILES['fotos'] ?? ['name' => []];
      $carregadas = []; // ids das que correram bem
      $falhas     = []; // "nome: motivo" das que falharam

      // Percorrer as posições 0, 1, 2… e juntar o que cada lista tem nessa posição.
      foreach (array_keys($campo['name']) as $i) {
        $ficheiro = [
          'name'     => $campo['name'][$i],
          'tmp_name' => $campo['tmp_name'][$i],
          'error'    => $campo['error'][$i],
          'size'     => $campo['size'][$i],
        ];
        if ($ficheiro['error'] === UPLOAD_ERR_NO_FILE) {
          continue; // campo vazio (nenhum ficheiro escolhido)
        }

        // Cada fotografia é independente: se uma falhar, as outras continuam.
        $resultado = carregarFoto($bd, $local['id'], $ficheiro);
        if (is_int($resultado)) {
          $carregadas[] = $resultado . '.jpg';
        } else {
          $falhas[] = $ficheiro['name'] . ': ' . $resultado; // o nome original só serve para a mensagem
        }
      }

      if (count($carregadas) === 0 && count($falhas) === 0) {
        $_SESSION['flash_erro'] = 'Escolha pelo menos uma fotografia.';
      }
      if (count($carregadas) > 0) {
        $_SESSION['flash'] = count($carregadas) . (count($carregadas) === 1 ? ' fotografia carregada' : ' fotografias carregadas')
          . ' em uploads/fotos/: ' . implode(', ', $carregadas) . ' (e as miniaturas -mini.jpg).';
      }
      // O PHP só recebe max_file_uploads ficheiros por envio (20 por omissão)
      // e ignora os restantes SEM avisar. Se chegaram exatamente esses, avisa-se.
      $limite = (int) ini_get('max_file_uploads');
      if (count($campo['name']) >= $limite) {
        $falhas[] = "o servidor só recebe $limite ficheiros de cada vez; se escolheu mais, os restantes foram ignorados";
      }
      if (count($falhas) > 0) {
        $_SESSION['flash_erro'] = 'Não foram carregadas: ' . implode(' · ', $falhas);
      }

      // --- Tornar capa ---
    } elseif ($acao === 'capa' && $fotoId !== false) {
      // Duas alterações que têm de acontecer juntas. A ordem importa:
      // primeiro tirar a capa atual, senão o índice "uma capa por local" recusava a nova.
      $bd->beginTransaction();
      $consulta = $bd->prepare('UPDATE fotos SET capa = 0 WHERE local_id = :local AND capa = 1');
      $consulta->execute(['local' => $local['id']]);
      // "AND local_id": a fotografia tem de ser DESTE local (protege quem forçar o pedido).
      $consulta = $bd->prepare('UPDATE fotos SET capa = 1 WHERE id = :foto AND local_id = :local');
      $consulta->execute(['foto' => $fotoId, 'local' => $local['id']]);

      if ($consulta->rowCount() === 1) {
        $bd->commit();
        $_SESSION['flash'] = 'Capa alterada.';
      } else {
        $bd->rollBack(); // não mudou nenhuma linha: a capa antiga volta
        $_SESSION['flash_erro'] = 'Fotografia não encontrada.';
      }

      // --- Apagar uma fotografia ---
    } elseif ($acao === 'apagar' && $fotoId !== false) {
      $consulta = $bd->prepare('SELECT capa FROM fotos WHERE id = :foto AND local_id = :local');
      $consulta->execute(['foto' => $fotoId, 'local' => $local['id']]);
      $foto = $consulta->fetch();

      if ($foto === false) {
        $_SESSION['flash_erro'] = 'Fotografia não encontrada. Pode já ter sido apagada.';
      } else {
        $bd->beginTransaction();
        $consulta = $bd->prepare('DELETE FROM fotos WHERE id = :foto');
        $consulta->execute(['foto' => $fotoId]);
        // Era a capa? A primeira que sobrar passa a ser.
        if ((int) $foto['capa'] === 1) {
          $consulta = $bd->prepare('UPDATE fotos SET capa = 1 WHERE id =
                                                (SELECT id FROM fotos WHERE local_id = :local ORDER BY ordem LIMIT 1)');
          $consulta->execute(['local' => $local['id']]);
        }
        $bd->commit();

        // Os ficheiros só depois de a base confirmar.
        @unlink(PASTA_FOTOS . "/$fotoId.jpg");
        @unlink(PASTA_FOTOS . "/$fotoId-mini.jpg");
        $_SESSION['flash'] = 'Fotografia apagada (uploads/fotos/' . $fotoId . '.jpg e ' . $fotoId . '-mini.jpg).';
      }
    }
  } catch (PDOException $e) {
    if ($bd->inTransaction()) {
      $bd->rollBack();
    }
    $_SESSION['flash_erro'] = 'Erro na base de dados. ' . $e->getMessage();
  }

  header('Location: galeria.php?id=' . $local['id']);
  exit;
}


// =============================================================================
// 3. MOSTRAR (GET)
// =============================================================================

$flash     = $_SESSION['flash'] ?? '';
$flashErro = $_SESSION['flash_erro'] ?? '';
unset($_SESSION['flash'], $_SESSION['flash_erro']);

if ($erroBd === '') {
  try {
    // Todos os locais, com o número de fotografias e o id da capa (NULL se não tiver).
    // Subconsultas: cada uma conta/procura só nas fotografias desse local.
    $locais = $bd->query('SELECT l.id, l.nome,
                                     (SELECT COUNT(*) FROM fotos f WHERE f.local_id = l.id) AS total_fotos,
                                     (SELECT f.id FROM fotos f WHERE f.local_id = l.id AND f.capa = 1) AS capa_id
                              FROM locais l
                              ORDER BY l.nome')->fetchAll();

    if ($local !== null) {
      $consulta = $bd->prepare('SELECT id, capa FROM fotos WHERE local_id = :local ORDER BY ordem');
      $consulta->execute(['local' => $local['id']]);
      $fotos = $consulta->fetchAll();
    }
  } catch (PDOException $e) {
    $erroBd = str_contains($e->getMessage(), 'no such table: fotos')
      ? 'A tabela fotos ainda não existe na base de dados. Na raiz do Aragem, corra: php bd/criar-fotos.php'
      : 'Não foi possível ler a base de dados. ' . $e->getMessage();
  }
}

$limiteFicheiros = (int) ini_get('max_file_uploads');
$classesFicheiro = 'block w-full text-sm file:mr-4 file:rounded file:border-0 file:bg-slate-100 file:px-4 file:py-2 file:font-medium hover:file:bg-slate-200';
$classesBotao    = 'shrink-0 rounded bg-marca px-4 py-2 font-medium text-white hover:bg-marca-escura focus:outline-none focus-visible:ring-2 focus-visible:ring-foco focus-visible:ring-offset-2';
?>
<!DOCTYPE html>
<html lang="pt-PT">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Galeria · Aragem Admin</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,700&family=IBM+Plex+Mono:wght@400;500&family=IBM+Plex+Sans:wght@400;500;600&display=swap">
  <link rel="stylesheet" href="<?= ADMIN_URL ?>css/output.css">
</head>

<body class="bg-fundo text-texto font-texto antialiased min-h-screen grid grid-cols-[15rem_1fr]">

  <?php require __DIR__ . '/../../inc/menu.php'; ?>

  <main class="px-10 py-10">
    <div class="max-w-6xl">

      <p class="text-xs uppercase tracking-widest text-slate-500"><a href="<?= ADMIN_URL ?>passo-a-passo/" class="hover:underline">Passo a passo</a> · Passo 4 · Galeria</p>
      <h1 class="font-titulo text-3xl font-bold tracking-tight">Galeria</h1>
      <p class="mt-1 text-slate-600">Escolha um local para ver e carregar as suas fotografias.</p>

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
      <?php endif; ?>

      <?php if ($erroBd === ''): ?>

        <!-- Escolher o local: cada cartão é uma ligação para galeria.php?id=… -->
        <nav aria-label="Locais" class="mt-6">
          <ul class="grid grid-cols-[repeat(auto-fill,minmax(10rem,1fr))] gap-3">
            <?php foreach ($locais as $item): ?>
              <?php $escolhido = ($local !== null && $item['id'] === $local['id']); ?>
              <li>
                <a href="galeria.php?id=<?= $item['id'] ?>"
                  class="block overflow-hidden rounded-lg border bg-white focus:outline-none focus-visible:ring-2 focus-visible:ring-foco <?= $escolhido ? 'border-marca ring-2 ring-marca' : 'border-slate-200 hover:border-marca' ?>"
                  <?= $escolhido ? 'aria-current="page"' : '' ?>>
                  <?php if ($item['capa_id'] !== null): ?>
                    <img src="<?= $fotosUrl . $item['capa_id'] ?>-mini.jpg" alt="" class="aspect-[4/3] w-full object-cover">
                  <?php else: ?>
                    <div class="aspect-[4/3] w-full bg-slate-100"></div>
                  <?php endif; ?>
                  <span class="block px-3 pt-2 text-sm font-medium"><?= htmlspecialchars($item['nome']) ?></span>
                  <span class="block px-3 pb-2 text-xs text-slate-500">
                    <?= $item['total_fotos'] == 1 ? '1 fotografia' : $item['total_fotos'] . ' fotografias' ?>
                  </span>
                </a>
              </li>
            <?php endforeach; ?>
          </ul>
        </nav>

        <?php if ($naoEncontrado): ?>
          <p class="mt-8 rounded border border-slate-200 bg-white px-4 py-3 text-slate-700" role="alert">
            Local não encontrado. Escolha um dos locais acima.
          </p>

        <?php elseif ($local !== null): ?>
          <h2 class="mt-10 font-titulo text-2xl font-bold">
            <?= htmlspecialchars($local['nome']) ?>
            <span class="font-texto text-base font-normal text-slate-500">· <?= count($fotos) === 1 ? '1 fotografia' : count($fotos) . ' fotografias' ?></span>
          </h2>

          <!-- As duas formas de carregar, lado a lado -->
          <div class="mt-4 grid grid-cols-2 gap-4">

            <!-- 1. Uma de cada vez: name="foto" → $_FILES['foto'] -->
            <form action="galeria.php?id=<?= $local['id'] ?>" method="post" enctype="multipart/form-data"
              class="rounded-lg border border-slate-200 bg-white p-5">
              <input type="hidden" name="acao" value="carregar_uma">
              <label for="foto" class="font-titulo text-lg font-bold">Uma fotografia</label>
              <p class="mb-3 text-sm text-slate-500">JPEG, PNG ou WebP, até 2 MB.</p>
              <div class="flex items-center gap-3">
                <input type="file" id="foto" name="foto" accept="image/jpeg,image/png,image/webp" class="<?= $classesFicheiro ?>">
                <button type="submit" class="<?= $classesBotao ?>">Carregar</button>
              </div>
              <div data-pre-visualizacao="foto" class="mt-3 flex flex-wrap gap-2"></div>
            </form>

            <!-- 2. Várias de uma vez: name="fotos[]" + multiple → $_FILES['fotos'] com listas -->
            <form action="galeria.php?id=<?= $local['id'] ?>" method="post" enctype="multipart/form-data"
              class="rounded-lg border border-slate-200 bg-white p-5">
              <input type="hidden" name="acao" value="carregar_varias">
              <label for="fotos" class="font-titulo text-lg font-bold">Várias de uma vez</label>
              <p class="mb-3 text-sm text-slate-500">
                Até 2 MB cada, até <?= $limiteFicheiros ?> ficheiros e <?= ini_get('post_max_size') ?> no total.
                Escolha várias com Ctrl (ou Cmd) ou Shift.
              </p>
              <div class="flex items-center gap-3">
                <input type="file" id="fotos" name="fotos[]" multiple accept="image/jpeg,image/png,image/webp" class="<?= $classesFicheiro ?>">
                <button type="submit" class="<?= $classesBotao ?>">Carregar</button>
              </div>
              <div data-pre-visualizacao="fotos" class="mt-3 flex flex-wrap gap-2"></div>
            </form>
          </div>

          <!-- Galeria -->
          <?php if (count($fotos) === 0): ?>
            <p class="mt-6 text-slate-600">Ainda não há fotografias deste local.</p>
          <?php else: ?>
            <ul class="mt-6 grid grid-cols-[repeat(auto-fill,minmax(14rem,1fr))] gap-4">
              <?php foreach ($fotos as $posicao => $foto): ?>
                <?php $descricao = 'a fotografia ' . ($posicao + 1); ?>
                <li class="overflow-hidden rounded-lg border border-slate-200 bg-white">
                  <div class="relative">
                    <!-- A miniatura abre a versão grande -->
                    <a href="<?= $fotosUrl . $foto['id'] ?>.jpg" target="_blank">
                      <img src="<?= $fotosUrl . $foto['id'] ?>-mini.jpg" alt="Fotografia <?= $posicao + 1 ?> de <?= htmlspecialchars($local['nome']) ?>"
                        class="aspect-[4/3] w-full object-cover">
                    </a>
                    <?php if ((int) $foto['capa'] === 1): ?>
                      <span class="absolute left-2 top-2 rounded bg-marca px-2 py-0.5 text-xs font-medium text-white">Capa</span>
                    <?php endif; ?>
                  </div>

                  <div class="flex items-center gap-3 p-3 text-sm">
                    <span class="font-mono text-xs text-slate-500"><?= $foto['id'] ?>.jpg</span>
                    <div class="ml-auto flex items-center gap-3">
                      <?php if ((int) $foto['capa'] !== 1): ?>
                        <form action="galeria.php?id=<?= $local['id'] ?>" method="post">
                          <input type="hidden" name="acao" value="capa">
                          <input type="hidden" name="foto" value="<?= $foto['id'] ?>">
                          <button type="submit" class="text-marca hover:underline">Tornar capa</button>
                        </form>
                      <?php endif; ?>
                      <form action="galeria.php?id=<?= $local['id'] ?>" method="post" data-apagar="<?= $descricao ?>">
                        <input type="hidden" name="acao" value="apagar">
                        <input type="hidden" name="foto" value="<?= $foto['id'] ?>">
                        <button type="submit" class="text-red-700 hover:underline">
                          Apagar<span class="sr-only"> <?= $descricao ?></span>
                        </button>
                      </form>
                    </div>
                  </div>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        <?php endif; ?>
      <?php endif; ?>

    </div>
  </main>

  <!-- Caixa de confirmação (como na lista de locais do passo 2) -->
  <dialog id="confirmar-apagar" aria-labelledby="confirmar-titulo"
    class="w-full max-w-md rounded-lg p-0 text-texto shadow-xl backdrop:bg-slate-900/60">
    <div class="p-6">
      <h2 id="confirmar-titulo" class="font-titulo text-xl font-bold">Apagar fotografia</h2>
      <p class="mt-2 text-slate-600">
        Vai apagar <strong data-nome class="font-medium text-texto"></strong>.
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
    // 1. Pré-visualização, nos dois formulários.
    //    campo.files é uma lista (com 1 ficheiro no "Uma fotografia", com vários no "Várias").
    //    URL.createObjectURL: endereço temporário para o ficheiro no computador; nada é enviado.
    document.querySelectorAll('[data-pre-visualizacao]').forEach(function(caixaPre) {
      const campo = document.getElementById(caixaPre.dataset.preVisualizacao);
      campo.addEventListener('change', function() {
        caixaPre.innerHTML = '';
        Array.from(campo.files).forEach(function(ficheiro) {
          const imagem = document.createElement('img');
          imagem.src = URL.createObjectURL(ficheiro);
          imagem.alt = ficheiro.name;
          imagem.className = 'h-20 w-28 rounded border border-slate-200 object-cover';
          caixaPre.append(imagem);
        });
      });
    });

    // 2. Confirmação antes de apagar, com a caixa <dialog>.
    const caixa = document.querySelector('#confirmar-apagar');
    let formularioAEspera = null;

    document.querySelectorAll('form[data-apagar]').forEach(function(formulario) {
      formulario.addEventListener('submit', function(evento) {
        evento.preventDefault();
        formularioAEspera = formulario;
        caixa.querySelector('[data-nome]').textContent = formulario.dataset.apagar;
        caixa.showModal();
      });
    });
    caixa.querySelector('[data-confirmar]').addEventListener('click', function() {
      caixa.close();
      formularioAEspera.submit();
    });
    caixa.querySelector('[data-cancelar]').addEventListener('click', function() {
      caixa.close();
    });
  </script>

</body>

</html>