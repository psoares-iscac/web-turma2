<?php
// Aragem Admin · inc/fotos.php · funções das fotografias (versão final)
//
// Só constantes e funções: não escreve nada nem usa variáveis da página.
// Usado por locais.php (apagar um local apaga os ficheiros das suas fotografias)
// e por local.php (carregar várias fotografias, tornar capa, apagar uma fotografia).
// É o passo4/fotos.php do passo a passo, com mais uma função pequena (apagarFicheirosFoto).
//
//   carregarFoto()        → o ciclo completo de UMA fotografia enviada:
//                           validar → (transação) linha na base → ficheiros → (fim da transação)
//   gravarVersoes()       → o trabalho do GD: versão grande + miniatura, em JPEG
//   apagarFicheirosFoto() → apaga <id>.jpg e <id>-mini.jpg
//
// Ficheiros: uploads/fotos/<id da fotografia>.jpg (cabe em 1200 × 1200) e <id>-mini.jpg (400 × 300).
// Tabela: fotos (bd/fotos.sql; criar com php bd/criar-fotos.php).

const PASTA_FOTOS     = __DIR__ . '/../../uploads/fotos'; // no disco (uploads/ na raiz do Aragem)
const FOTO_MAX_BYTES  = 2 * 1024 * 1024; // 2 MB por fotografia
const FOTO_MAX_PIXEIS = 25_000_000;      // 25 megapíxeis: acima disto o GD pode esgotar a memória
const GRANDE_MAX      = 1200;            // lado maior da versão grande
const MINI_LARGURA    = 400;
const MINI_ALTURA     = 300;
const QUALIDADE_JPEG  = 82;

