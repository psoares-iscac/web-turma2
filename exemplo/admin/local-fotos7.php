<?php
// Aragem Admin · local-fotos7.php · Locais, fase 7: GALERIA
//
// As fotografias de UM local: local-fotos7.php?id=3
//
// - Carregar várias de uma vez: <input type="file" name="fotos[]" multiple>.
//   ficheirosEnviados() (em inc/fotos7.php) reorganiza $_FILES para se percorrer um a um.
//   Cada ficheiro é validado sozinho: uns podem entrar e outros não (sucesso parcial),
//   e a mensagem diz quais falharam e porquê.
// - Para cada ficheiro válido, numa TRANSAÇÃO:
//     INSERT na tabela fotos → id novo → gravar os ficheiros com esse id.
//   Se a gravação dos ficheiros falhar, rollBack() desfaz o INSERT:
//   não fica uma linha na base sem ficheiro.
// - A primeira fotografia de um local passa a ser a capa automaticamente.
// - Em cada fotografia: legenda, subir/descer, "Usar como capa" e apagar.
//   Trocar a capa e trocar a ordem mexem em DUAS linhas: também em transação,
//   para nunca ficar a meio (ex.: um local sem capa, ou duas fotos com a mesma ordem).
// - Todas as ações são formulários POST para esta mesma página, com um campo escondido
//   "acao" a dizer qual é. No fim de cada uma: PRG (mensagem flash + redirecionar).
// - Segurança: todas as alterações levam "AND local_id = :local", para que não se
//   possa mexer numa fotografia de outro local mudando o número no formulário.

require __DIR__ . '/inc/so-admin.php';
require __DIR__ . '/inc/fotos7.php';

$paginaAtual = 'locais7';

$local  = null;
$fotos  = [];
$erroBd = '';

$flash     = $_SESSION['flash'] ?? '';
$flashErro = $_SESSION['flash_erro'] ?? '';
unset($_SESSION['flash'], $_SESSION['flash_erro']);

$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

try {
    require __DIR__ . '/inc/ligacao.php';

    if ($id !== false) {
        $consulta = $bd->prepare('SELECT id, nome, codigo FROM locais WHERE id = :id');
        $consulta->execute(['id' => $id]);
        $local = $consulta->fetch() ?: null;
    }
} catch (RuntimeException $e) {
    $erroBd = mensagemErroBd($e);
}

$naoEncontrado = ($erroBd === '' && $local === null);
if ($naoEncontrado) {
    http_response_code(404);
}

