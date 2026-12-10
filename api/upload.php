<?php
/**
 * Endpoint dedicado à receção de imagens capturadas pela webcam (SBC).
 * Recebe um pedido POST (multipart/form-data) com o campo "imagem",
 * guarda a última captura em api/files/webcam/captura.jpg e regista a hora em hora.txt.
 */

header('Content-Type: text/plain; charset=utf-8');

// Carrega as constantes e o fuso horário configurados no projeto
require_once dirname(__DIR__) . '/config/dispositivos.php';

// Aceita apenas pedidos HTTP POST
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo 'Erro: Método HTTP não permitido. Utilize POST.';
    exit();
}

// Verifica se o ficheiro foi enviado sob o campo "imagem"
if (!isset($_FILES['imagem'])) {
    http_response_code(400);
    echo 'Erro: Nenhum ficheiro recebido no campo "imagem".';
    exit();
}

$ficheiro =$_FILES['imagem'];

// Verifica se ocorreu algum erro durante o upload HTTP
if ($ficheiro['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo 'Erro no envio do ficheiro (código ' . (int) $ficheiro['error'] . ').';
    exit();
}

// Garante que o ficheiro veio efetivamente de um upload HTTP válido
if (!is_uploaded_file($ficheiro['tmp_name'])) {
    http_response_code(400);
    echo 'Erro: Origem do ficheiro inválida.';
    exit();
}

// Garante que a pasta de destino existe
$pasta_webcam = PASTA_FILES . '/webcam';
if (!is_dir($pasta_webcam)) {
    http_response_code(500);
    echo 'Erro: Diretório da webcam não encontrado no servidor.';
    exit();
}

$destino_imagem =$pasta_webcam . '/captura.jpg';
$ficheiro_hora  =$pasta_webcam . '/hora.txt';

// Move a imagem recebida para substituir a última captura disponível no dashboard
if (move_uploaded_file($ficheiro['tmp_name'], $destino_imagem)) {$hora_atual = date('Y-m-d H:i:s');
    file_put_contents($ficheiro_hora,$hora_atual, LOCK_EX);

    http_response_code(200);
    echo 'Imagem da webcam recebida e guardada com sucesso!';
} else {
    http_response_code(500);
    echo 'Erro interno ao guardar a imagem da webcam.';
}