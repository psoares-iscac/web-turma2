<?php
// Aragem Admin · local-apagar5.php · Locais, fase 5: FOTOGRAFIA
//
// Em relação a local-apagar4.php: depois de apagar o local, apaga também a fotografia
// (apagarFoto, em inc/fotos5.php). Sem isto, o ficheiro ficava esquecido na pasta.
//
// Esta página não mostra nada: recebe o pedido, apaga (ou não) e volta à lista.
//
// - Só aceita POST. Apagar é uma alteração: nunca por uma ligação (GET), que um browser,
//   uma pré-visualização ou um robô podem abrir sem ninguém carregar em nada.
// - O id vem num campo escondido do formulário da lista.
// - Só se apagam locais SEM relatos. Quem garante a regra é a base:
//     relatos.local_id REFERENCES locais(id)  +  PRAGMA foreign_keys = ON (inc/ligacao.php)
//   Se o local tiver relatos, o DELETE falha com PDOException (SQLSTATE 23000).
//   A lista já nem mostra o botão nesses casos; isto protege quem forçar o pedido.
//   ATENÇÃO: sem o PRAGMA, o SQLite apagava o local e deixava os relatos "órfãos".
// - No fim: PRG. Mensagem na sessão e regresso a locais5.php.
//     $_SESSION['flash']      → sucesso (verde)
//     $_SESSION['flash_erro'] → não foi possível (vermelho)

require __DIR__ . '/inc/so-admin.php';
require __DIR__ . '/inc/fotos5.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: locais5.php');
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

header('Location: locais5.php');
exit;