// -----------------------------------------------------------------------------
// Ações (POST)
// -----------------------------------------------------------------------------
if ($local !== null && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao   = $_POST['acao'] ?? '';
    $fotoId = filter_var($_POST['foto'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    try {
        if (envioDemasiadoGrande()) {
            // O PHP deitou fora o formulário inteiro (incluindo o campo "acao").
            $_SESSION['flash_erro'] = 'O envio é demasiado grande e o servidor recusou-o. Carregue menos fotografias de cada vez.';

        } elseif ($acao === 'carregar') {
            $ficheiros = ficheirosEnviados($_FILES['fotos'] ?? []);
            $carregadas = 0;
            $falhas = [];

            if (count($ficheiros) === 0) {
                $_SESSION['flash_erro'] = 'Escolha pelo menos uma fotografia.';
            }

            foreach ($ficheiros as $ficheiro) {
                // O nome original só serve para a mensagem. Nunca para gravar.
                $nomeOriginal = $ficheiro['name'];

                $erro = validarFoto($ficheiro);
                if ($erro !== '') {
                    $falhas[] = "$nomeOriginal: $erro";
                    continue;
                }

                $novaFoto = null;
                $bd->beginTransaction();
                try {
                    // Próxima posição e, se o local ainda não tiver capa, esta passa a ser.
                    $consulta = $bd->prepare('SELECT COALESCE(MAX(ordem), 0) + 1 AS ordem, MAX(capa) AS tem_capa
                                              FROM fotos WHERE local_id = :local');
                    $consulta->execute(['local' => $id]);
                    $info = $consulta->fetch();

                    $consulta = $bd->prepare('INSERT INTO fotos (local_id, ordem, capa) VALUES (:local, :ordem, :capa)');
                    $consulta->execute([
                        'local' => $id,
                        'ordem' => $info['ordem'],
                        'capa'  => $info['tem_capa'] ? 0 : 1,
                    ]);
                    $novaFoto = (int) $bd->lastInsertId();

                    if (!guardarFoto($ficheiro, $novaFoto)) {
                        throw new RuntimeException('não foi possível gravar o ficheiro');
                    }

                    $bd->commit();
                    $carregadas++;
                } catch (RuntimeException $e) {
                    $bd->rollBack();               // a linha inserida desaparece
                    if ($novaFoto !== null) {
                        apagarFoto($novaFoto);     // e algum ficheiro que tenha ficado a meio
                    }
                    $falhas[] = "$nomeOriginal: não foi possível guardar.";
                }
            }

            if ($carregadas > 0) {
                $_SESSION['flash'] = $carregadas === 1 ? '1 fotografia carregada.' : "$carregadas fotografias carregadas.";
            }
            // O PHP só recebe max_file_uploads ficheiros por envio (20 por omissão)
            // e ignora os restantes SEM avisar. Se chegaram exatamente esses, avisamos.
            $limite = (int) ini_get('max_file_uploads');
            if (count($_FILES['fotos']['name'] ?? []) >= $limite) {
                $falhas[] = "o servidor só recebe $limite ficheiros de cada vez; se escolheu mais, os restantes foram ignorados.";
            }
            if (count($falhas) > 0) {
                $_SESSION['flash_erro'] = 'Não foram carregadas: ' . implode(' · ', $falhas);
            }

        } elseif ($fotoId === false) {
            $_SESSION['flash_erro'] = 'Fotografia não encontrada.';

        } elseif ($acao === 'legenda') {
            $legenda = trim($_POST['legenda'] ?? '');
            if (mb_strlen($legenda) > 120) {
                $_SESSION['flash_erro'] = 'A legenda tem no máximo 120 caracteres.';
            } else {
                $consulta = $bd->prepare('UPDATE fotos SET legenda = :legenda WHERE id = :foto AND local_id = :local');
                $consulta->execute(['legenda' => $legenda, 'foto' => $fotoId, 'local' => $id]);
                $_SESSION['flash'] = 'Legenda guardada.';
            }

        } elseif ($acao === 'capa') {
            // Duas alterações que têm de acontecer juntas. A ordem importa:
            // primeiro tirar a capa atual, senão o índice "uma capa por local" recusava.
            $bd->beginTransaction();
            $consulta = $bd->prepare('UPDATE fotos SET capa = 0 WHERE local_id = :local');
            $consulta->execute(['local' => $id]);
            $consulta = $bd->prepare('UPDATE fotos SET capa = 1 WHERE id = :foto AND local_id = :local');
            $consulta->execute(['foto' => $fotoId, 'local' => $id]);

            if ($consulta->rowCount() === 1) {
                $bd->commit();
                $_SESSION['flash'] = 'Capa alterada.';
            } else {
                $bd->rollBack(); // a fotografia não é deste local: a capa antiga volta
                $_SESSION['flash_erro'] = 'Fotografia não encontrada.';
            }

        } elseif ($acao === 'subir' || $acao === 'descer') {
            // Trocar a ordem com a vizinha de cima (subir) ou de baixo (descer).
            $consulta = $bd->prepare('SELECT ordem FROM fotos WHERE id = :foto AND local_id = :local');
            $consulta->execute(['foto' => $fotoId, 'local' => $id]);
            $atual = $consulta->fetch();

            $sql = $acao === 'subir'
                ? 'SELECT id, ordem FROM fotos WHERE local_id = :local AND ordem < :ordem ORDER BY ordem DESC LIMIT 1'
                : 'SELECT id, ordem FROM fotos WHERE local_id = :local AND ordem > :ordem ORDER BY ordem ASC LIMIT 1';
            $vizinha = false;
            if ($atual !== false) {
                $consulta = $bd->prepare($sql);
                $consulta->execute(['local' => $id, 'ordem' => $atual['ordem']]);
                $vizinha = $consulta->fetch();
            }

            if ($vizinha !== false) {
                $bd->beginTransaction();
                $troca = $bd->prepare('UPDATE fotos SET ordem = :ordem WHERE id = :foto');
                $troca->execute(['ordem' => $vizinha['ordem'], 'foto' => $fotoId]);
                $troca->execute(['ordem' => $atual['ordem'], 'foto' => $vizinha['id']]);
                $bd->commit();
            }
            // Sem mensagem: a mudança vê-se na própria galeria.

        } elseif ($acao === 'apagar') {
            $consulta = $bd->prepare('SELECT capa FROM fotos WHERE id = :foto AND local_id = :local');
            $consulta->execute(['foto' => $fotoId, 'local' => $id]);
            $foto = $consulta->fetch();

            if ($foto === false) {
                $_SESSION['flash_erro'] = 'Fotografia não encontrada.';
            } else {
                $bd->beginTransaction();
                $consulta = $bd->prepare('DELETE FROM fotos WHERE id = :foto');
                $consulta->execute(['foto' => $fotoId]);
                // Se era a capa, a primeira que sobrar passa a ser.
                if ((int) $foto['capa'] === 1) {
                    $consulta = $bd->prepare('UPDATE fotos SET capa = 1 WHERE id =
                                                (SELECT id FROM fotos WHERE local_id = :local ORDER BY ordem LIMIT 1)');
                    $consulta->execute(['local' => $id]);
                }
                $bd->commit();

                apagarFoto($fotoId); // os ficheiros só depois de a base confirmar
                $_SESSION['flash'] = 'Fotografia apagada.';
            }
        }
    } catch (RuntimeException $e) {
        if ($bd->inTransaction()) {
            $bd->rollBack();
        }
        $_SESSION['flash_erro'] = mensagemErroBd($e);
    }

    header('Location: local-fotos7.php?id=' . $id);
    exit;
}

// -----------------------------------------------------------------------------
// Mostrar (GET)
// -----------------------------------------------------------------------------
if ($local !== null) {
    try {
        $consulta = $bd->prepare('SELECT id, legenda, ordem, capa FROM fotos WHERE local_id = :local ORDER BY ordem');
        $consulta->execute(['local' => $id]);
        $fotos = $consulta->fetchAll();
    } catch (RuntimeException $e) {
        $erroBd = mensagemErroBd($e);
    }
}

$limiteFicheiros = (int) ini_get('max_file_uploads');
?>
<!DOCTYPE html>
<html lang="pt-PT">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Fotografias · Aragem Admin</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,700&family=IBM+Plex+Mono:wght@400;500&family=IBM+Plex+Sans:wght@400;500;600&display=swap">
  <link rel="stylesheet" href="css/output.css">
</head>
<body class="bg-fundo text-texto font-texto antialiased min-h-screen grid grid-cols-[15rem_1fr]">

  <?php require __DIR__ . '/inc/menu.php'; ?>

  <main class="px-10 py-10">
    <div class="max-w-6xl">

      <p class="text-xs uppercase tracking-widest text-slate-500">Fase 7 · Galeria</p>
      <h1 class="font-titulo text-3xl font-bold tracking-tight">Fotografias</h1>
      <?php if ($local !== null): ?>
        <p class="mt-1 text-slate-600"><?= htmlspecialchars($local['nome']) ?> · <span class="font-mono text-sm"><?= htmlspecialchars($local['codigo']) ?></span></p>
      <?php endif; ?>
      <p class="mt-1"><a href="locais7.php" class="text-sm text-marca hover:underline">← Voltar aos locais</a></p>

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

      <?php if ($naoEncontrado): ?>
        <p class="mt-6 rounded border border-slate-200 bg-white px-4 py-3 text-slate-700" role="alert">
          Local não encontrado. Pode ter sido apagado, ou o endereço está incompleto.
        </p>

      <?php elseif ($local !== null && $erroBd === ''): ?>

        <!-- Carregar várias fotografias -->
        <form action="local-fotos7.php?id=<?= $local['id'] ?>" method="post" enctype="multipart/form-data"
              class="mt-6 rounded-lg border border-slate-200 bg-white p-6">
          <input type="hidden" name="acao" value="carregar">
          <label for="fotos" class="font-titulo text-lg font-bold">Carregar fotografias</label>
          <p class="mb-3 text-sm text-slate-500">
            JPEG, PNG ou WebP, até 2 MB cada, até <?= $limiteFicheiros ?> de cada vez.
            Pode escolher várias com Ctrl (ou Cmd) ou Shift.
          </p>
          <div class="flex items-center gap-4">
            <input type="file" id="fotos" name="fotos[]" multiple accept="image/jpeg,image/png,image/webp"
                   class="block w-full text-sm file:mr-4 file:rounded file:border-0 file:bg-slate-100 file:px-4 file:py-2 file:font-medium hover:file:bg-slate-200">
            <button type="submit" class="shrink-0 rounded bg-marca px-4 py-2 font-medium text-white hover:bg-marca-escura focus:outline-none focus-visible:ring-2 focus-visible:ring-foco focus-visible:ring-offset-2">
              Carregar
            </button>
          </div>
          <!-- Pré-visualização: o script mostra aqui as fotografias escolhidas -->
          <div id="pre-visualizacao" class="mt-4 flex flex-wrap gap-2"></div>
        </form>

        <!-- Galeria -->
        <h2 class="mt-10 font-titulo text-xl font-bold">
          <?= count($fotos) === 1 ? '1 fotografia' : count($fotos) . ' fotografias' ?>
        </h2>

        <?php if (count($fotos) === 0): ?>
          <p class="mt-2 text-slate-600">Ainda não há fotografias deste local.</p>
        <?php else: ?>
          <ul class="mt-4 grid grid-cols-[repeat(auto-fill,minmax(15rem,1fr))] gap-4">
            <?php foreach ($fotos as $posicao => $foto): ?>
              <?php
                $primeira = ($posicao === 0);
                $ultima   = ($posicao === count($fotos) - 1);
                $mini     = urlFoto($foto['id'], true);
                $descricao = $foto['legenda'] !== '' ? $foto['legenda'] : 'Fotografia ' . ($posicao + 1);
              ?>
              <li class="overflow-hidden rounded-lg border border-slate-200 bg-white">

                <div class="relative">
                  <?php if ($mini !== null): ?>
                    <img src="<?= htmlspecialchars($mini) ?>" alt="<?= htmlspecialchars($foto['legenda']) ?>"
                         class="aspect-[4/3] w-full object-cover">
                  <?php else: ?>
                    <div class="flex aspect-[4/3] w-full items-center justify-center bg-slate-100 text-sm text-slate-500">Ficheiro em falta</div>
                  <?php endif; ?>
                  <?php if ((int) $foto['capa'] === 1): ?>
                    <span class="absolute left-2 top-2 rounded bg-marca px-2 py-0.5 text-xs font-medium text-white">Capa</span>
                  <?php endif; ?>
                </div>

                <div class="flex flex-col gap-3 p-3">
                  <!-- Legenda -->
                  <form action="local-fotos7.php?id=<?= $local['id'] ?>" method="post" class="flex gap-2">
                    <input type="hidden" name="acao" value="legenda">
                    <input type="hidden" name="foto" value="<?= $foto['id'] ?>">
                    <label for="legenda-<?= $foto['id'] ?>" class="sr-only">Legenda</label>
                    <input type="text" id="legenda-<?= $foto['id'] ?>" name="legenda" maxlength="120"
                           value="<?= htmlspecialchars($foto['legenda']) ?>" placeholder="Legenda"
                           class="min-w-0 flex-1 rounded border border-slate-300 px-2 py-1 text-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-foco">
                    <button type="submit" class="rounded border border-slate-300 px-2 py-1 text-sm hover:bg-slate-100">Guardar</button>
                  </form>

                  <!-- Ordem, capa e apagar -->
                  <div class="flex items-center gap-1 text-sm">
                    <?php if (!$primeira): ?>
                      <form action="local-fotos7.php?id=<?= $local['id'] ?>" method="post">
                        <input type="hidden" name="acao" value="subir">
                        <input type="hidden" name="foto" value="<?= $foto['id'] ?>">
                        <button type="submit" class="rounded px-2 py-1 hover:bg-slate-100" title="Mover para trás">
                          ← <span class="sr-only">Mover <?= htmlspecialchars($descricao) ?> para trás</span>
                        </button>
                      </form>
                    <?php endif; ?>
                    <?php if (!$ultima): ?>
                      <form action="local-fotos7.php?id=<?= $local['id'] ?>" method="post">
                        <input type="hidden" name="acao" value="descer">
                        <input type="hidden" name="foto" value="<?= $foto['id'] ?>">
                        <button type="submit" class="rounded px-2 py-1 hover:bg-slate-100" title="Mover para a frente">
                          → <span class="sr-only">Mover <?= htmlspecialchars($descricao) ?> para a frente</span>
                        </button>
                      </form>
                    <?php endif; ?>

                    <div class="ml-auto flex items-center gap-3">
                      <?php if ((int) $foto['capa'] !== 1): ?>
                        <form action="local-fotos7.php?id=<?= $local['id'] ?>" method="post">
                          <input type="hidden" name="acao" value="capa">
                          <input type="hidden" name="foto" value="<?= $foto['id'] ?>">
                          <button type="submit" class="text-marca hover:underline">Usar como capa</button>
                        </form>
                      <?php endif; ?>
                      <form action="local-fotos7.php?id=<?= $local['id'] ?>" method="post"
                            data-apagar="<?= htmlspecialchars($descricao) ?>">
                        <input type="hidden" name="acao" value="apagar">
                        <input type="hidden" name="foto" value="<?= $foto['id'] ?>">
                        <button type="submit" class="text-red-700 hover:underline">
                          Apagar<span class="sr-only"> <?= htmlspecialchars($descricao) ?></span>
                        </button>
                      </form>
                    </div>
                  </div>
                </div>

              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      <?php endif; ?>

    </div>
  </main>

  <!-- Caixa de confirmação (como na lista de locais) -->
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
    // 1. Pré-visualização das fotografias escolhidas (várias).
    //    campo.files é uma lista: percorre-se como um array.
    const campoFotos = document.querySelector('#fotos');
    const preVisualizacao = document.querySelector('#pre-visualizacao');

    if (campoFotos) {
      campoFotos.addEventListener('change', function () {
        preVisualizacao.innerHTML = '';
        Array.from(campoFotos.files).forEach(function (ficheiro) {
          const imagem = document.createElement('img');
          imagem.src = URL.createObjectURL(ficheiro);
          imagem.alt = ficheiro.name;
          imagem.className = 'h-20 w-28 rounded border border-slate-200 object-cover';
          preVisualizacao.append(imagem);
        });
      });
    }

    // 2. Confirmação antes de apagar, com a caixa <dialog> (igual à lista de locais).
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
