<?php
// Aragem Admin · passo-a-passo/passo2/local.php · Locais, passo 2: EDITAR E APAGAR
//
// UMA página para CRIAR e EDITAR um local (no passo 1 havia local-novo.php).
// O que decide é o id no endereço:
//   local.php        → criar: formulário vazio; ao gravar, INSERT
//   local.php?id=3   → editar: formulário preenchido com o que está na base; ao gravar, UPDATE
// O formulário, as validações e as mensagens de erro são os MESMOS nos dois casos:
// é por isso que compensa ter uma só página. Só mudam o título, o texto do botão e o SQL.
//
// - $aEditar = true quando o endereço traz um id. O id é validado (inteiro ≥ 1);
//   se não for válido ou o local não existir: "Local não encontrado" (código HTTP 404).
// - GET a editar: os campos vêm da base. GET a criar: campos vazios.
// - POST: os campos vêm do formulário. Validar → INSERT ou UPDATE → PRG para a lista.
//   O formulário envia para o MESMO endereço (com o ?id= quando se edita),
//   por isso o id não se perde entre o GET e o POST.
// - Código repetido: o UNIQUE da base recusa (PDOException 23000) e o erro aparece no campo.
//   A editar, manter o próprio código não dá erro: o UNIQUE só compara com as OUTRAS linhas.
// - Apagar NÃO está aqui: é uma ação da lista (locais.php).

require __DIR__ . '/../../inc/so-admin.php';

$paginaAtual = 'passo'; // acende "Passo a passo" no menu

$campos = ['nome', 'codigo', 'descricao', 'latitude', 'longitude', 'mar_latitude', 'mar_longitude'];
$dados  = array_fill_keys($campos, '');
$erros  = [];
$erroBd = '';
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
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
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

      <p class="text-xs uppercase tracking-widest text-slate-500"><a href="<?= ADMIN_URL ?>passo-a-passo/" class="hover:underline">Passo a passo</a> · Passo 2 · Editar e apagar</p>
      <h1 class="font-titulo text-3xl font-bold tracking-tight"><?= $titulo ?></h1>
      <?php if ($local !== null): ?>
        <!-- A editar: nome que está na base (não muda enquanto se escreve no formulário) -->
        <p class="mt-1 text-slate-600"><?= htmlspecialchars($local['nome']) ?> · <span class="font-mono text-sm"><?= htmlspecialchars($local['codigo']) ?></span></p>
      <?php endif; ?>
      <p class="mt-1"><a href="locais.php" class="text-sm text-marca hover:underline">← Voltar aos locais</a></p>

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
          </p>
        <?php endif; ?>

        <!-- Envia para o mesmo endereço: a editar leva o ?id=, por isso o POST sabe que local alterar -->
        <form action="<?= $endereco ?>" method="post" class="mt-6 rounded-lg border border-slate-200 bg-white p-6">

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

</body>
</html>
