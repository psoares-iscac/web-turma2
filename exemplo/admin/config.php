<?php
// Aragem Admin · config.php
// Dados do único administrador. Não há tabela: são constantes.
//
// A palavra-passe NUNCA fica em texto. Guarda-se só o hash, gerado uma vez no terminal:
//   php -r "echo password_hash('admin2026', PASSWORD_DEFAULT);"
// e verificado no login com password_verify().
//
// Dados de teste: admin@exemplo.pt / admin2026

const ADMIN_EMAIL    = 'admin@exemplo.pt';
const ADMIN_PASSE    = '$2y$10$EHicj1THVuoXRIWXlJ6OG.1tWU/j51haYn4cgi7pZl8EGINU7FP6C';
const ADMIN_TELEFONE = '912 345 123';

// Código enviado por "SMS" (simulado)
const CODIGO_VALIDADE   = 300; // segundos (5 minutos)
const CODIGO_TENTATIVAS = 3;
