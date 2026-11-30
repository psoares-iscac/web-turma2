<?php
// Aragem Admin · inc/fotos5.php · funções das fotografias (fase 5)
//
// Só funções: não escreve nada nem usa variáveis da página.
// Usado pelas quatro páginas da fase 5 (lista, novo, editar, apagar).
// Na fase 6 (redimensionar) haverá um inc/fotos6.php com as mesmas funções, alteradas.
//
// Regras:
// - Uma fotografia por local, em uploads/locais/ na raiz do Aragem (pasta partilhada com o site).
// - O nome do ficheiro é o id do local + a extensão do tipo REAL da imagem: 3.jpg, 7.webp…
//   Nunca se usa o nome que vem do computador do utilizador.
// - Tipos aceites: JPEG, PNG e WebP, até 2 MB.
// - O tipo confirma-se com getimagesize(), que lê o conteúdo do ficheiro.
//   A extensão e $_FILES['foto']['type'] vêm do browser e podem ser falsos.

const FOTO_MAX_BYTES = 2 * 1024 * 1024; // 2 MB
const FOTO_TIPOS     = [                // tipo real → extensão com que se grava
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
];

// Pasta das fotografias no disco (uploads/locais/ na raiz do Aragem).
function pastaFotos(): string
{
    return __DIR__ . '/../../uploads/locais';
}

// Nome do ficheiro da fotografia de um local ("3.jpg"), ou null se não tiver.
// Como a extensão depende do tipo, experimenta as três.
function fotoDoLocal(int $id): ?string
{
    foreach (FOTO_TIPOS as $extensao) {
        if (file_exists(pastaFotos() . "/$id.$extensao")) {
            return "$id.$extensao";
        }
    }
    return null;
}

// Endereço para usar no <img src="…"> a partir das páginas do admin, ou null.
// O ?v=… muda sempre que o ficheiro muda: sem isto, ao substituir a fotografia
// (mesmo nome!) o browser continuava a mostrar a antiga, que tem em cache.
function urlFoto(int $id): ?string
{
    $ficheiro = fotoDoLocal($id);
    if ($ficheiro === null) {
        return null;
    }
    return '../uploads/locais/' . $ficheiro . '?v=' . filemtime(pastaFotos() . '/' . $ficheiro);
}

// Apaga a fotografia de um local (qualquer que seja a extensão).
function apagarFoto(int $id): void
{
    foreach (FOTO_TIPOS as $extensao) {
        $caminho = pastaFotos() . "/$id.$extensao";
        if (file_exists($caminho)) {
            unlink($caminho);
        }
    }
}

// Foi escolhido um ficheiro no campo? (UPLOAD_ERR_NO_FILE = campo deixado vazio)
function fotoEnviada(array $ficheiro): bool
{
    return ($ficheiro['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
}

// Valida o ficheiro enviado. Devolve '' se estiver bem, ou a mensagem de erro.
function validarFoto(array $ficheiro): string
{
    switch ($ficheiro['error']) {
        case UPLOAD_ERR_OK:
            break;
        case UPLOAD_ERR_INI_SIZE:   // maior que upload_max_filesize do php.ini
        case UPLOAD_ERR_FORM_SIZE:
            return 'A fotografia tem mais de 2 MB.';
        case UPLOAD_ERR_PARTIAL:
            return 'O envio da fotografia ficou a meio. Tente outra vez.';
        default:                    // pasta temporária em falta, disco cheio…
            return 'Não foi possível receber a fotografia (erro ' . $ficheiro['error'] . ').';
    }

    if ($ficheiro['size'] > FOTO_MAX_BYTES) {
        return 'A fotografia tem mais de 2 MB.';
    }

    // getimagesize lê o cabeçalho do ficheiro: devolve false se não for uma imagem.
    $info = getimagesize($ficheiro['tmp_name']);
    if ($info === false || !isset(FOTO_TIPOS[$info['mime']])) {
        return 'O ficheiro tem de ser uma imagem JPEG, PNG ou WebP.';
    }

    return '';
}

// Guarda o ficheiro enviado (já validado) como fotografia do local.
// Apaga primeiro a anterior: pode ter outra extensão (ex.: era 3.png, passa a 3.jpg).
// Devolve true se correu bem.
function guardarFoto(array $ficheiro, int $id): bool
{
    if (!is_dir(pastaFotos()) && !mkdir(pastaFotos(), 0755, true)) {
        return false;
    }

    $extensao = FOTO_TIPOS[getimagesize($ficheiro['tmp_name'])['mime']];

    apagarFoto($id);
    // move_uploaded_file só aceita ficheiros que chegaram mesmo por upload (segurança).
    return move_uploaded_file($ficheiro['tmp_name'], pastaFotos() . "/$id.$extensao");
}

// O pedido era maior do que o post_max_size do php.ini?
// Nesse caso o PHP deita fora TUDO: $_POST e $_FILES chegam vazios, sem nenhum aviso.
function envioDemasiadoGrande(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST'
        && empty($_POST)
        && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
}
