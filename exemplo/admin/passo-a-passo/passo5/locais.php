<?php
// Aragem Admin · passo-a-passo/passo5/locais.php · Locais, passo 5: ARQUIVAR
//
// Arquivar um local é escondê-lo do site SEM o apagar ("soft delete"):
// os relatos e as fotografias ficam, e pode-se reativar a qualquer momento.
// É também a resposta aos locais com relatos, que o passo 2 não deixava apagar.
//
// Este passo centra-se SÓ no arquivar: não se criam, editam nem apagam locais,
// nem há fotografias. Um ficheiro, sem funções, que se lê de cima a baixo:
//   1. Ligar à base.
//   2. Ações (POST): arquivar ou reativar → PRG.
//   3. Mostrar (GET): uma só lista, com os ativos primeiro e os arquivados no fim, a cinzento.
//
// Base de dados: coluna arquivado_em na tabela locais (bd/arquivar.sql).
// Se ainda não existir: php bd/criar-arquivo.php
//   arquivado_em = NULL                  → local ativo (aparece no site)
//   arquivado_em = '2026-12-01 13:40:00' → arquivado desde essa data (não aparece)
// Uma coluna só responde a duas perguntas: SE está arquivado e DESDE QUANDO.
//
// ATENÇÃO ao NULL em SQL: compara-se com IS NULL / IS NOT NULL, nunca com = NULL.
//   WHERE arquivado_em = NULL    → nunca é verdade (nem para os NULL!): não devolve nada
//   WHERE arquivado_em IS NULL   → os ativos
//
// Sem confirmação: arquivar desfaz-se com um clique (a caixa <dialog> fica para o que é definitivo).
//
// No SITE PÚBLICO, todas as consultas de locais passam a precisar de
//   … FROM locais WHERE arquivado_em IS NULL …
// Basta esquecer uma página para o local "arquivado" voltar a aparecer: é o custo do soft delete.

require __DIR__ . '/../../inc/so-admin.php';

$paginaAtual = 'passo'; // acende "Passo a passo" no menu


// =============================================================================
// 1. LIGAR À BASE
// =============================================================================

$erroBd = '';
$locais = [];

