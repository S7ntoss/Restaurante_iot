<?php
/**
 * Dashboard principal da plataforma Restaurante Inteligente.
 * Apresenta em tempo real os sensores (MCU e SBC), permite ao gerente e ao administrador
 * controlar os atuadores (modo de consulta para o funcionário), exibe a última captura
 * da webcam e resume o estado global numa tabela. Atualização assíncrona via Fetch API.
 */

session_start();

// Deteta se o pedido veio por Fetch API / AJAX (espera resposta em JSON)
$eh_pedido_json = (
    ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest' ||
    strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false
);

// Garante que apenas utilizadores autenticados acedem ao painel
if (!isset($_SESSION['username'])) {
    if ($eh_pedido_json) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['erro' => 'Sessão expirada. Faça login novamente.'], JSON_UNESCAPED_UNICODE);
        exit();
    }
    header('Location: index.php');
    exit();
}

// Garante que existe um token CSRF ativo na sessão
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/config/dispositivos.php';
require_once __DIR__ . '/config/credenciais.php';
require_once __DIR__ . '/config/sistema.php';

$dispositivos = obter_dispositivos();
$utilizador_atual = $_SESSION['username'];
$nivel_atual = obter_nivel_utilizador($utilizador_atual);
$perfil_atual = obter_perfil_utilizador($utilizador_atual);

$nomes_exibicao = [
    'funcionario' => 'Funcionário',
    'gerente'     => 'Gerente',
    'admin'       => 'Admin',
];
$nome_utilizador_badge = $nomes_exibicao[$utilizador_atual] ?? ucfirst($utilizador_atual);

// Termina sessões antigas ou de utilizadores que já não existam em credenciais.php
if ($nivel_atual === 0) {
    if ($eh_pedido_json) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['erro' => 'Sessão inválida. Faça login novamente.'], JSON_UNESCAPED_UNICODE);
        exit();
    }
    header('Location: logout.php');
    exit();
}

$pode_operar = utilizador_tem_nivel($utilizador_atual, NIVEL_OPERACAO);
$eh_admin = utilizador_tem_nivel($utilizador_atual, NIVEL_ADMIN);

// Processa controlo dos atuadores (gerente e admin), por Fetch API ou formulário normal
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['atuador'],$_POST['novo_estado'])) {
    // Bloqueio real no servidor para impedir que o funcionário controle atuadores via POST direto
    if (!$pode_operar) {
        http_response_code(403);
        if ($eh_pedido_json) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(
                ['erro' => 'Acesso negado: apenas o gerente ou o administrador podem controlar os atuadores.'],
                JSON_UNESCAPED_UNICODE
            );
        } else {
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Acesso negado: apenas o gerente ou o administrador podem controlar os atuadores.';
        }
        exit();
    }

    // Valida o token CSRF para evitar pedidos forjados externos
    $token_recebido = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals($_SESSION['csrf_token'],$token_recebido)) {
        if ($eh_pedido_json) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(
                ['erro' => 'Pedido inválido. Atualize a página e tente novamente.'],
                JSON_UNESCAPED_UNICODE
            );
            exit();
        }
        $_SESSION['erro_atuador'] = 'Pedido inválido. Atualize a página e tente novamente.';
        header('Location: dashboard.php');
        exit();
    }

    $atuador = trim((string)$_POST['atuador']);
    $novo_estado = strtoupper(trim((string)$_POST['novo_estado']));

    // Só permite alterar dispositivos válidos cujo tipo seja "atuador"
    if (
        !dispositivo_valido($atuador) ||
        $dispositivos[$atuador]['tipo'] !== 'atuador' ||
        ($novo_estado !== 'ON' &&$novo_estado !== 'OFF')
    ) {
        if ($eh_pedido_json) {
            http_response_code(400);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['erro' => 'Atuador ou estado inválido.'], JSON_UNESCAPED_UNICODE);
            exit();
        }
        header('Location: dashboard.php');
        exit();
    }

    if (!gravar_estado_dispositivo($atuador,$novo_estado)) {
        if ($eh_pedido_json) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(
                ['erro' => 'Não foi possível guardar o estado do atuador. Verifique as permissões de escrita em api/files/.'],
                JSON_UNESCAPED_UNICODE
            );
            exit();
        }
        $_SESSION['erro_atuador'] = 'Não foi possível guardar o estado do atuador. Verifique as permissões de escrita em api/files/.';
    } else {
        // Regista a alteração do atuador na auditoria (cobre tanto Fetch API como fallback POST)
        registar_auditoria($utilizador_atual, 'ATUADOR', "{$atuador} -> {$novo_estado}");

        if ($eh_pedido_json) {$estado_atual = ler_estado_dispositivo($atuador);$visual_atual = obter_estado_visual($atuador,$estado_atual['valor']);

            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            echo json_encode([
                'ok'            => true,
                'id'            => $atuador,
                'servidor_hora' => date('Y-m-d H:i:s'),
                'dispositivo'   => [
                    'valor'         => $estado_atual['valor'],
                    'hora'          => $estado_atual['hora'],
                    'texto_valor'   => $visual_atual['texto_valor'],
                    'icone'         => $visual_atual['icone'],
                    'alerta_texto'  => $visual_atual['alerta_texto'],
                    'alerta_classe' => $visual_atual['alerta_classe'],
                ],
            ], JSON_UNESCAPED_UNICODE);
            exit();
        }
    }

    // Fallback Post-Redirect-Get (PRG) caso o JavaScript esteja desativado
    header('Location: dashboard.php');
    exit();
}

