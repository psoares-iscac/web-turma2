<?php
// Aragem Admin · passo-a-passo/passo3/fotos.php · funções das fotografias (passo 3)
//
// Só funções: não escreve nada nem usa variáveis da página.
// É o único ficheiro "extra" do passo, porque as DUAS páginas precisam destas funções:
//   locais.php → miniatura na lista (urlFoto) e apagar a fotografia com o local (apagarFoto);
//   local.php  → validar (validarFoto), guardar (guardarFoto) e remover (apagarFoto).
//
// O CICLO DE UMA FOTOGRAFIA
//   1. O browser envia o ficheiro (formulário com enctype="multipart/form-data").
//   2. O PHP guarda-o numa pasta temporária e descreve-o em $_FILES['foto'].
//   3. validarFoto()  → chegou bem? é mesmo uma imagem? não é grande demais?
//   4. A página grava o local na base (INSERT ou UPDATE).
//   5. guardarFoto()  → abre a imagem com o GD e grava DUAS versões novas, em JPEG:
//        uploads/locais/<id>.jpg       cabe em 1200 × 1200, sem cortar (para ver em grande)
//        uploads/locais/<id>-mini.jpg  400 × 300 exatos, recortada ao centro (para listas)
//   6. No fim do pedido, o PHP apaga o ficheiro temporário original.
//
// Regras:
// - Uma fotografia por local. Nada fica na base de dados: o ficheiro existir É a informação.
//   (No passo 4, com várias fotografias por local, passa a haver uma tabela.)
// - O nome do ficheiro é o id do local. Nunca se usa o nome que vem do computador do utilizador.
// - À entrada aceita-se JPEG, PNG e WebP, até 2 MB; à saída é sempre JPEG.
//   Por isso basta procurar "<id>.jpg" para saber se o local tem fotografia.
// - O tipo confirma-se com getimagesize(), que lê o conteúdo do ficheiro.
//   A extensão e $_FILES['foto']['type'] vêm do browser e podem ser falsos.
// - Gravar de novo com o GD também "limpa" o ficheiro: algo disfarçado de imagem não sobrevive.
//
// Requer a extensão GD (confirmar com: php -m). No PHP para Windows em zip,
// é preciso tirar o ; da linha extension=gd no php.ini. No XAMPP já vem ativa.

const PASTA_FOTOS     = __DIR__ . '/../../../uploads/locais'; // no disco (uploads/ na raiz do Aragem)
const FOTO_MAX_BYTES  = 2 * 1024 * 1024; // 2 MB (o upload_max_filesize de origem do PHP)
const FOTO_MAX_PIXEIS = 25_000_000;      // 25 megapíxeis: acima disto o GD pode esgotar a memória
const GRANDE_MAX      = 1200;            // lado maior da versão grande (o site tem no máximo 1152 px)
const MINI_LARGURA    = 400;
const MINI_ALTURA     = 300;
const QUALIDADE_JPEG  = 82;              // 0–100: 80–85 é um bom equilíbrio entre qualidade e tamanho


// Endereço para o <img src="…">, ou null se o local não tiver fotografia.
//   urlFoto(6)          → /uploads/locais/6.jpg?v=…
//   urlFoto(6, '-mini') → /uploads/locais/6-mini.jpg?v=…
// O ?v=… é a hora a que o ficheiro foi gravado. Como o nome é sempre o mesmo, sem isto
// o browser continuava a mostrar a fotografia antiga (a que tem em cache) depois de a substituir.
function urlFoto(int $id, string $versao = ''): ?string
{
    $nome = $id . $versao . '.jpg';
    if (!file_exists(PASTA_FOTOS . '/' . $nome)) {
        return null;
    }
    return RAIZ_URL . 'uploads/locais/' . $nome . '?v=' . filemtime(PASTA_FOTOS . '/' . $nome);
}


// Apaga as duas versões (se existirem).
function apagarFoto(int $id): void
{
    foreach ([$id . '.jpg', $id . '-mini.jpg'] as $nome) {
        if (file_exists(PASTA_FOTOS . '/' . $nome)) {
            unlink(PASTA_FOTOS . '/' . $nome);
        }
    }
}


// Valida o ficheiro enviado. Devolve '' se estiver bem, ou a mensagem de erro.
// Chama-se ANTES de gravar o local: um erro aqui é um erro do formulário, como os outros campos.
function validarFoto(array $ficheiro): string
{
    // Sem GD não é possível tratar a imagem. Melhor dizê-lo claramente.
    if (!function_exists('imagecreatetruecolor')) {
        return 'O servidor não tem a extensão GD ativa: não é possível tratar imagens.';
    }

    // O PHP diz em 'error' como correu a receção do ficheiro.
    if ($ficheiro['error'] === UPLOAD_ERR_INI_SIZE || $ficheiro['error'] === UPLOAD_ERR_FORM_SIZE) {
        return 'A fotografia tem mais de 2 MB.';            // maior que o upload_max_filesize
    }
    if ($ficheiro['error'] === UPLOAD_ERR_PARTIAL) {
        return 'O envio da fotografia ficou a meio. Tente outra vez.';
    }
    if ($ficheiro['error'] !== UPLOAD_ERR_OK) {             // pasta temporária em falta, disco cheio…
        return 'Não foi possível receber a fotografia (erro ' . $ficheiro['error'] . ').';
    }

    if ($ficheiro['size'] > FOTO_MAX_BYTES) {
        return 'A fotografia tem mais de 2 MB.';
    }

    // getimagesize lê o cabeçalho do ficheiro: devolve false se não for uma imagem.
    // Se for, devolve [0 => largura, 1 => altura, 'mime' => tipo real, …].
    $info = getimagesize($ficheiro['tmp_name']);
    if ($info === false || !in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
        return 'O ficheiro tem de ser uma imagem JPEG, PNG ou WebP.';
    }

    // Um ficheiro pequeno pode ter muitos píxeis (o JPEG/PNG está comprimido).
    // Aberta pelo GD, cada píxel ocupa ~4 bytes de memória: 25 Mpx ≈ 100 MB.
    if ($info[0] * $info[1] > FOTO_MAX_PIXEIS) {
        return 'A imagem tem demasiados píxeis (' . $info[0] . ' × ' . $info[1] . ').';
    }

    return '';
}


