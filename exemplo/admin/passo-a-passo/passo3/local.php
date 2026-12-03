<?php
// Aragem Admin · passo-a-passo/passo3/local.php · Locais, passo 3: FOTOGRAFIA
//
// Criar e editar um local, agora com UMA fotografia (opcional), redimensionada pelo PHP.
//
// Em relação ao passo 2:
// - O formulário tem enctype="multipart/form-data": sem isto o ficheiro não é enviado
//   (só o nome dele). O ficheiro chega em $_FILES['foto'], não em $_POST.
// - Secção "Fotografia":
//     a criar, ou a editar um local sem fotografia → só o campo para escolher;
//     a editar um local com fotografia → mostra-a, com "Remover fotografia" e o campo para substituir.
//   Pré-visualização da imagem escolhida, antes de enviar (URL.createObjectURL, no script do fim).
// - O ciclo da fotografia (pormenores em fotos.php):
//     1. validarFoto() JUNTO com os outros campos: erros do upload, tamanho, tipo REAL, píxeis;
//     2. só se não houver erros: INSERT ou UPDATE do local;
//     3. só se o INSERT/UPDATE correu bem: guardarFoto() grava <id>.jpg (1200 px) e
//        <id>-mini.jpg (400 × 300). A criar, o id é o que a base acabou de dar (lastInsertId).
//     "Remover" marcado e nenhum ficheiro novo → apagarFoto().
// - Campo do ficheiro deixado vazio: $_FILES['foto']['error'] é UPLOAD_ERR_NO_FILE.
// - Envio maior do que o post_max_size do php.ini: o PHP deita fora TUDO ($_POST e $_FILES
//   vazios, sem aviso). Deteta-se assim: é POST, $_POST está vazio, mas chegaram dados
//   (CONTENT_LENGTH > 0). Mostra-se uma mensagem.
// - Se houver erros, o browser NÃO volta a preencher o campo do ficheiro: avisa-se.
//
// Do passo 2 (mantém-se): sem ?id= → criar (INSERT); com ?id= → editar (UPDATE);
// id inválido ou inexistente → 404; PRG com mensagem flash; apagar está na lista.

require __DIR__ . '/../../inc/so-admin.php';
require __DIR__ . '/fotos.php';

$paginaAtual = 'passo'; // acende "Passo a passo" no menu

$campos = ['nome', 'codigo', 'descricao', 'latitude', 'longitude', 'mar_latitude', 'mar_longitude'];
$dados  = array_fill_keys($campos, '');
$erros  = [];
$erroBd = '';
$erroEnvio = ''; // envio maior do que o post_max_size
$local  = null; // a editar: o local tal como está na base

// Converte o texto de uma coordenada em número; aceita vírgula ou ponto.
// Devolve null se não for um número válido.
function lerNumero(string $texto): ?float
{
    $numero = filter_var(str_replace(',', '.', $texto), FILTER_VALIDATE_FLOAT);
    return $numero === false ? null : $numero;
}

// Classes do campo: borda vermelha quando tem erro.
function classesCampo(bool $temErro): string
{
    $base = 'w-full rounded border px-3 py-2 focus:outline-none focus-visible:ring-2 focus-visible:ring-foco';
    return $base . ($temErro ? ' border-red-500 bg-red-50' : ' border-slate-300 bg-white');
}

// Mensagem de erro de um campo (ou nada).
function erroCampo(array $erros, string $campo): string
{
    if (!isset($erros[$campo])) {
        return '';
    }
    return '<p id="erro-' . $campo . '" class="mt-1 text-sm text-red-700">' . htmlspecialchars($erros[$campo]) . '</p>';
}

// Atributos de acessibilidade quando o campo tem erro.
function ariaErro(array $erros, string $campo): string
{
    return isset($erros[$campo]) ? 'aria-invalid="true" aria-describedby="erro-' . $campo . '"' : '';
}

// --- 1. Criar ou editar? ---
// Sem ?id= no endereço → criar. Com ?id= → editar esse local.
$aEditar = isset($_GET['id']);
// FILTER_VALIDATE_INT devolve false para "abc", "3.5", "-1" (com min_range 1) ou vazio.
$id = $aEditar ? filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;

