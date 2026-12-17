<?php
/**
 * Dashboard principal da plataforma Restaurante Inteligente.
 * Apresenta em tempo real os sensores (MCU e SBC), permite ao gerente controlar
 * os atuadores (modo de consulta para o funcionário), exibe a última captura da webcam
 * e resume o estado global numa tabela.
 */

session_start();

// Garante que apenas utilizadores autenticados acedem ao painel
if (!isset($_SESSION['username'])) {
    header('Location: index.php');
    exit();
}

// Garante que existe um token CSRF ativo na sessão
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/config/dispositivos.php';

$dispositivos     = obter_dispositivos();
$utilizador_atual = $_SESSION['username'];
$eh_gerente       = ($utilizador_atual === 'gerente');

// Processa cliques nos botões de controlo dos atuadores (exclusivo do gerente)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['atuador'], $_POST['novo_estado'])) {
    // Bloqueio real no servidor para impedir que o funcionário controle atuadores via POST direto
    if (!$eh_gerente) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Acesso negado: apenas o gerente pode controlar os atuadores.';
        exit();
    }

    // Valida o token CSRF para evitar pedidos forjados externos
    $token_recebido = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals($_SESSION['csrf_token'], $token_recebido)) {
        $_SESSION['erro_atuador'] = 'Pedido inválido. Atualize a página e tente novamente.';
        header('Location: dashboard.php');
        exit();
    }

    $atuador     = trim((string) $_POST['atuador']);
    $novo_estado = strtoupper(trim((string) $_POST['novo_estado']));

    // Só permite alterar dispositivos válidos cujo tipo seja "atuador"
    if (
        dispositivo_valido($atuador) &&
        $dispositivos[$atuador]['tipo'] === 'atuador' &&
        ($novo_estado === 'ON' || $novo_estado === 'OFF')
    ) {
        if (!gravar_estado_dispositivo($atuador, $novo_estado)) {
            $_SESSION['erro_atuador'] = 'Não foi possível guardar o estado do atuador. Verifique as permissões de escrita em api/files/.';
        }
    }

    // Padrão Post-Redirect-Get (PRG): evita reenvio do formulário no refresh automático
    header('Location: dashboard.php');
    exit();
}

// Lê e limpa eventual mensagem de erro da última ação de atuação
$erro_atuador = $_SESSION['erro_atuador'] ?? '';
unset($_SESSION['erro_atuador']);

// Lê o estado atual e calcula a apresentação visual de todos os dispositivos
$dados_dispositivos = [];
foreach ($dispositivos as $id => $info) {
    $estado = ler_estado_dispositivo($id);
    $visual = obter_estado_visual($id, $estado['valor']);

    $dados_dispositivos[$id] = [
        'info'   => $info,
        'valor'  => $estado['valor'],
        'hora'   => $estado['hora'],
        'visual' => $visual,
    ];
}