try {
    require __DIR__ . '/../../inc/ligacao.php';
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
        // O nome, só para a mensagem (e para saber se o local existe).
        $local = false;
        if ($id !== false) {
            $consulta = $bd->prepare('SELECT nome FROM locais WHERE id = :id');
            $consulta->execute(['id' => $id]);
            $local = $consulta->fetch();
        }

        if ($local === false) {
            $_SESSION['flash_erro'] = 'Local não encontrado.';

        } elseif ($acao === 'arquivar') {
            // datetime('now', 'localtime') → data e hora atuais do computador, em texto.
            // "AND arquivado_em IS NULL": se já estava arquivado, não muda nada
            // (sem isto, carregar duas vezes substituía a data original).
            $consulta = $bd->prepare("UPDATE locais SET arquivado_em = datetime('now', 'localtime')
                                      WHERE id = :id AND arquivado_em IS NULL");
            $consulta->execute(['id' => $id]);

            // rowCount() = quantas linhas o UPDATE alterou (0 ou 1 aqui).
            if ($consulta->rowCount() === 1) {
                $_SESSION['flash'] = 'Local "' . $local['nome'] . '" arquivado. Deixa de aparecer no site.';
            } else {
                $_SESSION['flash_erro'] = 'O local "' . $local['nome'] . '" já estava arquivado.';
            }

        } elseif ($acao === 'reativar') {
            // Voltar a pôr NULL = voltar a ser ativo.
            $consulta = $bd->prepare('UPDATE locais SET arquivado_em = NULL
                                      WHERE id = :id AND arquivado_em IS NOT NULL');
            $consulta->execute(['id' => $id]);

            if ($consulta->rowCount() === 1) {
                $_SESSION['flash'] = 'Local "' . $local['nome'] . '" reativado. Volta a aparecer no site.';
            } else {
                $_SESSION['flash_erro'] = 'O local "' . $local['nome'] . '" já estava ativo.';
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
        // Ordenar primeiro por "está arquivado?" (0 = não, 1 = sim) e depois pelo nome:
        // os ativos ficam todos em cima, os arquivados todos no fim.
        $locais = $bd->query('SELECT id, codigo, nome, descricao, arquivado_em
                              FROM locais
                              ORDER BY arquivado_em IS NOT NULL, nome')->fetchAll();

        // Contar os dois grupos numa só consulta.
        // (arquivado_em IS NULL) vale 1 ou 0 em cada linha: somar dá quantos são.
        $totais = $bd->query('SELECT COALESCE(SUM(arquivado_em IS NULL), 0)     AS ativos,
                                     COALESCE(SUM(arquivado_em IS NOT NULL), 0) AS arquivados
                              FROM locais')->fetch();
    } catch (PDOException $e) {
        $erroBd = str_contains($e->getMessage(), 'no such column: arquivado_em')
            ? 'A coluna arquivado_em ainda não existe na base de dados. Na raiz do Aragem, corra: php bd/criar-arquivo.php'
            : 'Não foi possível ler a base de dados. ' . $e->getMessage();
    }
}

$jaMostrouSeparador = false; // para escrever a linha "Arquivados" uma só vez, antes do primeiro
?>
<!DOCTYPE html>
<html lang="pt-PT">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Arquivar locais · Aragem Admin</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,700&family=IBM+Plex+Mono:wght@400;500&family=IBM+Plex+Sans:wght@400;500;600&display=swap">
  <link rel="stylesheet" href="<?= ADMIN_URL ?>css/output.css">
</head>
<body class="bg-fundo text-texto font-texto antialiased min-h-screen grid grid-cols-[15rem_1fr]">

  <?php require __DIR__ . '/../../inc/menu.php'; ?>

  <main class="px-10 py-10">
    <div class="max-w-6xl">

      <p class="text-xs uppercase tracking-widest text-slate-500"><a href="<?= ADMIN_URL ?>passo-a-passo/" class="hover:underline">Passo a passo</a> · Passo 5 · Arquivar</p>
      <h1 class="font-titulo text-3xl font-bold tracking-tight">Locais</h1>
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
        <div class="mt-6 overflow-x-auto rounded-lg border border-slate-200 bg-white">
          <table class="w-full text-sm">
            <thead class="whitespace-nowrap bg-slate-50 text-left text-xs uppercase tracking-wider text-slate-500">
              <tr>
                <th scope="col" class="px-4 py-3 font-medium">Nome</th>
                <th scope="col" class="px-4 py-3 font-medium">Código</th>
                <th scope="col" class="px-4 py-3 font-medium">Descrição</th>
                <th scope="col" class="px-4 py-3 font-medium">Estado</th>
                <th scope="col" class="px-4 py-3 font-medium"><span class="sr-only">Ação</span></th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
              <?php foreach ($locais as $local): ?>
                <?php $arquivado = ($local['arquivado_em'] !== null); ?>

                <?php if ($arquivado && !$jaMostrouSeparador): ?>
                  <?php $jaMostrouSeparador = true; ?>
                  <!-- Separador: aparece uma vez, antes do primeiro arquivado (a lista vem ordenada) -->
                  <tr class="bg-slate-50">
                    <th scope="colgroup" colspan="5" class="px-4 py-2 text-left text-xs font-medium uppercase tracking-wider text-slate-500">
                      Arquivados
                    </th>
                  </tr>
                <?php endif; ?>

                <!-- Os arquivados ficam a cinzento -->
                <tr class="<?= $arquivado ? 'text-slate-400' : 'hover:bg-slate-50' ?>">
                  <td class="px-4 py-3 font-medium"><?= htmlspecialchars($local['nome']) ?></td>
                  <td class="px-4 py-3 font-mono"><?= htmlspecialchars($local['codigo']) ?></td>
                  <td class="px-4 py-3"><?= htmlspecialchars($local['descricao']) ?></td>
                  <td class="whitespace-nowrap px-4 py-3">
                    <?php if ($arquivado): ?>
                      <!-- A data vem da base como "2026-12-01 13:40:00": mostra-se 01/12/2026 -->
                      Arquivado a <?= date('d/m/Y', strtotime($local['arquivado_em'])) ?>
                    <?php else: ?>
                      <span class="text-emerald-700">Ativo</span>
                    <?php endif; ?>
                  </td>
                  <td class="whitespace-nowrap px-4 py-3 text-right">
                    <!-- Arquivar e reativar são alterações: formulário POST para esta mesma página -->
                    <form action="locais.php" method="post">
                      <input type="hidden" name="acao" value="<?= $arquivado ? 'reativar' : 'arquivar' ?>">
                      <input type="hidden" name="id" value="<?= $local['id'] ?>">
                      <button type="submit" class="text-marca hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-foco">
                        <?= $arquivado ? 'Reativar' : 'Arquivar' ?><span class="sr-only"> <?= htmlspecialchars($local['nome']) ?></span>
                      </button>
                    </form>
                  </td>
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
