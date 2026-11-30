<?php
// Aragem Admin · local-apagar6.php · Locais, fase 6: REDIMENSIONAR
//
// Igual a local-apagar5.php; apagarFoto() (em inc/fotos6.php) apaga agora as duas versões.
//
// Só POST; só se apagam locais SEM relatos (FOREIGN KEY + PRAGMA foreign_keys = ON);
// a fotografia só se apaga depois de o DELETE correr bem; PRG com mensagem flash.

require __DIR__ . '/inc/so-admin.php';
require __DIR__ . '/inc/fotos6.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: locais6.php');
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
        $consulta = $bd->prepare('DELETE FROM locais WHERE id = :id');
        $consulta->execute(['id' => $id]);

        // Só depois de o DELETE correr bem: se falhar (tem relatos), a fotografia fica.
        apagarFoto($id);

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

header('Location: locais6.php');
exit;
