<?php
/**
 * Endpoint JSON para atualização assíncrona (Fetch API) do dashboard.
 * Devolve o estado atual de todos os dispositivos e da última imagem da câmara.
 */

session_start();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

// Valida a mesma chave de sessão utilizada no dashboard.php
if (!isset($_SESSION['username'])) {
    http_response_code(401);
    echo json_encode(
        ['erro' => 'Utilizador não autenticado ou sessão expirada.'],
        JSON_UNESCAPED_UNICODE
    );
    exit();
}

// Liberta o bloqueio da sessão para não atrasar pedidos simultâneos (ex.: botões Ligar/Desligar)
session_write_close();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode(
        ['erro' => 'Método HTTP não permitido. Utilize GET.'],
        JSON_UNESCAPED_UNICODE
    );
    exit();
}

require_once dirname(__DIR__) . '/config/dispositivos.php';

$dispositivos_config = obter_dispositivos();
$dispositivos_estado = [];

foreach ($dispositivos_config as $id => $config) {
    $estado = ler_estado_dispositivo($id);
    $visual = obter_estado_visual($id, $estado['valor']);

    $dispositivos_estado[$id] = [
        'valor'         => $estado['valor'],
        'hora'          => $estado['hora'],
        'texto_valor'   => $visual['texto_valor'],
        'icone'         => $visual['icone'],
        'alerta_texto'  => $visual['alerta_texto'],
        'alerta_classe' => $visual['alerta_classe'],
    ];
}

$caminho_imagem_rel = 'api/files/webcam/captura.jpg';
$caminho_imagem_abs = PASTA_FILES . '/webcam/captura.jpg';

$camara = [
    'existe' => false,
    'url'    => null,
    'mtime'  => 0,
    'hora'   => '--',
];

if (file_exists($caminho_imagem_abs) && is_readable($caminho_imagem_abs)) {
    $mtime = filemtime($caminho_imagem_abs);
    $mtime = ($mtime !== false) ? $mtime : 0;
    $hora_fallback = ($mtime > 0) ? date('Y-m-d H:i:s', $mtime) : '--';

    $camara = [
        'existe' => true,
        'url'    => $caminho_imagem_rel . '?t=' . $mtime,
        'mtime'  => $mtime,
        'hora'   => ler_ficheiro_seguro(PASTA_FILES . '/webcam/hora.txt', $hora_fallback),
    ];
}

echo json_encode([
    'servidor_hora' => date('Y-m-d H:i:s'),
    'dispositivos'  => $dispositivos_estado,
    'camara'        => $camara,
], JSON_UNESCAPED_UNICODE);
