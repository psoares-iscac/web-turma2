<?php
// Aragem Admin · inc/ligacao.php
// Ligação à base de dados do Aragem. Escrita de raiz para o admin:
// a ÚNICA coisa partilhada com o site público é o ficheiro aragem.sqlite.
//
// Não escreve nada para o browser. Se a base não existir, lança uma exceção
// e é a página que decide o que mostrar (try/catch).
//
// Uso:  require __DIR__ . '/inc/ligacao.php';   // fica disponível $bd

$caminhoBd = __DIR__ . '/../../bd/aragem.sqlite';

// Sem esta verificação, o PDO criava um ficheiro vazio no lugar da base.
if (!file_exists($caminhoBd)) {
    throw new RuntimeException('A base de dados não existe.');
}

$bd = new PDO('sqlite:' . $caminhoBd, null, null, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$bd->exec('PRAGMA foreign_keys = ON');
