<?php
/**
 * API REST em PHP nativo para o protótipo Restaurante Inteligente.
 * Permite aos dispositivos (SBC Raspberry Pi e MCU) e ao sistema:
 *  - POST: enviar novos valores de sensores ou estados de atuadores (atualiza valor.txt, hora.txt e log.txt);
 *  - GET:  consultar o valor atual de qualquer sensor ou atuador registado.
 */

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');

// Carrega a whitelist de dispositivos e as funções seguras de leitura/escrita em .txt
require_once dirname(__DIR__) . '/config/dispositivos.php';

$metodo = $_SERVER['REQUEST_METHOD'] ?? '';

if ($metodo === 'POST') {

    // 1. Verifica se os parâmetros obrigatórios foram enviados
    if (!isset($_POST['nome'], $_POST['valor'])) {
        http_response_code(400);
        echo 'Erro: Parâmetros em falta (nome e valor são obrigatórios).';
        exit();
    }

    $nome  = trim((string) $_POST['nome']);
    $valor = trim((string) $_POST['valor']);

    // 2. Verifica se nome ou valor estão vazios
    if ($nome === '' || $valor === '') {
        http_response_code(400);
        echo 'Erro: Os parâmetros nome e valor não podem estar vazios.';
        exit();
    }

    // 3. Usa sempre a data/hora real do servidor (Europe/Lisbon)
    $hora = date('Y-m-d H:i:s');

    // 4. Valida o identificador do dispositivo contra a whitelist (previne Path Traversal)
    if (!dispositivo_valido($nome)) {
        http_response_code(404);
        echo 'Erro: Dispositivo não encontrado ou não autorizado.';
        exit();
    }

    // 5. Valida e normaliza o valor consoante o tipo de dispositivo
    $valor_normalizado = normalizar_valor_dispositivo($nome, $valor);
    if ($valor_normalizado === null) {
        http_response_code(400);
        echo 'Erro: Valor inválido para o dispositivo indicado.';
        exit();
    }

    // 6. Grava o estado atual (valor.txt, hora.txt) e acrescenta o registo no histórico (log.txt)
    if (gravar_estado_dispositivo($nome, $valor_normalizado, $hora)) {
        http_response_code(200);
        echo 'Dados recebidos e guardados com sucesso!';
    } else {
        http_response_code(500);
        echo 'Erro interno ao guardar os dados no servidor.';
    }

} elseif ($metodo === 'GET') {

    // 1. Verifica se o parâmetro "nome" foi enviado e não está vazio
    if (!isset($_GET['nome']) || trim((string) $_GET['nome']) === '') {
        http_response_code(400);
        echo 'Erro: Falta o parâmetro obrigatório "nome" no pedido GET.';
        exit();
    }

    $nome = trim((string) $_GET['nome']);

    // 2. Valida contra a whitelist antes de aceder ao sistema de ficheiros
    if (!dispositivo_valido($nome)) {
        http_response_code(404);
        echo 'Erro: Dispositivo não encontrado.';
        exit();
    }

    $ficheiro_valor = PASTA_FILES . '/' . $nome . '/valor.txt';

    // 3. Verifica se o ficheiro existe e devolve o valor atual em texto simples
    if (file_exists($ficheiro_valor) && is_readable($ficheiro_valor)) {
        http_response_code(200);
        echo trim((string) file_get_contents($ficheiro_valor));
    } else {
        http_response_code(404);
        echo 'Erro: Ficheiro de valor não encontrado.';
    }

} else {

    // Rejeita outros métodos HTTP (PUT, DELETE, etc.)
    http_response_code(405);
    header('Allow: GET, POST');
    echo 'Erro: Método HTTP não permitido. Utilize GET ou POST.';
}
