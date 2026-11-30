<?php
// Aragem Admin · inc/fotos6.php · funções das fotografias (fase 6: REDIMENSIONAR)
//
// Em relação a inc/fotos5.php:
// - A fotografia já não se guarda tal como veio. O PHP (extensão GD) abre-a e grava
//   DUAS versões novas, sempre em JPEG, lado a lado na mesma pasta:
//     uploads/locais/<id>.jpg       → cabe em 1200 × 1200, sem cortar (para ver em grande)
//     uploads/locais/<id>-mini.jpg  → 400 × 300 exatos, recortada ao centro (para listas)
//   As pastas não têm significado: o nome é o id e a versão pequena distingue-se pelo
//   sufixo -mini. (Na fase 7, com a tabela fotos, a regra é a mesma, com o id da fotografia.)
// - Como o formato é sempre JPEG, deixa de ser preciso procurar três extensões.
// - Voltar a gravar a imagem também a "limpa": um ficheiro disfarçado de imagem
//   não sobrevive a ser aberto e gravado de novo pelo GD.
// - Fotografias tiradas com telemóvel: corrige a rotação (orientação EXIF).
// - Mesma pasta da fase 5: as fases são versões do mesmo admin, usa-se uma de cada vez.
//   (Uma fotografia da fase 5 em .png ou .webp não é vista pela fase 6, que só usa .jpg.)
//
// Requer a extensão GD (confirmar com: php -m). No PHP para Windows em zip,
// é preciso tirar o ; da linha extension=gd no php.ini. No XAMPP já vem ativa.

const FOTO_MAX_BYTES  = 2 * 1024 * 1024; // 2 MB (o upload_max_filesize de origem do PHP)
const FOTO_MAX_PIXEIS = 25_000_000;      // 25 megapíxeis: acima disto o GD pode esgotar a memória
const FOTO_TIPOS      = ['image/jpeg', 'image/png', 'image/webp']; // tipos aceites à entrada

const GRANDE_MAX      = 1200; // lado maior da versão grande, em píxeis
                              // (o conteúdo do site tem no máximo 1152 px de largura: max-w-6xl)
const MINI_LARGURA    = 400;
const MINI_ALTURA     = 300;
const QUALIDADE_JPEG  = 82;   // 0–100: 80–85 é um bom equilíbrio entre qualidade e tamanho

// --- Pastas e endereços ----------------------------------------------------

function pastaFotos(): string
{
    return __DIR__ . '/../../uploads/locais';
}

// Nome do ficheiro de cada versão: "6.jpg" ou "6-mini.jpg".
function nomeFoto(int $id, bool $miniatura = false): string
{
    return $miniatura ? "$id-mini.jpg" : "$id.jpg";
}

// O local tem fotografia?
function temFoto(int $id): bool
{
    return file_exists(pastaFotos() . '/' . nomeFoto($id));
}

// Endereço para o <img src="…">, ou null. $miniatura = true → versão pequena.
// O ?v=… muda sempre que o ficheiro muda (o nome é sempre o mesmo, ver fase 5).
function urlFoto(int $id, bool $miniatura = false): ?string
{
    if (!temFoto($id)) {
        return null;
    }
    // Uma fotografia .jpg da fase 5 não tem miniatura: nesse caso usa-se a grande.
    if ($miniatura && !file_exists(pastaFotos() . '/' . nomeFoto($id, true))) {
        $miniatura = false;
    }
    $nome = nomeFoto($id, $miniatura);
    return '../uploads/locais/' . $nome . '?v=' . filemtime(pastaFotos() . '/' . $nome);
}

// Apaga as duas versões.
function apagarFoto(int $id): void
{
    foreach ([nomeFoto($id), nomeFoto($id, true)] as $nome) {
        if (file_exists(pastaFotos() . '/' . $nome)) {
            unlink(pastaFotos() . '/' . $nome);
        }
    }
}

// --- Receber e validar (como na fase 5, mais duas verificações) -----------

