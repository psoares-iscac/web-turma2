<?php
// Aragem Admin · local-novo5.php · Locais, fase 5: FOTOGRAFIA
//
// Em relação a local-novo4.php:
// - Campo opcional "Fotografia" (<input type="file">). Para enviar ficheiros o formulário
//   precisa de enctype="multipart/form-data"; sem isso, $_FILES chega vazio.
// - O ficheiro valida-se ANTES do INSERT (validarFoto, em inc/fotos5.php), junto com os
//   outros campos. Só se grava no disco DEPOIS do INSERT, porque o nome é o id do local
//   e o id só existe depois de inserir: $bd->lastInsertId().
// - Pré-visualização: um pequeno script mostra a imagem escolhida antes de enviar
//   (URL.createObjectURL), sem a mandar ao servidor.
// - Envio maior do que o post_max_size do php.ini: o PHP deita fora $_POST e $_FILES.
//   envioDemasiadoGrande() deteta esse caso para mostrar uma mensagem.
//
// Das fases anteriores (mantém-se): validação no servidor, código repetido (UNIQUE → 23000),
// PRG com mensagem flash.

require __DIR__ . '/inc/so-admin.php';
require __DIR__ . '/inc/fotos5.php';

$paginaAtual = 'locais5'; // página secundária da fase 5: acende "5 · Fotografia" no menu

$campos = ['nome', 'codigo', 'descricao', 'latitude', 'longitude', 'mar_latitude', 'mar_longitude'];
$dados  = array_fill_keys($campos, ''); // todos os campos começam vazios
$erros  = [];
$erroBd = '';
$erroEnvio = ''; // pedido maior do que o post_max_size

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

if (envioDemasiadoGrande()) {
    $erroEnvio = 'O envio é demasiado grande e o servidor recusou-o. Escolha uma fotografia mais pequena (até 2 MB).';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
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
    $foto = $_FILES['foto'] ?? ['error' => UPLOAD_ERR_NO_FILE];
    if (fotoEnviada($foto)) {
        $erroFoto = validarFoto($foto);
        if ($erroFoto !== '') {
            $erros['foto'] = $erroFoto;
        }
    }

    // --- Gravar ---
    if (count($erros) === 0) {
        try {
            require __DIR__ . '/inc/ligacao.php';

            $sql = 'INSERT INTO locais (codigo, nome, descricao, latitude, longitude, mar_latitude, mar_longitude)
                    VALUES (:codigo, :nome, :descricao, :latitude, :longitude, :mar_latitude, :mar_longitude)';
            $consulta = $bd->prepare($sql);
            $consulta->execute([
                'codigo'        => $dados['codigo'],
                'nome'          => $dados['nome'],
                'descricao'     => $dados['descricao'],
                'latitude'      => $latitude,
                'longitude'     => $longitude,
                'mar_latitude'  => $marLatitude,  // null → NULL na base
                'mar_longitude' => $marLongitude,
            ]);

            // A fotografia grava-se agora: o nome do ficheiro é o id que a base acabou de dar.
            $id = (int) $bd->lastInsertId();
            if (fotoEnviada($foto) && !guardarFoto($foto, $id)) {
                $_SESSION['flash_erro'] = 'O local foi criado, mas não foi possível guardar a fotografia.';
            }

            // PRG: mensagem para mostrar uma vez na lista, e redirecionar.
            $_SESSION['flash'] = 'Local "' . $dados['nome'] . '" criado.';
            header('Location: locais5.php');
            exit;
        } catch (PDOException $e) {
            // ATENÇÃO à ordem dos catch: PDOException é uma subclasse de RuntimeException,
            // por isso tem de vir PRIMEIRO. Ao contrário, era apanhada pelo catch de baixo.
            //
            // 23000 = violação de uma restrição; aqui só pode ser o código repetido (UNIQUE).
            if ($e->getCode() === '23000') {
                $erros['codigo'] = 'Já existe um local com o código "' . $dados['codigo'] . '".';
            } else {
                $erroBd = 'Não foi possível gravar o local. ' . $e->getMessage();
            }
        } catch (RuntimeException $e) {
            // A base não existe (lançada por inc/ligacao.php).
            $erroBd = $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-PT">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Novo local · Aragem Admin</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,700&family=IBM+Plex+Mono:wght@400;500&family=IBM+Plex+Sans:wght@400;500;600&display=swap">
  <link rel="stylesheet" href="css/output.css">
</head>
<body class="bg-fundo text-texto font-texto antialiased min-h-screen grid grid-cols-[15rem_1fr]">

  <?php require __DIR__ . '/inc/menu.php'; ?>

  <main class="px-10 py-10">
    <div class="max-w-2xl">

      <p class="text-xs uppercase tracking-widest text-slate-500">Fase 5 · Fotografia</p>
      <h1 class="font-titulo text-3xl font-bold tracking-tight">Novo local</h1>
      <p class="mt-1"><a href="locais5.php" class="text-sm text-marca hover:underline">← Voltar aos locais</a></p>

      <?php if ($erroEnvio !== ''): ?>
        <p class="mt-6 rounded border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
          <?= htmlspecialchars($erroEnvio) ?>
        </p>
      <?php elseif ($erroBd !== ''): ?>
        <p class="mt-6 rounded border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
          <?= htmlspecialchars($erroBd) ?>
        </p>
      <?php elseif (count($erros) > 0): ?>
        <p class="mt-6 rounded border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
          O local não foi gravado. Corrija os campos assinalados.
          <?php if (!isset($erros['foto'])): ?>
            Se tinha escolhido uma fotografia, escolha-a outra vez: o browser não a guarda.
          <?php endif; ?>
        </p>
      <?php endif; ?>

      <!-- enctype="multipart/form-data": obrigatório para enviar ficheiros -->
      <form action="local-novo5.php" method="post" enctype="multipart/form-data" class="mt-6 rounded-lg border border-slate-200 bg-white p-6">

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

        <fieldset class="mt-8">
          <legend class="font-titulo text-lg font-bold">Fotografia <span class="font-texto text-sm font-normal text-slate-500">(opcional)</span></legend>
          <p class="mb-3 text-sm text-slate-500">JPEG, PNG ou WebP, até 2 MB.</p>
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
            Criar local
          </button>
          <a href="locais5.php" class="text-sm text-slate-600 hover:underline">Cancelar</a>
        </div>
      </form>

    </div>
  </main>

  <script>
    // Pré-visualização da fotografia escolhida, antes de enviar.
    // URL.createObjectURL cria um endereço temporário para o ficheiro que está no
    // computador do utilizador: nada é enviado ao servidor.
    const campoFoto = document.querySelector('#foto');
    const preVisualizacao = document.querySelector('#pre-visualizacao');

    campoFoto.addEventListener('change', function () {
      const ficheiro = campoFoto.files[0];
      if (ficheiro) {
        preVisualizacao.src = URL.createObjectURL(ficheiro);
        preVisualizacao.hidden = false;
      } else {
        preVisualizacao.hidden = true;
      }
    });
  </script>

</body>
</html>
