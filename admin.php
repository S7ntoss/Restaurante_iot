<?php
/**
 * Painel de Administração Técnica da plataforma Restaurante Inteligente.
 * Acesso exclusivo ao nível 3 (admin):
 *  - Configuração dos limites de alerta ambientais (guardados em limites.txt).
 *  - Diagnóstico do armazenamento e permissões de escrita em api/files/.
 *  - Consulta do registo de auditoria acumulativo (auditoria.txt).
 */

session_start();

if (!isset($_SESSION['username'])) {
    header('Location: index.php');
    exit();
}

require_once __DIR__ . '/config/dispositivos.php';
require_once __DIR__ . '/config/credenciais.php';
require_once __DIR__ . '/config/sistema.php';

$utilizador_atual = $_SESSION['username'];
$nivel_atual = obter_nivel_utilizador($utilizador_atual);
$perfil_atual = obter_perfil_utilizador($utilizador_atual);

if ($nivel_atual === 0) {
    header('Location: logout.php');
    exit();
}

$pode_operar = utilizador_tem_nivel($utilizador_atual, NIVEL_OPERACAO);
$eh_admin = utilizador_tem_nivel($utilizador_atual, NIVEL_ADMIN);

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Processa atualização dos limites de alerta (exclusivo do admin)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao'])) {
    if (!$eh_admin) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Acesso negado: apenas o administrador pode alterar definições do sistema.';
        exit();
    }

    $token_recebido = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals($_SESSION['csrf_token'], $token_recebido)) {
        $_SESSION['msg_admin'] = [
            'tipo'  => 'danger',
            'texto' => 'Pedido inválido. Atualize a página e tente novamente.',
        ];
        header('Location: admin.php');
        exit();
    }

    if ((string) $_POST['acao'] === 'guardar_limites') {
        $campos = ['temp_min', 'temp_max', 'hum_min', 'hum_max'];
        $valores = [];
        $erro = '';

        foreach ($campos as $campo) {
            $bruto = str_replace(',', '.', trim((string) ($_POST[$campo] ?? '')));
            if ($bruto === '' || !is_numeric($bruto)) {
                $erro = 'Todos os limites têm de ser valores numéricos válidos.';
                break;
            }
            $valores[$campo] = round((float) $bruto, 1);
        }

        if ($erro === '') {
            if ($valores['temp_min'] < -10.0 || $valores['temp_max'] > 80.0 || $valores['temp_min'] >= $valores['temp_max']) {
                $erro = 'A temperatura deve estar entre -10 °C e 80 °C, com mínimo inferior ao máximo.';
            } elseif ($valores['hum_min'] < 0.0 || $valores['hum_max'] > 100.0 || $valores['hum_min'] >= $valores['hum_max']) {
                $erro = 'A humidade deve estar entre 0 % e 100 %, com mínimo inferior ao máximo.';
            }
        }

        if ($erro !== '') {
            $_SESSION['msg_admin'] = ['tipo' => 'danger', 'texto' => $erro];
        } else {
            $antigos = ler_limites_alerta();
            if (guardar_limites_alerta($valores)) {
                $resumo = sprintf(
                    'Temp %.1f–%.1f°C -> %.1f–%.1f°C; Hum %.1f–%.1f%% -> %.1f–%.1f%%',
                    $antigos['temp_min'],
                    $antigos['temp_max'],
                    $valores['temp_min'],
                    $valores['temp_max'],
                    $antigos['hum_min'],
                    $antigos['hum_max'],
                    $valores['hum_min'],
                    $valores['hum_max']
                );
                registar_auditoria($utilizador_atual, 'LIMITES', $resumo);
                $_SESSION['msg_admin'] = [
                    'tipo'  => 'success',
                    'texto' => 'Limites de alerta atualizados e registados na auditoria.',
                ];
            } else {
                $_SESSION['msg_admin'] = [
                    'tipo'  => 'danger',
                    'texto' => 'Não foi possível gravar limites.txt. Verifique as permissões de escrita em api/files/sistema/.',
                ];
            }
        }
    }

    header('Location: admin.php');
    exit();
}

// Bloqueia acesso de leitura a perfis abaixo do nível 3
if (!$eh_admin) {
    http_response_code(403);
}