function fotoEnviada(array $ficheiro): bool
{
    return ($ficheiro['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
}

function validarFoto(array $ficheiro): string
{
    // Novo: sem GD não é possível redimensionar. Melhor dizê-lo claramente.
    if (!function_exists('imagecreatetruecolor')) {
        return 'O servidor não tem a extensão GD ativa: não é possível tratar imagens.';
    }

    switch ($ficheiro['error']) {
        case UPLOAD_ERR_OK:
            break;
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return 'A fotografia tem mais de 2 MB.';
        case UPLOAD_ERR_PARTIAL:
            return 'O envio da fotografia ficou a meio. Tente outra vez.';
        default:
            return 'Não foi possível receber a fotografia (erro ' . $ficheiro['error'] . ').';
    }

    if ($ficheiro['size'] > FOTO_MAX_BYTES) {
        return 'A fotografia tem mais de 2 MB.';
    }

    $info = getimagesize($ficheiro['tmp_name']);
    if ($info === false || !in_array($info['mime'], FOTO_TIPOS, true)) {
        return 'O ficheiro tem de ser uma imagem JPEG, PNG ou WebP.';
    }

    // Novo: um ficheiro pequeno pode ter muitos píxeis (o JPEG/PNG está comprimido).
    // Aberta pelo GD, cada píxel ocupa ~4 bytes de memória: 25 Mpx ≈ 100 MB.
    if ($info[0] * $info[1] > FOTO_MAX_PIXEIS) {
        return 'A imagem tem demasiados píxeis (' . $info[0] . ' × ' . $info[1] . ').';
    }

    return '';
}

// --- Tratar a imagem com GD -----------------------------------------------

// Abre o ficheiro como imagem GD, conforme o tipo.
function abrirImagem(string $caminho, string $tipo): GdImage|false
{
    return match ($tipo) {
        'image/jpeg' => imagecreatefromjpeg($caminho),
        'image/png'  => imagecreatefrompng($caminho),
        'image/webp' => imagecreatefromwebp($caminho),
        default      => false,
    };
}

// Fotografias de telemóvel: o sensor grava sempre "deitado" e o ficheiro diz,
// numa etiqueta EXIF, como deve ser rodado. O GD ignora essa etiqueta,
// por isso, sem isto, muitas fotografias apareciam de lado.
function corrigirOrientacao(GdImage $imagem, string $caminho, string $tipo): GdImage
{
    if ($tipo !== 'image/jpeg' || !function_exists('exif_read_data')) {
        return $imagem;
    }
    $exif = @exif_read_data($caminho); // @: muitos ficheiros não têm EXIF, e isso não é erro
    return match ($exif['Orientation'] ?? 1) {
        3       => imagerotate($imagem, 180, 0),
        6       => imagerotate($imagem, -90, 0),
        8       => imagerotate($imagem, 90, 0),
        default => $imagem,
    };
}

// Imagem nova (vazia) com fundo branco.
// Branco porque o JPEG não tem transparência: as zonas transparentes de um PNG
// ficariam pretas.
function telaBranca(int $largura, int $altura): GdImage
{
    $tela = imagecreatetruecolor($largura, $altura);
    imagefill($tela, 0, 0, imagecolorallocate($tela, 255, 255, 255));
    return $tela;
}

// Reduz para caber num quadrado de $maximo × $maximo, mantendo a proporção.
// Nunca aumenta: uma imagem pequena fica com o tamanho que tem.
//   Ex.: 4000 × 3000 com máximo 1200 → fator = min(1200/4000, 1200/3000) = 0,3 → 1200 × 900
function reduzirParaCaber(GdImage $origem, int $maximo): GdImage
{
    $largura = imagesx($origem);
    $altura  = imagesy($origem);
    $fator   = min($maximo / $largura, $maximo / $altura, 1); // o 1 impede de aumentar

    $novaLargura = (int) round($largura * $fator);
    $novaAltura  = (int) round($altura * $fator);

    $destino = telaBranca($novaLargura, $novaAltura);
    imagecopyresampled($destino, $origem, 0, 0, 0, 0, $novaLargura, $novaAltura, $largura, $altura);
    return $destino;
}

// Miniatura com o tamanho EXATO pedido: reduz até cobrir e corta o que sobra, ao centro.
//   Ex.: 1600 × 1200 para 400 × 300 → mesma proporção (4:3), não corta nada.
//        1600 × 900  para 400 × 300 → fator = max(400/1600, 300/900) = 1/3;
//        da origem usa-se 1200 × 900 (= 400 × 300 a dividir por 1/3), centrado:
//        corta 200 px de cada lado.
function recortarAoCentro(GdImage $origem, int $largura, int $altura): GdImage
{
    $larguraOrigem = imagesx($origem);
    $alturaOrigem  = imagesy($origem);
    $fator = max($largura / $larguraOrigem, $altura / $alturaOrigem);

    // Que parte da origem vai ser usada (em píxeis da origem)
    $larguraUsada = (int) round($largura / $fator);
    $alturaUsada  = (int) round($altura / $fator);
    $x = (int) (($larguraOrigem - $larguraUsada) / 2);
    $y = (int) (($alturaOrigem - $alturaUsada) / 2);

    $destino = telaBranca($largura, $altura);
    imagecopyresampled($destino, $origem, 0, 0, $x, $y, $largura, $altura, $larguraUsada, $alturaUsada);
    return $destino;
}

// Guarda a fotografia enviada (já validada): grava as duas versões em JPEG.
// Devolve true se correu bem.
function guardarFoto(array $ficheiro, int $id): bool
{
    // Segurança: só ficheiros que chegaram mesmo por upload
    // (é o que move_uploaded_file verificava na fase 5).
    if (!is_uploaded_file($ficheiro['tmp_name'])) {
        return false;
    }

    if (!is_dir(pastaFotos()) && !mkdir(pastaFotos(), 0755, true)) {
        return false;
    }

    $tipo   = getimagesize($ficheiro['tmp_name'])['mime'];
    $imagem = abrirImagem($ficheiro['tmp_name'], $tipo);
    if ($imagem === false) {
        return false;
    }
    $imagem = corrigirOrientacao($imagem, $ficheiro['tmp_name'], $tipo);

    $grande    = reduzirParaCaber($imagem, GRANDE_MAX);
    $miniatura = recortarAoCentro($imagem, MINI_LARGURA, MINI_ALTURA);

    return imagejpeg($grande, pastaFotos() . '/' . nomeFoto($id), QUALIDADE_JPEG)
        && imagejpeg($miniatura, pastaFotos() . '/' . nomeFoto($id, true), QUALIDADE_JPEG);
    // O ficheiro temporário original é apagado pelo PHP no fim do pedido.
}

function envioDemasiadoGrande(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST'
        && empty($_POST)
        && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
}
