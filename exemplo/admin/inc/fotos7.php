<?php
// Aragem Admin · inc/fotos7.php · funções das fotografias (fase 7: GALERIA)
//
// Em relação a inc/fotos6.php:
// - As fotografias passam a estar na tabela fotos (várias por local).
//   O número do ficheiro é o id da FOTOGRAFIA, não o do local:
//     uploads/fotos/14.jpg       → versão grande (lado maior até 1200 px)
//     uploads/fotos/14-mini.jpg  → miniatura (400 × 300, recortada ao centro)
//   A que local pertence a fotografia está só na base (fotos.local_id).
// - Nova: ficheirosEnviados(), para receber vários ficheiros de uma vez (<input multiple>).
// - O resto (validar, abrir, rodar, reduzir, recortar, gravar) é igual à fase 6:
//   as funções de redimensionar passam para aqui sem nenhuma alteração.
//
// Requer a extensão GD (confirmar com: php -m).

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
    return __DIR__ . '/../../uploads/fotos';
}

// Nome do ficheiro de cada versão: "14.jpg" ou "14-mini.jpg" ($id = id da fotografia).
function nomeFoto(int $id, bool $miniatura = false): string
{
    return $miniatura ? "$id-mini.jpg" : "$id.jpg";
}

// Endereço para o <img src="…">, ou null se o ficheiro não existir.
// Aqui cada fotografia nova tem um id novo (o nome nunca se repete),
// por isso já não é preciso o ?v=… da fase 5 e 6.
function urlFoto(int $id, bool $miniatura = false): ?string
{
    $nome = nomeFoto($id, $miniatura);
    return file_exists(pastaFotos() . '/' . $nome) ? '../uploads/fotos/' . $nome : null;
}

// Apaga os dois ficheiros de uma fotografia (a linha da tabela apaga-se à parte).
function apagarFoto(int $id): void
{
    foreach ([nomeFoto($id), nomeFoto($id, true)] as $nome) {
        if (file_exists(pastaFotos() . '/' . $nome)) {
            unlink(pastaFotos() . '/' . $nome);
        }
    }
}

// --- Receber e validar (como na fase 5, mais duas verificações) -----------

// Com <input type="file" name="fotos[]" multiple>, o PHP organiza $_FILES['fotos']
// por PROPRIEDADE e não por ficheiro:
//   ['name' => ['a.jpg', 'b.png'], 'tmp_name' => ['/tmp/x', '/tmp/y'], 'error' => [0, 0], …]
// Esta função "vira" o array, para se poder percorrer um ficheiro de cada vez:
//   [ ['name' => 'a.jpg', 'tmp_name' => '/tmp/x', 'error' => 0, …],
//     ['name' => 'b.png', 'tmp_name' => '/tmp/y', 'error' => 0, …] ]
// Os campos deixados vazios (UPLOAD_ERR_NO_FILE) ficam de fora.
function ficheirosEnviados(array $campo): array
{
    $ficheiros = [];
    foreach (array_keys($campo['name'] ?? []) as $i) {
        $ficheiro = [
            'name'     => $campo['name'][$i],
            'tmp_name' => $campo['tmp_name'][$i],
            'error'    => $campo['error'][$i],
            'size'     => $campo['size'][$i],
        ];
        if (fotoEnviada($ficheiro)) {
            $ficheiros[] = $ficheiro;
        }
    }
    return $ficheiros;
}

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

// Guarda a fotografia enviada (já validada) com o id da fotografia:
// grava as duas versões em JPEG. Igual à fase 6.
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

// Mensagem para um erro da base. Caso especial: a tabela fotos ainda não foi criada
// (é nova na fase 7 e pertence ao esquema do site).
function mensagemErroBd(Throwable $e): string
{
    if (str_contains($e->getMessage(), 'no such table: fotos')) {
        return 'A tabela fotos ainda não existe na base de dados. Na raiz do Aragem, corra o bd/fotos.sql '
             . '(o comando está no início desse ficheiro).';
    }
    return 'Erro na base de dados. ' . $e->getMessage();
}
