<?php
// Aragem Admin · index.php
// Quem abre /admin/ vai para o painel (que, sem sessão, manda para entrar.php).

header('Location: painel.php');
exit;