// Guarda a fotografia enviada (já validada) como fotografia do local $id.
// Grava as duas versões em JPEG; se já havia fotografia, fica substituída (mesmo nome).
// Devolve true se correu bem.
function guardarFoto(array $ficheiro, int $id): bool
{
    $temporario = $ficheiro['tmp_name'];

    // Segurança: só ficheiros que chegaram mesmo por upload a este pedido.
    if (!is_uploaded_file($temporario)) {
        return false;
    }
    if (!is_dir(PASTA_FOTOS) && !mkdir(PASTA_FOTOS, 0755, true)) {
        return false;
    }

    // --- 1. Abrir a imagem, conforme o tipo REAL ---
    $tipo   = getimagesize($temporario)['mime'];
    $imagem = match ($tipo) {
        'image/jpeg' => imagecreatefromjpeg($temporario),
        'image/png'  => imagecreatefrompng($temporario),
        'image/webp' => imagecreatefromwebp($temporario),
    };
    if ($imagem === false) {
        return false;
    }

    // --- 2. Endireitar fotografias de telemóvel ---
    // O sensor grava sempre "deitado" e o ficheiro diz, numa etiqueta EXIF, como rodar.
    // O GD ignora essa etiqueta: sem isto, muitas fotografias apareciam de lado.
    if ($tipo === 'image/jpeg' && function_exists('exif_read_data')) {
        $exif = @exif_read_data($temporario); // @: muitos ficheiros não têm EXIF, e isso não é erro
        $imagem = match ($exif['Orientation'] ?? 1) {
            3       => imagerotate($imagem, 180, 0),
            6       => imagerotate($imagem, -90, 0),
            8       => imagerotate($imagem, 90, 0),
            default => $imagem,
        };
    }

    $largura = imagesx($imagem);
    $altura  = imagesy($imagem);
    $branco  = 0xFFFFFF; // fundo branco: o JPEG não tem transparência (num PNG ficaria preto)

    // --- 3. Versão grande: reduzir até caber em 1200 × 1200, sem cortar ---
    // O fator é o MENOR dos dois: assim os dois lados cabem.
    // O 1 impede de aumentar: uma imagem pequena fica com o tamanho que tem.
    //   Ex.: 4000 × 3000 → min(1200/4000, 1200/3000, 1) = 0,3 → 1200 × 900
    $fator        = min(GRANDE_MAX / $largura, GRANDE_MAX / $altura, 1);
    $larguraNova  = (int) round($largura * $fator);
    $alturaNova   = (int) round($altura * $fator);

    $grande = imagecreatetruecolor($larguraNova, $alturaNova);
    imagefill($grande, 0, 0, $branco);
    imagecopyresampled($grande, $imagem, 0, 0, 0, 0, $larguraNova, $alturaNova, $largura, $altura);

    // --- 4. Miniatura: 400 × 300 exatos, reduzir até COBRIR e cortar o que sobra, ao centro ---
    // Agora o fator é o MAIOR dos dois: assim os dois lados cobrem o retângulo.
    //   Ex.: 1600 × 900 → max(400/1600, 300/900) = 1/3.
    //        Da original usa-se 1200 × 900 (= 400 × 300 a dividir por 1/3), ao centro:
    //        cortam-se 200 px de cada lado.
    $fator        = max(MINI_LARGURA / $largura, MINI_ALTURA / $altura);
    $larguraUsada = (int) round(MINI_LARGURA / $fator);  // parte da original que se aproveita
    $alturaUsada  = (int) round(MINI_ALTURA / $fator);
    $x            = (int) (($largura - $larguraUsada) / 2); // canto onde começa, para ficar ao centro
    $y            = (int) (($altura - $alturaUsada) / 2);

    $mini = imagecreatetruecolor(MINI_LARGURA, MINI_ALTURA);
    imagefill($mini, 0, 0, $branco);
    imagecopyresampled($mini, $imagem, 0, 0, $x, $y, MINI_LARGURA, MINI_ALTURA, $larguraUsada, $alturaUsada);

    // --- 5. Gravar as duas versões em JPEG ---
    return imagejpeg($grande, PASTA_FOTOS . '/' . $id . '.jpg', QUALIDADE_JPEG)
        && imagejpeg($mini, PASTA_FOTOS . '/' . $id . '-mini.jpg', QUALIDADE_JPEG);
}