$msg_admin = $_SESSION['msg_admin'] ?? null;
unset($_SESSION['msg_admin']);

$limites = [];
$registos_auditoria = [];
$total_auditoria = 0;
$uso_total = ['bytes' => 0, 'ficheiros' => 0];
$uso_historico_cam = ['bytes' => 0, 'ficheiros' => 0];
$num_imagens_hist = 0;
$estado_pastas = [];

if ($eh_admin) {
    $limites = ler_limites_alerta();
    $registos_auditoria = ler_auditoria(LIMITE_EXIBICAO_AUDITORIA);
    $total_auditoria = contar_linhas_texto(FICHEIRO_AUDITORIA);
    $uso_total = calcular_uso_pasta(PASTA_FILES);

    $pasta_webcam_hist = PASTA_FILES . '/webcam/historico';
    $uso_historico_cam = calcular_uso_pasta($pasta_webcam_hist);
    if (is_dir($pasta_webcam_hist)) {
        $entradas = @scandir($pasta_webcam_hist);
        if ($entradas !== false) {
            foreach ($entradas as $nome) {
                if (preg_match('/^captura_\d{8}_\d{6}_[a-f0-9]{4}\.(jpg|png)$/', $nome)) {
                    $num_imagens_hist++;
                }
            }
        }
    }

    // Diagnóstico por pasta de dispositivo
    $dispositivos = obter_dispositivos();
    foreach ($dispositivos as $id => $info) {
        $pasta_disp = PASTA_FILES . '/' . $id;
        $uso_disp = calcular_uso_pasta($pasta_disp);
        $log_path = $pasta_disp . '/log.txt';
        $detalhe_log = is_file($log_path)
            ? contar_linhas_texto($log_path) . ' linha(s) em log.txt'
            : $uso_disp['ficheiros'] . ' ficheiro(s)';

        $estado_pastas[] = [
            'nome'      => $info['nome'] . ' (' . $id . ')',
            'existe'    => is_dir($pasta_disp),
            'escrita'   => is_dir($pasta_disp) && is_writable($pasta_disp),
            'tamanho'   => formatar_bytes($uso_disp['bytes']),
            'detalhe'   => $detalhe_log,
        ];
    }

    // Diagnóstico do histórico da webcam e da pasta de sistema
    $estado_pastas[] = [
        'nome'    => 'Histórico da Webcam (webcam/historico)',
        'existe'  => is_dir($pasta_webcam_hist),
        'escrita' => is_dir($pasta_webcam_hist) && is_writable($pasta_webcam_hist),
        'tamanho' => formatar_bytes($uso_historico_cam['bytes']),
        'detalhe' => $num_imagens_hist . ' captura(s) guardada(s)',
    ];

    $uso_sistema = calcular_uso_pasta(PASTA_SISTEMA);
    $estado_pastas[] = [
        'nome'    => 'Sistema & Auditoria (sistema)',
        'existe'  => is_dir(PASTA_SISTEMA),
        'escrita' => is_dir(PASTA_SISTEMA) && is_writable(PASTA_SISTEMA),
        'tamanho' => formatar_bytes($uso_sistema['bytes']),
        'detalhe' => $total_auditoria . ' evento(s) em auditoria.txt',
    ];
}

$classes_categoria = [
    'LOGIN'   => 'text-bg-primary',
    'LOGOUT'  => 'text-bg-secondary',
    'ATUADOR' => 'text-bg-warning',
    'LIMITES' => 'text-bg-info',
    'GALERIA' => 'text-bg-danger',
];
?>
<!DOCTYPE html>
<html lang="pt">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Administração — Restaurante Inteligente</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet"
        integrity="sha384-sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB" crossorigin="anonymous">
    <link rel="stylesheet" href="style.css">
</head>