// Lê e limpa eventual mensagem de erro da última ação de atuação
$erro_atuador =$_SESSION['erro_atuador'] ?? '';
unset($_SESSION['erro_atuador']);

// Lê o estado atual e calcula a apresentação visual de todos os dispositivos
$dados_dispositivos = [];
foreach ($dispositivos as$id => $info) {$estado = ler_estado_dispositivo($id);$visual = obter_estado_visual($id,$estado['valor']);

    $dados_dispositivos[$id] = [
        'info'   => $info,
        'valor'  => $estado['valor'],
        'hora'   => $estado['hora'],
        'visual' => $visual,
    ];
}

// Prepara os dados da última captura da webcam
$caminho_webcam_fs = PASTA_FILES . '/webcam/captura.jpg';$webcam_disponivel = file_exists($caminho_webcam_fs) && is_readable($caminho_webcam_fs);
$webcam_hora = ler_ficheiro_seguro(PASTA_FILES . '/webcam/hora.txt', '--');$webcam_versao = $webcam_disponivel ? (string) filemtime($caminho_webcam_fs) : '0';
?>
<!DOCTYPE html>
<html lang="pt">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard — Restaurante Inteligente</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Anton&family=Pacifico&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet"
        integrity="sha384-sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB" crossorigin="anonymous">
    <link rel="stylesheet" href="css/base.css">
    <link rel="stylesheet" href="css/dashboard.css">
</head>

<body>

    <!-- Barra de navegação principal (responsive) -->
    <nav class="navbar navbar-expand-lg navbar-restaurante">
        <div class="container">
            <a class="navbar-brand fw-bold" href="dashboard.php">Restaurante Inteligente</a>

            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#menuPrincipal"
                aria-controls="menuPrincipal" aria-expanded="false" aria-label="Alternar navegação">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="menuPrincipal">
                <div class="navbar-nav me-auto">
                    <a class="nav-link active" aria-current="page" href="dashboard.php">Dashboard</a>
                    <a class="nav-link" href="historico.php?dispositivo=temperatura">Histórico</a>
                    <a class="nav-link" href="galeria.php">Galeria</a>
                    <?php if ($eh_admin): ?>
                        <a class="nav-link" href="admin.php">Administração</a>
                    <?php endif; ?>
                </div>

                <div class="d-flex align-items-center gap-3 mt-2 mt-lg-0">
                    <span class="badge-utilizador">
    Utilizador: <?php echo htmlspecialchars($nome_utilizador_badge, ENT_QUOTES, 'UTF-8'); ?>