// O ciclo completo de UMA fotografia enviada, para o local $localId:
//   validar → (transação) linha na base → ficheiros → (fim da transação).
// Devolve o id da nova fotografia (número) se correu bem, ou a mensagem de erro (texto).
function carregarFoto(PDO $bd, int $localId, array $ficheiro): int|string
{
    // --- 1. Validar (como no passo 3) ---
    if (!function_exists('imagecreatetruecolor')) {
        return 'o servidor não tem a extensão GD ativa.';
    }
    if ($ficheiro['error'] === UPLOAD_ERR_INI_SIZE || $ficheiro['error'] === UPLOAD_ERR_FORM_SIZE) {
        return 'tem mais de 2 MB.';
    }
    if ($ficheiro['error'] === UPLOAD_ERR_PARTIAL) {
        return 'o envio ficou a meio.';
    }
    if ($ficheiro['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($ficheiro['tmp_name'])) {
        return 'não foi possível receber o ficheiro (erro ' . $ficheiro['error'] . ').';
    }
    if ($ficheiro['size'] > FOTO_MAX_BYTES) {
        return 'tem mais de 2 MB.';
    }
    $info = getimagesize($ficheiro['tmp_name']); // tipo REAL, lido do conteúdo
    if ($info === false || !in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
        return 'tem de ser uma imagem JPEG, PNG ou WebP.';
    }
    if ($info[0] * $info[1] > FOTO_MAX_PIXEIS) {
        return 'tem demasiados píxeis (' . $info[0] . ' × ' . $info[1] . ').';
    }

    // --- 2. Linha na base + ficheiros, numa transação ---
    // O nome do ficheiro é o id da linha, por isso a linha tem de existir primeiro.
    // Se os ficheiros falharem, o rollBack() faz desaparecer a linha:
    // nunca fica uma fotografia na base sem ficheiro.
    $novaFoto = null;
    $bd->beginTransaction();
    try {
        // Próxima posição na galeria e: este local já tem capa?
        $consulta = $bd->prepare('SELECT COALESCE(MAX(ordem), 0) + 1 AS ordem, COALESCE(MAX(capa), 0) AS tem_capa
                                  FROM fotos WHERE local_id = :local');
        $consulta->execute(['local' => $localId]);
        $atual = $consulta->fetch();

        $consulta = $bd->prepare('INSERT INTO fotos (local_id, ordem, capa) VALUES (:local, :ordem, :capa)');
        $consulta->execute([
            'local' => $localId,
            'ordem' => $atual['ordem'],
            'capa'  => $atual['tem_capa'] ? 0 : 1, // a primeira fotografia do local fica a ser a capa
        ]);
        $novaFoto = (int) $bd->lastInsertId();

        if (!gravarVersoes($ficheiro['tmp_name'], $info['mime'], $novaFoto)) {
            throw new RuntimeException('ficheiros');
        }

        $bd->commit(); // tudo certo: a linha fica
        return $novaFoto;
    } catch (RuntimeException $e) { // apanha também PDOException (é subclasse)
        $bd->rollBack(); // a linha inserida desaparece
        if ($novaFoto !== null) {
            apagarFicheirosFoto($novaFoto); // e algum ficheiro que tenha ficado a meio
        }
        return 'não foi possível guardar.';
    }
}

// Abre a imagem com o GD e grava as duas versões em JPEG (igual ao guardarFoto do passo 3):
//   uploads/fotos/<id>.jpg       cabe em 1200 × 1200, sem cortar
//   uploads/fotos/<id>-mini.jpg  400 × 300 exatos, recortada ao centro
// Devolve true se correu bem.
function gravarVersoes(string $temporario, string $tipo, int $id): bool
{
    if (!is_dir(PASTA_FOTOS) && !mkdir(PASTA_FOTOS, 0755, true)) {
        return false;
    }

    // --- 1. Abrir, conforme o tipo REAL ---
    $imagem = match ($tipo) {
        'image/jpeg' => imagecreatefromjpeg($temporario),
        'image/png'  => imagecreatefrompng($temporario),
        'image/webp' => imagecreatefromwebp($temporario),
    };
    if ($imagem === false) {
        return false;
    }

    // --- 2. Endireitar fotografias de telemóvel (etiqueta EXIF) ---
    if ($tipo === 'image/jpeg' && function_exists('exif_read_data')) {
        $exif = @exif_read_data($temporario);
        $imagem = match ($exif['Orientation'] ?? 1) {
            3       => imagerotate($imagem, 180, 0),
            6       => imagerotate($imagem, -90, 0),
            8       => imagerotate($imagem, 90, 0),
            default => $imagem,
        };
    }

    $largura = imagesx($imagem);
    $altura  = imagesy($imagem);
    $branco  = 0xFFFFFF; // o JPEG não tem transparência

    // --- 3. Versão grande: o MENOR fator (cabe), nunca aumenta (o 1) ---
    $fator       = min(GRANDE_MAX / $largura, GRANDE_MAX / $altura, 1);
    $larguraNova = (int) round($largura * $fator);
    $alturaNova  = (int) round($altura * $fator);
    $grande = imagecreatetruecolor($larguraNova, $alturaNova);
    imagefill($grande, 0, 0, $branco);
    imagecopyresampled($grande, $imagem, 0, 0, 0, 0, $larguraNova, $alturaNova, $largura, $altura);

    // --- 4. Miniatura: o MAIOR fator (cobre) e corta ao centro ---
    $fator        = max(MINI_LARGURA / $largura, MINI_ALTURA / $altura);
    $larguraUsada = (int) round(MINI_LARGURA / $fator);
    $alturaUsada  = (int) round(MINI_ALTURA / $fator);
    $x            = (int) (($largura - $larguraUsada) / 2);
    $y            = (int) (($altura - $alturaUsada) / 2);
    $mini = imagecreatetruecolor(MINI_LARGURA, MINI_ALTURA);
    imagefill($mini, 0, 0, $branco);
    imagecopyresampled($mini, $imagem, 0, 0, $x, $y, MINI_LARGURA, MINI_ALTURA, $larguraUsada, $alturaUsada);

    // --- 5. Gravar ---
    return imagejpeg($grande, PASTA_FOTOS . "/$id.jpg", QUALIDADE_JPEG)
        && imagejpeg($mini, PASTA_FOTOS . "/$id-mini.jpg", QUALIDADE_JPEG);
}


// Apaga as duas versões de uma fotografia (se existirem).
// ATENÇÃO: apaga só os FICHEIROS. A linha na tabela fotos apaga-se com SQL
// (DELETE FROM fotos, ou o ON DELETE CASCADE quando se apaga o local).
function apagarFicheirosFoto(int $id): void
{
    foreach (["$id.jpg", "$id-mini.jpg"] as $nome) {
        if (file_exists(PASTA_FOTOS . '/' . $nome)) {
            unlink(PASTA_FOTOS . '/' . $nome);
        }
    }
}