<body>

    <nav class="navbar navbar-expand-lg navbar-restaurante">
        <div class="container">
            <a class="navbar-brand fw-bold" href="dashboard.php">Restaurante Inteligente</a>

            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#menuPrincipal"
                aria-controls="menuPrincipal" aria-expanded="false" aria-label="Alternar navegação">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="menuPrincipal">
                <div class="navbar-nav me-auto">
                    <a class="nav-link" href="dashboard.php">Dashboard</a>
                    <a class="nav-link" href="historico.php?dispositivo=temperatura">Histórico</a>
                    <?php if ($pode_operar): ?>
                        <a class="nav-link" href="galeria.php">Galeria</a>
                    <?php endif; ?>
                    <?php if ($eh_admin): ?>
                        <a class="nav-link active" aria-current="page" href="admin.php">Administração</a>
                    <?php endif; ?>
                </div>

                <div class="d-flex align-items-center gap-3 mt-2 mt-lg-0">
                    <span class="badge-utilizador">
                        Utilizador: <?php echo htmlspecialchars($utilizador_atual, ENT_QUOTES, 'UTF-8'); ?>
                        (<?php echo htmlspecialchars($perfil_atual, ENT_QUOTES, 'UTF-8'); ?>)
                    </span>
                    <a href="logout.php" class="btn btn-outline-light btn-sm">Logout</a>
                </div>
            </div>
        </div>
    </nav>

    <header class="cabecalho-painel py-4 mb-4">
        <div class="container d-flex flex-column flex-md-row justify-content-between align-items-center gap-3">
            <div>
                <h1 class="h2 mb-1">Administração Técnica do Sistema</h1>
                <p class="text-muted mb-0">
                    Limites de alerta, diagnóstico de armazenamento e registo de auditoria.
                </p>
            </div>
            <img src="assets/estg.png" class="logo-estg img-fluid" alt="Politécnico de Leiria — ESTG">
        </div>
    </header>

    <main class="container pb-5">

        <?php if (!$eh_admin): ?>
            <div class="card shadow-sm">
                <div class="card-body text-center py-5">
                    <h2 class="h4 text-danger mb-2">Acesso negado (403)</h2>
                    <p class="text-muted mb-4">
                        O seu perfil (<strong><?php echo htmlspecialchars($perfil_atual, ENT_QUOTES, 'UTF-8'); ?></strong>)
                        não tem permissão para aceder à administração técnica do sistema.
                    </p>
                    <a href="dashboard.php" class="btn btn-primary">Voltar ao Dashboard</a>
                </div>
            </div>
        <?php else: ?>

            <?php if (is_array($msg_admin)): ?>
                <div class="alert alert-<?php echo htmlspecialchars($msg_admin['tipo'], ENT_QUOTES, 'UTF-8'); ?> mb-4" role="alert">
                    <?php echo htmlspecialchars($msg_admin['texto'], ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>

            <!-- Secção 1: Resumo de Armazenamento -->
            <section class="mb-4" aria-labelledby="titulo-resumo-admin">
                <h2 id="titulo-resumo-admin" class="titulo-seccao h5 mb-3">Resumo do Armazenamento</h2>
                <div class="row g-3">
                    <div class="col-12 col-md-4">
                        <div class="card h-100 shadow-sm text-center">
                            <div class="card-body">
                                <p class="text-muted small mb-1">Espaço ocupado em <code>api/files/</code></p>
                                <p class="fs-4 fw-bold mb-0">
                                    <?php echo htmlspecialchars(formatar_bytes($uso_total['bytes']), ENT_QUOTES, 'UTF-8'); ?>
                                </p>
                                <p class="small text-muted mb-0">
                                    <?php echo (int) $uso_total['ficheiros']; ?> ficheiro(s) no total
                                </p>
                            </div>
                        </div>
                    </div>

                    <div class="col-12 col-md-4">
                        <div class="card h-100 shadow-sm text-center">
                            <div class="card-body">
                                <p class="text-muted small mb-1">Histórico da Câmara</p>
                                <p class="fs-4 fw-bold mb-0"><?php echo (int) $num_imagens_hist; ?> / 20</p>
                                <p class="small text-muted mb-2">
                                    <?php echo htmlspecialchars(formatar_bytes($uso_historico_cam['bytes']), ENT_QUOTES, 'UTF-8'); ?>
                                </p>
                                <a href="galeria.php" class="btn btn-outline-primary btn-sm">Gerir Espaço</a>
                            </div>
                        </div>
                    </div>

                    <div class="col-12 col-md-4">
                        <div class="card h-100 shadow-sm text-center">
                            <div class="card-body">
                                <p class="text-muted small mb-1">Eventos de Auditoria</p>
                                <p class="fs-4 fw-bold mb-0"><?php echo (int) $total_auditoria; ?></p>
                                <p class="small text-muted mb-0">Guardados em <code>auditoria.txt</code></p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Secção 2: Limites de Alerta -->
            <section class="mb-4" aria-labelledby="titulo-limites">
                <h2 id="titulo-limites" class="titulo-seccao h5 mb-3">Limites de Alerta (Sensores Ambientais)</h2>
                <div class="card shadow-sm">
                    <div class="card-body">
                        <p class="small text-muted mb-3">
                            Valores guardados em texto simples em <code>api/files/sistema/limites.txt</code>.
                            Qualquer alteração fica registada no log de auditoria.
                        </p>

                        <form action="admin.php" method="POST" class="row g-3 align-items-end">
                            <input type="hidden" name="csrf_token"
                                value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" name="acao" value="guardar_limites">

                            <div class="col-12 col-sm-6 col-lg-3">
                                <label for="temp_min" class="form-label fw-semibold">Temperatura Mín. (°C)</label>
                                <input type="number" step="0.1" min="-10" max="80" class="form-control"
                                    id="temp_min" name="temp_min" required
                                    value="<?php echo htmlspecialchars(number_format($limites['temp_min'], 1, '.', ''), ENT_QUOTES, 'UTF-8'); ?>">
                            </div>

                            <div class="col-12 col-sm-6 col-lg-3">
                                <label for="temp_max" class="form-label fw-semibold">Temperatura Máx. (°C)</label>
                                <input type="number" step="0.1" min="-10" max="80" class="form-control"
                                    id="temp_max" name="temp_max" required
                                    value="<?php echo htmlspecialchars(number_format($limites['temp_max'], 1, '.', ''), ENT_QUOTES, 'UTF-8'); ?>">
                            </div>

                            <div class="col-12 col-sm-6 col-lg-3">
                                <label for="hum_min" class="form-label fw-semibold">Humidade Mín. (%)</label>
                                <input type="number" step="0.1" min="0" max="100" class="form-control"
                                    id="hum_min" name="hum_min" required
                                    value="<?php echo htmlspecialchars(number_format($limites['hum_min'], 1, '.', ''), ENT_QUOTES, 'UTF-8'); ?>">
                            </div>

                            <div class="col-12 col-sm-6 col-lg-3">
                                <label for="hum_max" class="form-label fw-semibold">Humidade Máx. (%)</label>
                                <input type="number" step="0.1" min="0" max="100" class="form-control"
                                    id="hum_max" name="hum_max" required
                                    value="<?php echo htmlspecialchars(number_format($limites['hum_max'], 1, '.', ''), ENT_QUOTES, 'UTF-8'); ?>">
                            </div>

                            <div class="col-12 d-flex justify-content-end">
                                <button type="submit" class="btn btn-primary">Guardar Limites</button>
                            </div>
                        </form>
                    </div>
                </div>
            </section>

            <!-- Secção 3: Diagnóstico de Ficheiros e Permissões -->
            <section class="mb-4" aria-labelledby="titulo-pastas">
                <h2 id="titulo-pastas" class="titulo-seccao h5 mb-3">Estado dos Ficheiros e Permissões</h2>
                <div class="card shadow-sm">
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Pasta</th>
                                        <th>Estado</th>
                                        <th>Tamanho</th>
                                        <th>Conteúdo</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($estado_pastas as $pasta): ?>
                                        <tr>
                                            <td class="fw-semibold">
                                                <?php echo htmlspecialchars($pasta['nome'], ENT_QUOTES, 'UTF-8'); ?>
                                            </td>
                                            <td>
                                                <?php if ($pasta['escrita']): ?>
                                                    <span class="badge rounded-pill text-bg-success">OK (Escrita)</span>
                                                <?php elseif ($pasta['existe']): ?>
                                                    <span class="badge rounded-pill text-bg-warning">Só leitura</span>
                                                <?php else: ?>
                                                    <span class="badge rounded-pill text-bg-secondary">Ainda não criada</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo htmlspecialchars($pasta['tamanho'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td class="text-muted small">
                                                <?php echo htmlspecialchars($pasta['detalhe'], ENT_QUOTES, 'UTF-8'); ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Secção 4: Registo de Auditoria -->
            <section aria-labelledby="titulo-auditoria">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <h2 id="titulo-auditoria" class="titulo-seccao h5 mb-0">
                        Registo de Auditoria
                        <span id="contador-auditoria" class="badge text-bg-secondary ms-1">
                            <?php echo count($registos_auditoria); ?>
                        </span>
                    </h2>

                    <div class="d-flex align-items-center gap-2">
                        <label for="filtro-categoria" class="small text-muted mb-0">Categoria:</label>
                        <select id="filtro-categoria" class="form-select form-select-sm w-auto">
                            <option value="TODAS">Todas</option>
                            <option value="LOGIN">LOGIN</option>
                            <option value="LOGOUT">LOGOUT</option>
                            <option value="ATUADOR">ATUADOR</option>
                            <option value="LIMITES">LIMITES</option>
                            <option value="GALERIA">GALERIA</option>
                        </select>
                    </div>
                </div>

                <div class="card shadow-sm">
                    <div class="card-body p-0">
                        <?php if (count($registos_auditoria) === 0): ?>
                            <div class="p-4 text-center text-muted small">
                                Ainda não existem eventos registados em <code>auditoria.txt</code>.
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-sm table-hover align-middle mb-0">
                                    <thead>
                                        <tr>
                                            <th>Data / Hora</th>
                                            <th>Utilizador</th>
                                            <th>Categoria</th>
                                            <th>Detalhe</th>
                                            <th>IP</th>
                                        </tr>
                                    </thead>
                                    <tbody id="tabela-auditoria-corpo">
                                        <?php foreach ($registos_auditoria as $reg): ?>
                                            <?php $classe_badge = $classes_categoria[$reg['categoria']] ?? 'text-bg-dark'; ?>
                                            <tr data-categoria="<?php echo htmlspecialchars($reg['categoria'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <td class="text-nowrap small">
                                                    <?php echo htmlspecialchars($reg['data'], ENT_QUOTES, 'UTF-8'); ?>
                                                </td>
                                                <td class="fw-semibold small">
                                                    <?php echo htmlspecialchars($reg['utilizador'], ENT_QUOTES, 'UTF-8'); ?>
                                                </td>
                                                <td>
                                                    <span class="badge rounded-pill <?php echo htmlspecialchars($classe_badge, ENT_QUOTES, 'UTF-8'); ?>">
                                                        <?php echo htmlspecialchars($reg['categoria'], ENT_QUOTES, 'UTF-8'); ?>
                                                    </span>
                                                </td>
                                                <td class="small">
                                                    <?php echo htmlspecialchars($reg['detalhe'], ENT_QUOTES, 'UTF-8'); ?>
                                                </td>
                                                <td class="text-muted small text-nowrap">
                                                    <?php echo htmlspecialchars($reg['ip'], ENT_QUOTES, 'UTF-8'); ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <div class="px-3 py-2 border-top small text-muted">
                                A mostrar até os <?php echo (int) LIMITE_EXIBICAO_AUDITORIA; ?> eventos mais recentes.
                                Este registo é acumulativo e não pode ser apagado pela interface web.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

        <?php endif; ?>

    </main>

    <footer class="rodape-sistema text-center py-3">
        <div class="container small">
            Projeto de Sistemas e Serviços · ESTG · Restaurante Inteligente IoT
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-FKyoEForCGlyvwx9Hj09JcYn3nv7wiPVlz7YYwJrWVcXK/BmnVDxM+D2scQbITxI"
        crossorigin="anonymous"></script>
    <script>
        'use strict';

        const filtro = document.getElementById('filtro-categoria');
        const corpo = document.getElementById('tabela-auditoria-corpo');
        const contador = document.getElementById('contador-auditoria');

        if (filtro && corpo) {
            filtro.addEventListener('change', () => {
                const selecionada = filtro.value;
                let visiveis = 0;

                corpo.querySelectorAll('tr').forEach((linha) => {
                    const mostrar = (selecionada === 'TODAS' || linha.dataset.categoria === selecionada);
                    linha.hidden = !mostrar;
                    if (mostrar) visiveis++;
                });

                if (contador) {
                    contador.textContent = String(visiveis);
                }
            });
        }
    </script>

</body>

</html>
