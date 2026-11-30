<?php
$ficheiroBD = __DIR__ . '/aragem.sqlite';

if(!file_exists($ficheiroBD)){
    //http_response_code(500);
    $mensagem = 'Erro ao ligar à base de dados: ';
    die;
}


$bd = new PDO('sqlite:' . $ficheiroBD);
$bd->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);