// Prepara os dados da última captura da webcam
$caminho_webcam_fs = PASTA_FILES . '/webcam/captura.jpg';
$webcam_disponivel = file_exists($caminho_webcam_fs) && is_readable($caminho_webcam_fs);
$webcam_hora       = ler_ficheiro_seguro(PASTA_FILES . '/webcam/hora.txt', '--');
$webcam_versao     = $webcam_disponivel ? (string) filemtime($caminho_webcam_fs) : '0';
?>
<!DOCTYPE html>
<html lang="pt">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="refresh" content="10">
    <title>Dashboard — Restaurante Inteligente</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet"
        integrity="sha384-sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB" crossorigin="anonymous">
    <link rel="stylesheet" href="style.css">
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
                </div>

                <div class="d-flex align-items-center gap-3 mt-2 mt-lg-0">
                    <span class="badge-utilizador">
                        Utilizador: <?php echo htmlspecialchars($utilizador_atual, ENT_QUOTES, 'UTF-8'); ?>
                        (<?php echo $eh_gerente ? 'Controlo Total' : 'Consulta'; ?>)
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
                <h1 class="h2 mb-1">Painel de Controlo IoT — Cozinha &amp; Sala</h1>
                <p class="text-muted mb-0">
                    Monitorização em tempo real de sensores, atuadores e câmara de vigilância.
                </p>
            </div>
            <img src="assets/estg.png" class="logo-estg img-fluid" alt="Politécnico de Leiria — ESTG">
        </div>
    </header>

    <main class="container pb-5">

        <?php if ($erro_atuador !== ''): ?>
            <div class="alert alert-danger mb-4" role="alert">
                <?php echo htmlspecialchars($erro_atuador, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php endif; ?>

        <!-- Secção 1: Sensores (MCU e SBC) -->
        <section class="mb-4" aria-labelledby="titulo-sensores">
            <h2 id="titulo-sensores" class="titulo-seccao h5 mb-3">Sensores em Tempo Real</h2>
            <div class="row g-3">
                <?php foreach ($dados_dispositivos as $id => $item): ?>
                    <?php if ($item['info']['tipo'] !== 'sensor') { continue; } ?>
                    <div class="col-12 col-md-4">
                        <div class="card card-dispositivo h-100 text-center shadow-sm">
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
                                    class="icone-dispositivo mb-2">
                                <p class="valor-destaque mb-1">
                                    <?php echo htmlspecialchars($item['visual']['texto_valor'], ENT_QUOTES, 'UTF-8'); ?>
                                </p>
                                <span class="badge rounded-pill <?php echo htmlspecialchars($item['visual']['alerta_classe'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <?php echo htmlspecialchars($item['visual']['alerta_texto'], ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </div>

                            <div class="card-footer d-flex justify-content-between align-items-center small">
                                <span class="text-muted">
                                    Atualização: <?php echo htmlspecialchars($item['hora'], ENT_QUOTES, 'UTF-8'); ?>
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

        <!-- Secção 2: Atuadores (Controlo exclusivo do gerente; leitura para funcionário) -->
        <section class="mb-4" aria-labelledby="titulo-atuadores">
            <h2 id="titulo-atuadores" class="titulo-seccao h5 mb-3">Atuadores e Controlo Remoto</h2>
            <div class="row g-3">
                <?php foreach ($dados_dispositivos as $id => $item): ?>
                    <?php if ($item['info']['tipo'] !== 'atuador') { continue; } ?>
                    <?php $esta_ligado = (strtoupper($item['valor']) === 'ON'); ?>
                    <div class="col-12 col-md-6">
                        <div class="card card-dispositivo h-100 text-center shadow-sm">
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
                                    class="icone-dispositivo mb-2">
                                <p class="valor-destaque mb-1">
                                    <?php echo htmlspecialchars($item['visual']['texto_valor'], ENT_QUOTES, 'UTF-8'); ?>
                                </p>
                                <span class="badge rounded-pill mb-3 <?php echo htmlspecialchars($item['visual']['alerta_classe'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <?php echo htmlspecialchars($item['visual']['alerta_texto'], ENT_QUOTES, 'UTF-8'); ?>
                                </span>

                                <?php if ($eh_gerente): ?>
                                    <!-- Formulário de atuação direta (apenas gerente) -->
                                    <form action="dashboard.php" method="POST" class="d-flex gap-2 justify-content-center">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="atuador" value="<?php echo htmlspecialchars($id, ENT_QUOTES, 'UTF-8'); ?>">
                                        <button type="submit" name="novo_estado" value="ON"
                                            class="btn btn-sm <?php echo $esta_ligado ? 'btn-success' : 'btn-outline-success'; ?>">
                                            Ligar
                                        </button>
                                        <button type="submit" name="novo_estado" value="OFF"
                                            class="btn btn-sm <?php echo !$esta_ligado ? 'btn-danger' : 'btn-outline-danger'; ?>">
                                            Desligar
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span class="badge text-bg-light border text-secondary px-3 py-2">
                                        Apenas consulta (controlo exclusivo do gerente)
                                    </span>
                                <?php endif; ?>
                            </div>

                            <div class="card-footer d-flex justify-content-between align-items-center small">
                                <span class="text-muted">
                                    Atualização: <?php echo htmlspecialchars($item['hora'], ENT_QUOTES, 'UTF-8'); ?>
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
                <div class="card-header webcam-header d-flex justify-content-between align-items-center">
                    <span class="fw-semibold">Última Captura — Cozinha / Entrada</span>
                    <span class="small">
                        Último envio: <?php echo htmlspecialchars($webcam_hora, ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                </div>
                <div class="card-body text-center">
                    <?php if ($webcam_disponivel): ?>
                        <img src="api/files/webcam/captura.jpg?t=<?php echo htmlspecialchars($webcam_versao, ENT_QUOTES, 'UTF-8'); ?>"
                            alt="Última imagem capturada pela webcam do restaurante"
                            class="imagem-webcam img-fluid rounded">
                    <?php else: ?>
                        <div class="py-4 text-muted">
                            <p class="mb-1 fw-semibold">Ainda não existe nenhuma imagem capturada.</p>
                            <p class="small mb-0">
                                Assim que a webcam enviar uma imagem para <code>api/upload.php</code>, esta será exibida aqui.
                            </p>
                        </div>
                    <?php endif; ?>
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
                                <?php foreach ($dados_dispositivos as $id => $item): ?>
                                    <tr>
                                        <td class="fw-semibold">
                                            <?php echo htmlspecialchars($item['info']['nome'], ENT_QUOTES, 'UTF-8'); ?>
                                        </td>
                                        <td>
                                            <?php echo $item['info']['tipo'] === 'sensor' ? 'Sensor' : 'Atuador'; ?>
                                        </td>
                                        <td>
                                            <?php echo htmlspecialchars($item['info']['origem'], ENT_QUOTES, 'UTF-8'); ?>
                                        </td>
                                        <td>
                                            <?php echo htmlspecialchars($item['visual']['texto_valor'], ENT_QUOTES, 'UTF-8'); ?>
                                        </td>
                                        <td>
                                            <?php echo htmlspecialchars($item['hora'], ENT_QUOTES, 'UTF-8'); ?>
                                        </td>
                                        <td>
                                            <span class="badge rounded-pill <?php echo htmlspecialchars($item['visual']['alerta_classe'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <?php echo htmlspecialchars($item['visual']['alerta_texto'], ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <a href="historico.php?dispositivo=<?php echo urlencode($id); ?>" class="btn btn-outline-primary btn-sm">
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
</body>

</html>