</span>

                    <a href="logout.php" class="btn btn-outline-light btn-sm">Logout</a>
                </div>
            </div>
        </div>
    </nav>

    <!-- Cabeçalho institucional e resumo da página -->
    <header class="cabecalho-painel py-4 mb-4">
        <div class="container d-flex flex-column flex-md-row justify-content-between align-items-center gap-3">
            <div id="title-header">
                <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                    <h1 class="h2 mb-0">Painel de Controlo IoT — Cozinha &amp; Sala</h1>
                    <span id="estado-sync" class="badge rounded-pill text-bg-secondary">A ligar...</span>
                </div>
                <p class="text-muted mb-0">
                    Monitorização em tempo real de sensores, atuadores e câmara de vigilância.
                </p>
            </div>
            <img src="assets/estg.png" class="logo-estg img-fluid" alt="Politécnico de Leiria — ESTG">
        </div>
    </header>

    <main class="container pb-5">

        <div id="alerta-erro-atuador" class="alert alert-danger mb-4" role="alert"<?php echo $erro_atuador === '' ? ' hidden' : ''; ?>>
            <?php echo htmlspecialchars($erro_atuador, ENT_QUOTES, 'UTF-8'); ?>
        </div>

        <!-- Secção 1: Sensores (MCU e SBC) -->
        <section class="mb-4" aria-labelledby="titulo-sensores">
            <h2 id="titulo-sensores" class="titulo-seccao h5 mb-3">Sensores em Tempo Real</h2>
            <div class="row g-3">
                <?php foreach ($dados_dispositivos as $id =>$item): ?>
                    <?php if ($item['info']['tipo'] !== 'sensor') {
                        continue;
                    } ?>
                    <div class="col-12 col-md-4">
                        <div class="card card-dispositivo h-100 text-center shadow-sm"
                            data-dispositivo="<?php echo htmlspecialchars($id, ENT_QUOTES, 'UTF-8'); ?>">
                            <div class="card-header sensor d-flex justify-content-between align-items-center">
                                <span class="fw-semibold">
                                    <?php echo htmlspecialchars($item['info']['nome'], ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                                <span class="badge text-bg-light text-dark">
                                    <?php echo htmlspecialchars($item['info']['origem'], ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </div>

                            <div class="card-body d-flex flex-column justify-content-center align-items-center">
                                <img src="<?php echo htmlspecialchars($item['visual']['icone'], ENT_QUOTES, 'UTF-8'); ?>"
                                    alt="<?php echo htmlspecialchars($item['info']['nome'], ENT_QUOTES, 'UTF-8'); ?>"
                                    class="icone-dispositivo mb-2"
                                    data-campo="icone">
                                <p class="valor-destaque mb-1" data-campo="valor">
                                    <?php echo htmlspecialchars($item['visual']['texto_valor'], ENT_QUOTES, 'UTF-8'); ?>
                                </p>
                                <span
                                    class="badge rounded-pill <?php echo htmlspecialchars($item['visual']['alerta_classe'], ENT_QUOTES, 'UTF-8'); ?>"
                                    data-campo="alerta">
                                    <?php echo htmlspecialchars($item['visual']['alerta_texto'], ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </div>

                            <div class="card-footer d-flex justify-content-between align-items-center small">
                                <span class="text-muted">
                                    Atualização: <span data-campo="hora"><?php echo htmlspecialchars($item['hora'], ENT_QUOTES, 'UTF-8'); ?></span>
                                </span>
                                <a href="historico.php?dispositivo=<?php echo urlencode($id); ?>" class="link-historico">
                                    Histórico
                                </a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- Secção 2: Atuadores (Controlo: gerente e admin; leitura: funcionário) -->
        <section class="mb-4" aria-labelledby="titulo-atuadores">
            <h2 id="titulo-atuadores" class="titulo-seccao h5 mb-3">Atuadores e Controlo Remoto</h2>
            <div class="row g-3">
                <?php foreach ($dados_dispositivos as $id =>$item): ?>
                    <?php if ($item['info']['tipo'] !== 'atuador') {
                        continue;
                    } ?>
                    <?php $esta_ligado = (strtoupper($item['valor']) === 'ON'); ?>
                    <div class="col-12 col-md-6">
                        <div class="card card-dispositivo h-100 text-center shadow-sm"
                            data-dispositivo="<?php echo htmlspecialchars($id, ENT_QUOTES, 'UTF-8'); ?>">
                            <div class="card-header atuador d-flex justify-content-between align-items-center">
                                <span class="fw-semibold">
                                    <?php echo htmlspecialchars($item['info']['nome'], ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                                <span class="badge text-bg-light text-dark">
                                    <?php echo htmlspecialchars($item['info']['origem'], ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </div>

                            <div class="card-body d-flex flex-column justify-content-center align-items-center">
                                <img src="<?php echo htmlspecialchars($item['visual']['icone'], ENT_QUOTES, 'UTF-8'); ?>"
                                    alt="<?php echo htmlspecialchars($item['info']['nome'], ENT_QUOTES, 'UTF-8'); ?>"
                                    class="icone-dispositivo mb-2"
                                    data-campo="icone">
                                <p class="valor-destaque mb-1" data-campo="valor">
                                    <?php echo htmlspecialchars($item['visual']['texto_valor'], ENT_QUOTES, 'UTF-8'); ?>
                                </p>
                                <span
                                    class="badge rounded-pill mb-3 <?php echo htmlspecialchars($item['visual']['alerta_classe'], ENT_QUOTES, 'UTF-8'); ?>"
                                    data-campo="alerta">
                                    <?php echo htmlspecialchars($item['visual']['alerta_texto'], ENT_QUOTES, 'UTF-8'); ?>
                                </span>

                                <?php if ($pode_operar): ?>
                                    <!-- Formulário de atuação direta (gerente e admin, intercetado por Fetch API) -->
                                    <form action="dashboard.php" method="POST"
                                        class="form-atuador d-flex gap-2 justify-content-center">
                                        <input type="hidden" name="csrf_token"
                                            value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="atuador"
                                            value="<?php echo htmlspecialchars($id, ENT_QUOTES, 'UTF-8'); ?>">
                                        <button type="submit" name="novo_estado" value="ON" data-btn-estado="ON"
                                            class="btn btn-sm <?php echo $esta_ligado ? 'btn-success' : 'btn-outline-success'; ?>">
                                            Ligar
                                        </button>
                                        <button type="submit" name="novo_estado" value="OFF" data-btn-estado="OFF"
                                            class="btn btn-sm <?php echo !$esta_ligado ? 'btn-danger' : 'btn-outline-danger'; ?>">
                                            Desligar
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span class="badge text-bg-light border text-secondary px-3 py-2">
                                        Apenas consulta (controlo exclusivo do gerente / administrador)
                                    </span>
                                <?php endif; ?>
                            </div>

                            <div class="card-footer d-flex justify-content-between align-items-center small">
                                <span class="text-muted">
                                    Atualização: <span data-campo="hora"><?php echo htmlspecialchars($item['hora'], ENT_QUOTES, 'UTF-8'); ?></span>
                                </span>
                                <a href="historico.php?dispositivo=<?php echo urlencode($id); ?>" class="link-historico">
                                    Histórico
                                </a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- Secção 3: Última captura da Webcam -->
        <section class="mb-4" aria-labelledby="titulo-webcam">
            <h2 id="titulo-webcam" class="titulo-seccao h5 mb-3">Câmara de Monitorização (Webcam)</h2>
            <div class="card card-webcam shadow-sm">
                <div class="card-header webcam-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <span class="fw-semibold">Última Captura — Cozinha / Entrada</span>
                    <div class="d-flex align-items-center gap-3 flex-wrap">
                        <span id="camara-hora" class="small">
                            Último envio: <?php echo htmlspecialchars($webcam_hora, ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                        <a href="galeria.php" class="btn btn-light btn-sm">Ver Galeria</a>
                    </div>
                </div>
                <div class="card-body text-center">
                    <?php if ($webcam_disponivel): ?>
                        <img id="camara-imagem"
                            src="api/files/webcam/captura.jpg?t=<?php echo htmlspecialchars($webcam_versao, ENT_QUOTES, 'UTF-8'); ?>"
                            data-mtime="<?php echo htmlspecialchars($webcam_versao, ENT_QUOTES, 'UTF-8'); ?>"
                            alt="Última imagem capturada pela webcam do restaurante"
                            class="imagem-webcam img-fluid rounded">
                    <?php else: ?>
                        <img id="camara-imagem"
                            data-mtime="0"
                            alt="Última imagem capturada pela webcam do restaurante"
                            class="imagem-webcam img-fluid rounded" hidden>
                    <?php endif; ?>

                    <div id="camara-vazio" class="py-4 text-muted"<?php echo $webcam_disponivel ? ' hidden' : ''; ?>>
                        <p class="mb-1 fw-semibold">Ainda não existe nenhuma imagem capturada.</p>
                        <p class="small mb-0">
                            Assim que a webcam enviar uma imagem para <code>api/upload.php</code>, esta será exibida
                            aqui.
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <!-- Secção 4: Tabela resumo de todos os dispositivos -->
        <section aria-labelledby="titulo-tabela">
            <h2 id="titulo-tabela" class="titulo-seccao h5 mb-3">Resumo Geral de Dispositivos</h2>
            <div class="card shadow-sm">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 tabela-dispositivos">
                            <thead>
                                <tr>
                                    <th>Dispositivo IoT</th>
                                    <th>Tipo</th>
                                    <th>Equipamento</th>
                                    <th>Valor / Estado</th>
                                    <th>Última Atualização</th>
                                    <th>Alerta</th>
                                    <th>Registos</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($dados_dispositivos as $id =>$item): ?>
                                    <tr data-dispositivo="<?php echo htmlspecialchars($id, ENT_QUOTES, 'UTF-8'); ?>">
                                        <td class="fw-semibold">
                                            <?php echo htmlspecialchars($item['info']['nome'], ENT_QUOTES, 'UTF-8'); ?>
                                        </td>
                                        <td>
                                            <?php echo $item['info']['tipo'] === 'sensor' ? 'Sensor' : 'Atuador'; ?>
                                        </td>
                                        <td>
                                            <?php echo htmlspecialchars($item['info']['origem'], ENT_QUOTES, 'UTF-8'); ?>
                                        </td>
                                        <td data-campo="valor">
                                            <?php echo htmlspecialchars($item['visual']['texto_valor'], ENT_QUOTES, 'UTF-8'); ?>
                                        </td>
                                        <td data-campo="hora">
                                            <?php echo htmlspecialchars($item['hora'], ENT_QUOTES, 'UTF-8'); ?>
                                        </td>
                                        <td>
                                            <span
                                                class="badge rounded-pill <?php echo htmlspecialchars($item['visual']['alerta_classe'], ENT_QUOTES, 'UTF-8'); ?>"
                                                data-campo="alerta">
                                                <?php echo htmlspecialchars($item['visual']['alerta_texto'], ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <a href="historico.php?dispositivo=<?php echo urlencode($id); ?>"
                                                class="btn btn-outline-primary btn-sm">
                                                Ver Histórico
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </section>

    </main>

    <footer class="rodape-sistema text-center py-3">
        <div class="container small">
            Projeto de Sistemas e Serviços · ESTG · Restaurante Inteligente IoT
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-FKyoEForCGlyvwx9Hj09JcYn3nv7wiPVlz7YYwJrWVcXK/BmnVDxM+D2scQbITxI"
        crossorigin="anonymous"></script>
    <script src="dashboard_async.js"></script>

</body>

</html>
