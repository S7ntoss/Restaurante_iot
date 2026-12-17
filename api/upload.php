<?php
/**
 * Endpoint dedicado à receção de imagens capturadas pela webcam (SBC) ou simulador.
 * Recebe um pedido POST (multipart/form-data) com o campo "imagem":
 *  - Valida tamanho (<= 1000 kB) e formato real (.jpg / .png);
 *  - Guarda uma cópia datada em api/files/webcam/historico/ (máx. 20 capturas);
 *  - Atualiza api/files/webcam/captura.jpg e hora.txt para o dashboard.
 */

header('Content-Type: text/plain; charset=utf-8');

// Carrega as constantes e o fuso horário configurados no projeto
require_once dirname(__DIR__) . '/config/dispositivos.php';

// 1000 kB (cumpre tanto 1000 kB decimais como 1000 KiB binários)
define('UPLOAD_MAX_BYTES', 1000000);
define('MAX_IMAGENS_HISTORICO', 20);

// Aceita apenas pedidos HTTP POST
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo 'Erro: Método HTTP não permitido. Utilize POST.';
    exit();
}

// Verifica se o ficheiro foi enviado sob o campo "imagem"
if (!isset($_FILES['imagem']) || !is_array($_FILES['imagem'])) {
    http_response_code(400);
    echo 'Erro: Nenhum ficheiro recebido no campo "imagem".';
    exit();
}

$ficheiro = $_FILES['imagem'];
$codigo_erro = (int) ($ficheiro['error'] ?? UPLOAD_ERR_NO_FILE);

// Verifica erros de upload HTTP (incluindo limites do php.ini)
if ($codigo_erro !== UPLOAD_ERR_OK) {
    if ($codigo_erro === UPLOAD_ERR_INI_SIZE || $codigo_erro === UPLOAD_ERR_FORM_SIZE) {
        http_response_code(413);
        echo 'Erro: A imagem excede o limite máximo permitido de 1000 kB.';
    } else {
        http_response_code(400);
        echo 'Erro no envio do ficheiro (código ' . $codigo_erro . ').';
    }
    exit();
}

// Valida o tamanho do ficheiro (<= 1000 kB)
$tamanho = (int) ($ficheiro['size'] ?? 0);
if ($tamanho <= 0 || $tamanho > UPLOAD_MAX_BYTES) {
    http_response_code(413);
    echo 'Erro: Tamanho de imagem inválido. O limite máximo é 1000 kB.';
    exit();
}

// Garante que o ficheiro veio efetivamente de um upload HTTP válido
$tmp = (string) ($ficheiro['tmp_name'] ?? '');
if ($tmp === '' || !is_uploaded_file($tmp)) {
    http_response_code(400);
    echo 'Erro: Origem do ficheiro inválida.';
    exit();
}

// 1.ª validação: extensão declarada (.jpg, .jpeg ou .png)
$extensao_original = strtolower(pathinfo((string) ($ficheiro['name'] ?? ''), PATHINFO_EXTENSION));
if (!in_array($extensao_original, ['jpg', 'jpeg', 'png'], true)) {
    http_response_code(415);
    echo 'Erro: Formato não suportado. Envie apenas imagens .jpg ou .png.';
    exit();
}

// 2.ª validação: assinatura/conteúdo real da imagem
$info_imagem = @getimagesize($tmp);
if ($info_imagem === false || !in_array($info_imagem[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
    http_response_code(415);
    echo 'Erro: O ficheiro enviado não é uma imagem JPEG ou PNG válida.';
    exit();
}

// 3.ª validação: tipo MIME real via finfo (quando a extensão fileinfo está ativa)
if (class_exists('finfo')) {
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmp);
    if (!in_array($mime, ['image/jpeg', 'image/png'], true)) {
        http_response_code(415);
        echo 'Erro: Tipo MIME não permitido. Utilize apenas JPEG ou PNG.';
        exit();
    }
}

// Garante que as pastas de destino existem
$pasta_webcam = PASTA_FILES . '/webcam';
$pasta_historico = $pasta_webcam . '/historico';

foreach ([$pasta_webcam, $pasta_historico] as $pasta) {
    if (!is_dir($pasta) && !mkdir($pasta, 0755, true) && !is_dir($pasta)) {
        http_response_code(500);
        echo 'Erro: Não foi possível criar o diretório da webcam no servidor.';
        exit();
    }
}

// Define o nome padronizado esperado pela galeria.php
$ext_destino = ($info_imagem[2] === IMAGETYPE_PNG) ? 'png' : 'jpg';
$nome_historico = 'captura_' . date('Ymd_His') . '_' . bin2hex(random_bytes(2)) . '.' . $ext_destino;
$caminho_historico = $pasta_historico . '/' . $nome_historico;

// Move a imagem recebida para o histórico
if (!move_uploaded_file($tmp, $caminho_historico)) {
    http_response_code(500);
    echo 'Erro interno ao guardar a imagem no histórico.';
    exit();
}

// Atualiza captura.jpg para o dashboard (converte PNG -> JPEG se GD estiver disponível)
$destino_imagem = $pasta_webcam . '/captura.jpg';
$atualizado_ok = false;

if ($info_imagem[2] === IMAGETYPE_PNG && function_exists('imagecreatefrompng') && function_exists('imagejpeg')) {
    $img_origem = @imagecreatefrompng($caminho_historico);
    if ($img_origem !== false) {
        $largura = imagesx($img_origem);
        $altura = imagesy($img_origem);
        $fundo = imagecreatetruecolor($largura, $altura);
        if ($fundo !== false) {
            $branco = imagecolorallocate($fundo, 255, 255, 255);
            imagefill($fundo, 0, 0, $branco);
            imagecopy($fundo, $img_origem, 0, 0, 0, 0, $largura, $altura);
            $atualizado_ok = imagejpeg($fundo, $destino_imagem, 85);
        }
    }
}

if (!$atualizado_ok) {
    $atualizado_ok = copy($caminho_historico, $destino_imagem);
}

if (!$atualizado_ok) {
    http_response_code(500);
    echo 'Erro interno ao atualizar captura.jpg da webcam.';
    exit();
}

// Regista a data/hora da última captura
$ficheiro_hora = $pasta_webcam . '/hora.txt';
file_put_contents($ficheiro_hora, date('Y-m-d H:i:s'), LOCK_EX);

// Rotação do histórico: mantém apenas as 20 capturas mais recentes
$entradas = @scandir($pasta_historico);
if ($entradas !== false) {
    $padrao = '/^captura_\d{8}_\d{6}_[a-f0-9]{4}\.(jpg|png)$/';
    $registos = array_values(array_filter(
        $entradas,
        static function (string $nome) use ($padrao): bool {
            return (bool) preg_match($padrao, $nome);
        }
    ));
    sort($registos, SORT_STRING);

    $excesso = count($registos) - MAX_IMAGENS_HISTORICO;
    for ($i = 0; $i < $excesso; $i++) {
        @unlink($pasta_historico . '/' . $registos[$i]);
    }
}

http_response_code(200);
echo 'Imagem da webcam recebida e guardada com sucesso!';