try {
    require __DIR__ . '/../../inc/ligacao.php';

    if ($aEditar && $id !== false) {
        $consulta = $bd->prepare('SELECT * FROM locais WHERE id = :id');
        $consulta->execute(['id' => $id]);
        $local = $consulta->fetch() ?: null; // fetch() devolve false se não houver linha
    }
} catch (RuntimeException $e) {
    // Apanha as duas: a base inexistente (RuntimeException) e erros do PDO (PDOException é subclasse).
    $erroBd = 'Não foi possível ler a base de dados. ' . $e->getMessage();
}

// A editar um local que não existe (ou id inválido) → 404.
$naoEncontrado = ($aEditar && $erroBd === '' && $local === null);
if ($naoEncontrado) {
    http_response_code(404);
}

// Mostrar o formulário? A criar, sempre (se a base abriu); a editar, só se o local existe.
$mostrarFormulario = ($erroBd === '' && !$naoEncontrado);

// --- 2. Preencher ou gravar ---
if ($mostrarFormulario) {
    // Envio maior do que o post_max_size: POST sem nada em $_POST, mas com dados (ver acima).
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $erroEnvio = 'O envio é demasiado grande e o servidor recusou-o. Escolha uma fotografia mais pequena (até 2 MB).';
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $erroEnvio !== '') {
        // (Envio recusado: trata-se como um GET, porque não chegou nenhum dado.)
        // GET a editar: preencher com o que está na base.
        // Os números passam a texto; NULL (mar) passa a '' → campo vazio.
        // (GET a criar: os campos ficam vazios, como foram iniciados.)
        if ($aEditar) {
            foreach ($campos as $campo) {
                $dados[$campo] = (string) ($local[$campo] ?? '');
            }
        }
    } else {
        foreach ($campos as $campo) {
            $dados[$campo] = trim($_POST[$campo] ?? '');
        }

        // --- Texto ---
        if ($dados['nome'] === '') {
            $erros['nome'] = 'Indique o nome.';
        } elseif (mb_strlen($dados['nome']) > 60) {
            $erros['nome'] = 'O nome tem no máximo 60 caracteres.';
        }

        if ($dados['codigo'] === '') {
            $erros['codigo'] = 'Indique o código.';
        } elseif (strlen($dados['codigo']) > 30) {
            $erros['codigo'] = 'O código tem no máximo 30 caracteres.';
        } elseif (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $dados['codigo'])) {
            $erros['codigo'] = 'Use só letras minúsculas sem acentos, algarismos e hífenes (ex.: praia-da-arrabida).';
        }

        if ($dados['descricao'] === '') {
            $erros['descricao'] = 'Indique a descrição.';
        } elseif (mb_strlen($dados['descricao']) > 100) {
            $erros['descricao'] = 'A descrição tem no máximo 100 caracteres.';
        }

        // --- Coordenadas em terra (obrigatórias) ---
        $latitude  = lerNumero($dados['latitude']);
        $longitude = lerNumero($dados['longitude']);

        if ($latitude === null || $latitude < -90 || $latitude > 90) {
            $erros['latitude'] = 'A latitude é um número entre -90 e 90.';
        }
        if ($longitude === null || $longitude < -180 || $longitude > 180) {
            $erros['longitude'] = 'A longitude é um número entre -180 e 180.';
        }

        // --- Ponto no mar (opcional, mas as duas ou nenhuma) ---
        $marLatitude  = null;
        $marLongitude = null;

        if ($dados['mar_latitude'] !== '' || $dados['mar_longitude'] !== '') {
            $marLatitude  = lerNumero($dados['mar_latitude']);
            $marLongitude = lerNumero($dados['mar_longitude']);

            if ($marLatitude === null || $marLatitude < -90 || $marLatitude > 90) {
                $erros['mar_latitude'] = 'Indique uma latitude entre -90 e 90, ou deixe as duas vazias.';
            }
            if ($marLongitude === null || $marLongitude < -180 || $marLongitude > 180) {
                $erros['mar_longitude'] = 'Indique uma longitude entre -180 e 180, ou deixe as duas vazias.';
            }
        }

        // --- Fotografia (opcional) ---
        $foto        = $_FILES['foto'] ?? ['error' => UPLOAD_ERR_NO_FILE];
        $removerFoto = isset($_POST['remover_foto']); // caixa marcada? (só existe a editar)
        $fotoNova    = $foto['error'] !== UPLOAD_ERR_NO_FILE; // escolheu um ficheiro?
        if ($fotoNova) {
            $erroFoto = validarFoto($foto);
            if ($erroFoto !== '') {
                $erros['foto'] = $erroFoto;
            }
        }

        // --- Gravar ---
        if (count($erros) === 0) {
            $valores = [
                'codigo'        => $dados['codigo'],
                'nome'          => $dados['nome'],
                'descricao'     => $dados['descricao'],
                'latitude'      => $latitude,
                'longitude'     => $longitude,
                'mar_latitude'  => $marLatitude,  // null → NULL na base
                'mar_longitude' => $marLongitude,
            ];

            try {
                if ($aEditar) {
                    $sql = 'UPDATE locais
                            SET codigo = :codigo, nome = :nome, descricao = :descricao,
                                latitude = :latitude, longitude = :longitude,
                                mar_latitude = :mar_latitude, mar_longitude = :mar_longitude
                            WHERE id = :id';
                    $valores['id'] = $id;
                    $mensagem = 'Local "' . $dados['nome'] . '" atualizado.';
                } else {
                    $sql = 'INSERT INTO locais (codigo, nome, descricao, latitude, longitude, mar_latitude, mar_longitude)
                            VALUES (:codigo, :nome, :descricao, :latitude, :longitude, :mar_latitude, :mar_longitude)';
                    $mensagem = 'Local "' . $dados['nome'] . '" criado.';
                }

                $consulta = $bd->prepare($sql);
                $consulta->execute($valores);

                // Só agora se mexe nos ficheiros: o INSERT/UPDATE correu bem.
                // A criar, o nome do ficheiro é o id que a base acabou de dar.
                $idFoto = $aEditar ? $id : (int) $bd->lastInsertId();
                // A mensagem diz onde ficaram os ficheiros (caminho a partir da raiz do Aragem).
                if ($fotoNova) {
                    if (guardarFoto($foto, $idFoto)) {
                        $mensagem .= ' Fotografia guardada em uploads/locais/' . $idFoto . '.jpg'
                                   . ' (miniatura: uploads/locais/' . $idFoto . '-mini.jpg).';
                    } else {
                        $_SESSION['flash_erro'] = 'Os dados foram gravados, mas não foi possível guardar a fotografia.';
                    }
                } elseif ($removerFoto) {
                    apagarFoto($idFoto);
                    $mensagem .= ' Fotografia removida (uploads/locais/' . $idFoto . '.jpg e ' . $idFoto . '-mini.jpg).';
                }

                // PRG: mensagem para mostrar uma vez na lista, e redirecionar.
                $_SESSION['flash'] = $mensagem;
                header('Location: locais.php');
                exit;
            } catch (PDOException $e) {
                // 23000 = violação de uma restrição; aqui só pode ser o código repetido (UNIQUE).
                if ($e->getCode() === '23000') {
                    $erros['codigo'] = ($aEditar ? 'Já existe outro local' : 'Já existe um local')
                                     . ' com o código "' . $dados['codigo'] . '".';
                } else {
                    $erroBd = 'Não foi possível gravar o local. ' . $e->getMessage();
                }
            }
        }
    }
}

