<?php
// Aragem Admin · local-apagar7.php · Locais, fase 7: GALERIA
//
// Em relação a local-apagar4.php:
// - Antes de apagar, guarda os ids das fotografias do local.
// - O DELETE do local apaga as linhas da tabela fotos sozinho (ON DELETE CASCADE),
//   mas NÃO os ficheiros: esses apaga-os o PHP, depois de o DELETE correr bem.
//
// Só POST; só se apagam locais SEM relatos (FOREIGN KEY + PRAGMA foreign_keys = ON);
// PRG com mensagem flash.

require __DIR__ . '/inc/so-admin.php';
require __DIR__ . '/inc/fotos7.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: locais7.php');
    exit;
}

$id    = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$local = false; // o local a apagar (fica false se não existir)

try {
    require __DIR__ . '/inc/ligacao.php';

    // Ir buscar o nome antes de apagar, para a mensagem (e para saber se existe).
    if ($id !== false) {
        $consulta = $bd->prepare('SELECT nome FROM locais WHERE id = :id');
        $consulta->execute(['id' => $id]);
        $local = $consulta->fetch();
    }

    if ($local === false) {
        $_SESSION['flash_erro'] = 'Local não encontrado. Pode já ter sido apagado.';
    } else {
        // Os ids das fotografias, para apagar os ficheiros depois.
        $consulta = $bd->prepare('SELECT id FROM fotos WHERE local_id = :id');
        $consulta->execute(['id' => $id]);
        $idsFotos = $consulta->fetchAll(PDO::FETCH_COLUMN); // só a coluna id: [14, 15, 16]

        // O CASCADE apaga também as linhas da tabela fotos.
        $consulta = $bd->prepare('DELETE FROM locais WHERE id = :id');
        $consulta->execute(['id' => $id]);

        // Só depois de o DELETE correr bem: se falhar (tem relatos), as fotografias ficam.
        foreach ($idsFotos as $idFoto) {
            apagarFoto((int) $idFoto);
        }

        $_SESSION['flash'] = 'Local "' . $local['nome'] . '" apagado.';
    }
} catch (PDOException $e) {
    // Primeiro o PDOException (é subclasse de RuntimeException).
    // 23000 = violação de uma restrição; aqui é a FOREIGN KEY: o local tem relatos.
    if ($e->getCode() === '23000') {
        $_SESSION['flash_erro'] = 'Não é possível apagar "' . $local['nome'] . '": tem relatos associados.';
    } else {
        $_SESSION['flash_erro'] = 'Não foi possível apagar o local. ' . $e->getMessage();
    }
} catch (RuntimeException $e) {
    // A base não existe (lançada por inc/ligacao.php).
    $_SESSION['flash_erro'] = $e->getMessage();
}

header('Location: locais7.php');
exit;