// Textos que mudam entre criar e editar.
$titulo   = $aEditar ? 'Editar local' : 'Novo local';
$botao    = $aEditar ? 'Guardar alterações' : 'Criar local';
$endereco = $aEditar ? 'local.php?id=' . $id : 'local.php'; // o formulário envia para aqui
?>
<!DOCTYPE html>
<html lang="pt-PT">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $titulo ?> · Aragem Admin</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,700&family=IBM+Plex+Mono:wght@400;500&family=IBM+Plex+Sans:wght@400;500;600&display=swap">
  <link rel="stylesheet" href="<?= ADMIN_URL ?>css/output.css">
</head>
<body class="bg-fundo text-texto font-texto antialiased min-h-screen grid grid-cols-[15rem_1fr]">

  <?php require __DIR__ . '/../../inc/menu.php'; ?>

  <main class="px-10 py-10">
    <div class="max-w-2xl">

      <p class="text-xs uppercase tracking-widest text-slate-500"><a href="<?= ADMIN_URL ?>passo-a-passo/" class="hover:underline">Passo a passo</a> · Passo 3 · Fotografia</p>
      <h1 class="font-titulo text-3xl font-bold tracking-tight"><?= $titulo ?></h1>
      <?php if ($local !== null): ?>
        <!-- A editar: nome que está na base (não muda enquanto se escreve no formulário) -->
        <p class="mt-1 text-slate-600"><?= htmlspecialchars($local['nome']) ?> · <span class="font-mono text-sm"><?= htmlspecialchars($local['codigo']) ?></span></p>
      <?php endif; ?>
      <p class="mt-1"><a href="locais.php" class="text-sm text-marca hover:underline">← Voltar aos locais</a></p>

      <?php if ($erroEnvio !== ''): ?>
        <p class="mt-6 rounded border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
          <?= htmlspecialchars($erroEnvio) ?>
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

      <?php elseif ($mostrarFormulario): ?>
        <?php if (count($erros) > 0): ?>
          <p class="mt-6 rounded border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
            O local não foi gravado. Corrija os campos assinalados.
            <?php if (!isset($erros['foto'])): ?>
              Se tinha escolhido uma fotografia, escolha-a outra vez: o browser não a guarda.
            <?php endif; ?>
          </p>
        <?php endif; ?>

        <!-- Envia para o mesmo endereço: a editar leva o ?id=, por isso o POST sabe que local alterar -->
        <!-- enctype="multipart/form-data": obrigatório para enviar ficheiros -->
        <form action="<?= $endereco ?>" method="post" enctype="multipart/form-data" class="mt-6 rounded-lg border border-slate-200 bg-white p-6">

          <fieldset class="flex flex-col gap-4">
            <legend class="mb-2 font-titulo text-lg font-bold">Identificação</legend>

            <div>
              <label for="nome" class="mb-1 block text-sm font-medium">Nome</label>
              <input type="text" id="nome" name="nome" required maxlength="60"
                     value="<?= htmlspecialchars($dados['nome']) ?>"
                     class="<?= classesCampo(isset($erros['nome'])) ?>" <?= ariaErro($erros, 'nome') ?>>
              <?= erroCampo($erros, 'nome') ?>
            </div>

            <div>
              <label for="codigo" class="mb-1 block text-sm font-medium">Código</label>
              <input type="text" id="codigo" name="codigo" required maxlength="30"
                     pattern="[a-z0-9]+(-[a-z0-9]+)*" placeholder="praia-da-arrabida"
                     value="<?= htmlspecialchars($dados['codigo']) ?>"
                     class="font-mono <?= classesCampo(isset($erros['codigo'])) ?>" <?= ariaErro($erros, 'codigo') ?>>
              <p class="mt-1 text-xs text-slate-500">Usado nos endereços. Só letras minúsculas sem acentos, algarismos e hífenes.</p>
              <?= erroCampo($erros, 'codigo') ?>
            </div>

            <div>
              <label for="descricao" class="mb-1 block text-sm font-medium">Descrição</label>
              <input type="text" id="descricao" name="descricao" required maxlength="100"
                     placeholder="Setúbal · serra e costa"
                     value="<?= htmlspecialchars($dados['descricao']) ?>"
                     class="<?= classesCampo(isset($erros['descricao'])) ?>" <?= ariaErro($erros, 'descricao') ?>>
              <?= erroCampo($erros, 'descricao') ?>
            </div>
          </fieldset>

          <fieldset class="mt-8">
            <legend class="mb-2 font-titulo text-lg font-bold">Coordenadas em terra</legend>
            <div class="grid grid-cols-2 gap-4">
              <div>
                <label for="latitude" class="mb-1 block text-sm font-medium">Latitude</label>
                <input type="number" id="latitude" name="latitude" required step="any" min="-90" max="90"
                       placeholder="38.48" value="<?= htmlspecialchars($dados['latitude']) ?>"
                       class="font-mono <?= classesCampo(isset($erros['latitude'])) ?>" <?= ariaErro($erros, 'latitude') ?>>
                <?= erroCampo($erros, 'latitude') ?>
              </div>
              <div>
                <label for="longitude" class="mb-1 block text-sm font-medium">Longitude</label>
                <input type="number" id="longitude" name="longitude" required step="any" min="-180" max="180"
                       placeholder="-8.98" value="<?= htmlspecialchars($dados['longitude']) ?>"
                       class="font-mono <?= classesCampo(isset($erros['longitude'])) ?>" <?= ariaErro($erros, 'longitude') ?>>
                <?= erroCampo($erros, 'longitude') ?>
              </div>
            </div>
          </fieldset>

          <fieldset class="mt-8">
            <legend class="font-titulo text-lg font-bold">Ponto no mar <span class="font-texto text-sm font-normal text-slate-500">(opcional)</span></legend>
            <p class="mb-3 text-sm text-slate-500">Só para locais de costa, para a previsão das ondas. Preencha as duas ou nenhuma.</p>
            <div class="grid grid-cols-2 gap-4">
              <div>
                <label for="mar_latitude" class="mb-1 block text-sm font-medium">Latitude</label>
                <input type="number" id="mar_latitude" name="mar_latitude" step="any" min="-90" max="90"
                       value="<?= htmlspecialchars($dados['mar_latitude']) ?>"
                       class="font-mono <?= classesCampo(isset($erros['mar_latitude'])) ?>" <?= ariaErro($erros, 'mar_latitude') ?>>
                <?= erroCampo($erros, 'mar_latitude') ?>
              </div>
              <div>
                <label for="mar_longitude" class="mb-1 block text-sm font-medium">Longitude</label>
                <input type="number" id="mar_longitude" name="mar_longitude" step="any" min="-180" max="180"
                       value="<?= htmlspecialchars($dados['mar_longitude']) ?>"
                       class="font-mono <?= classesCampo(isset($erros['mar_longitude'])) ?>" <?= ariaErro($erros, 'mar_longitude') ?>>
                <?= erroCampo($erros, 'mar_longitude') ?>
              </div>
            </div>
          </fieldset>

          <?php $fotoAtual = $aEditar ? urlFoto($id) : null; ?>
          <fieldset class="mt-8">
            <legend class="font-titulo text-lg font-bold">Fotografia <span class="font-texto text-sm font-normal text-slate-500">(opcional)</span></legend>
            <p class="mb-3 text-sm text-slate-500">JPEG, PNG ou WebP, até 2 MB.</p>

            <?php if ($fotoAtual !== null): ?>
              <img src="<?= htmlspecialchars($fotoAtual) ?>" alt="Fotografia atual de <?= htmlspecialchars($local['nome']) ?>"
                   class="max-h-60 rounded border border-slate-200">
              <label class="mt-3 flex items-center gap-2 text-sm">
                <input type="checkbox" name="remover_foto" value="1" class="h-4 w-4">
                Remover fotografia
              </label>
              <p class="mt-4 mb-1 text-sm font-medium">Substituir por outra</p>
            <?php endif; ?>

            <input type="file" id="foto" name="foto" accept="image/jpeg,image/png,image/webp"
                   class="block w-full text-sm file:mr-4 file:rounded file:border-0 file:bg-slate-100 file:px-4 file:py-2 file:font-medium hover:file:bg-slate-200"
                   <?= ariaErro($erros, 'foto') ?>>
            <?= erroCampo($erros, 'foto') ?>
            <!-- Pré-visualização: o script mostra aqui a imagem escolhida -->
            <img id="pre-visualizacao" src="" alt="Pré-visualização da fotografia escolhida" hidden
                 class="mt-4 max-h-60 rounded border border-slate-200">
          </fieldset>

          <div class="mt-8 flex items-center gap-4">
            <button type="submit" class="rounded bg-marca px-4 py-2 font-medium text-white hover:bg-marca-escura focus:outline-none focus-visible:ring-2 focus-visible:ring-foco focus-visible:ring-offset-2">
              <?= $botao ?>
            </button>
            <a href="locais.php" class="text-sm text-slate-600 hover:underline">Cancelar</a>
          </div>
        </form>
      <?php endif; ?>

    </div>
  </main>

  <script>
    // Pré-visualização da fotografia escolhida, antes de enviar.
    // URL.createObjectURL cria um endereço temporário para o ficheiro que está no
    // computador do utilizador: nada é enviado ao servidor.
    const campoFoto = document.querySelector('#foto');
    const preVisualizacao = document.querySelector('#pre-visualizacao');

    if (campoFoto) { // a página "Local não encontrado" não tem formulário
      campoFoto.addEventListener('change', function () {
        const ficheiro = campoFoto.files[0];
        if (ficheiro) {
          preVisualizacao.src = URL.createObjectURL(ficheiro);
          preVisualizacao.hidden = false;
        } else {
          preVisualizacao.hidden = true;
        }
      });
    }
  </script>

</body>
</html>
