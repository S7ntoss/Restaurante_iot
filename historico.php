<?php
/**
 * Página de histórico individual para cada sensor e atuador do Restaurante Inteligente.
 * Recebe o identificador via GET (?dispositivo=...), valida contra a whitelist,
 * apresenta gráfico cronológico (Chart.js) e até aos 100 registos mais recentes de log.txt.
 */

session_start();

// Garante que apenas utilizadores autenticados consultam o histórico
if (!isset($_SESSION['username'])) {
    header('Location: index.php');
    exit();
}

require_once __DIR__ . '/config/dispositivos.php';
require_once __DIR__ . '/config/credenciais.php';

$dispositivos = obter_dispositivos();
$utilizador_atual = $_SESSION['username'];
$nivel_atual = obter_nivel_utilizador($utilizador_atual);
$nome_utilizador_badge = obter_nome_exibicao_utilizador($utilizador_atual);

if ($nivel_atual === 0) {
    header('Location: logout.php');
    exit();
}

$eh_admin = utilizador_tem_nivel($utilizador_atual, NIVEL_ADMIN);
$limite_registos = 100;

// Determina o dispositivo selecionado (por defeito, o primeiro da lista: temperatura)
$dispositivo_id = trim((string) ($_GET['dispositivo'] ?? 'temperatura'));
$dispositivo_encontrado = dispositivo_valido($dispositivo_id);

$dados_grafico = null;

if ($dispositivo_encontrado) {
    $info_dispositivo = $dispositivos[$dispositivo_id];
    $estado_atual = ler_estado_dispositivo($dispositivo_id);
    $visual_atual = obter_estado_visual($dispositivo_id, $estado_atual['valor']);
    $registos = ler_historico_dispositivo($dispositivo_id);
    $total_registos = count($registos);
    $registos_exibidos = array_slice($registos, 0, $limite_registos);

    // Prepara os pontos em ordem cronológica (mais antigo -> mais recente) para o Chart.js
    if (!empty($registos_exibidos)) {
        $registos_cronologicos = array_reverse($registos_exibidos);
        $eh_numerico = ($dispositivo_id === 'temperatura' || $dispositivo_id === 'humidade');
        $labels = [];
        $valores = [];

        foreach ($registos_cronologicos as $reg) {
            $labels[] = $reg['hora'];
            if ($eh_numerico) {
                $valores[] = (float) str_replace(',', '.', $reg['valor']);
            } elseif ($dispositivo_id === 'movimento') {
                $valores[] = ($reg['valor'] === '1') ? 1 : 0;
            } else {
                $valores[] = (strtoupper($reg['valor']) === 'ON') ? 1 : 0;
            }
        }

        $dados_grafico = [
            'titulo'       => $info_dispositivo['nome'],
            'unidade'      => $info_dispositivo['unidade'],
            'eh_numerico'  => $eh_numerico,
            'eh_movimento' => ($dispositivo_id === 'movimento'),
            'labels'       => $labels,
            'valores'      => $valores,
        ];
    }
} else {
    $info_dispositivo = null;
    $estado_atual = ['valor' => '--', 'hora' => '--'];
    $visual_atual = null;
    $total_registos = 0;
    $registos_exibidos = [];
}
?>
<!DOCTYPE html>
<html lang="pt">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Histórico — Restaurante Inteligente</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Anton&amp;family=Pacifico&amp;family=Poppins:wght@400;500;600;700&amp;display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet"
        integrity="sha384-sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB" crossorigin="anonymous">
    <link rel="stylesheet" href="css/base.css">
    <link rel="stylesheet" href="css/historico.css">
</head>

<body>

    <!-- Barra de navegação principal -->
    <nav class="navbar navbar-expand-lg navbar-restaurante">
        <div class="container">
            <a class="navbar-brand fw-bold" href="dashboard.php">Restaurante Inteligente</a>

            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#menuHistorico"
                aria-controls="menuHistorico" aria-expanded="false" aria-label="Alternar navegação">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="menuHistorico">
                <div class="navbar-nav me-auto">
                    <a class="nav-link" href="dashboard.php">Dashboard</a>
                    <a class="nav-link active" aria-current="page"
                        href="historico.php?dispositivo=temperatura">Histórico</a>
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

    <!-- Cabeçalho da página de histórico -->
    <header class="cabecalho-painel py-4 mb-4">
        <div class="container d-flex flex-column flex-md-row justify-content-between align-items-center gap-3">
            <div>
                <h1 class="h2 mb-1">Histórico de Sensores e Atuadores</h1>
                <p class="text-muted mb-2">
                    Consulta detalhada de todos os valores e alterações de estado registados.
                </p>
                <a href="dashboard.php" class="btn btn-outline-secondary btn-sm">
                    &larr; Voltar ao Dashboard
                </a>
            </div>
            <img src="assets/estg.png" class="logo-estg img-fluid" alt="Politécnico de Leiria — ESTG">
        </div>
    </header>

    <main class="container pb-5">

        <!-- Seletor rápido para alternar entre todos os sensores e atuadores -->
        <section class="mb-4" aria-labelledby="titulo-seletor">
            <h2 id="titulo-seletor" class="titulo-seccao h5 mb-3">Selecionar Dispositivo</h2>
            <div class="d-flex flex-wrap gap-2 seletor-historico">
                <?php foreach ($dispositivos as $id => $info): ?>
                    <?php $ativo = ($id === $dispositivo_id && $dispositivo_encontrado); ?>
                    <a href="historico.php?dispositivo=<?php echo urlencode($id); ?>"
                        class="btn btn-sm <?php echo $ativo ? 'btn-primary' : 'btn-outline-secondary'; ?>">
                        <?php echo htmlspecialchars($info['nome'], ENT_QUOTES, 'UTF-8'); ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>

        <?php if (!$dispositivo_encontrado): ?>
            <div class="alert alert-danger" role="alert">
                Dispositivo inválido ou não encontrado. Selecione um dos dispositivos disponíveis acima.
            </div>
        <?php else: ?>
            <!-- Resumo do dispositivo selecionado -->
            <section class="mb-4" aria-labelledby="titulo-resumo-dispositivo">
                <div class="card shadow-sm">
                    <div
                        class="card-header <?php echo $info_dispositivo['tipo'] === 'sensor' ? 'sensor' : 'atuador'; ?> d-flex justify-content-between align-items-center">
                        <h2 id="titulo-resumo-dispositivo" class="h5 mb-0">
                            <?php echo htmlspecialchars($info_dispositivo['nome'], ENT_QUOTES, 'UTF-8'); ?>
                        </h2>
                        <span class="badge text-bg-light text-dark">
                            <?php echo htmlspecialchars($info_dispositivo['origem'], ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                    </div>
                    <div
                        class="card-body d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                        <div>
                            <p class="mb-1 text-muted">
                                <?php echo htmlspecialchars($info_dispositivo['descricao'], ENT_QUOTES, 'UTF-8'); ?>
                            </p>
                            <p class="mb-0 small text-muted">
                                Total de registos guardados: <strong><?php echo $total_registos; ?></strong>
                                <?php if ($total_registos > $limite_registos): ?>
                                    (a apresentar os <?php echo $limite_registos; ?> mais recentes)
                                <?php endif; ?>
                            </p>
                        </div>
                        <div class="text-md-end">
                            <div class="small text-muted">Estado Atual</div>
                            <div class="valor-destaque">
                                <?php echo htmlspecialchars($visual_atual['texto_valor'], ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                            <div class="small text-muted">
                                Última atualização:
                                <?php echo htmlspecialchars($estado_atual['hora'], ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <?php if ($dados_grafico !== null): ?>
                <!-- Gráfico cronológico (Chart.js) -->
                <section class="mb-4" aria-labelledby="titulo-grafico">
                    <h2 id="titulo-grafico" class="titulo-seccao h5 mb-3">Evolução Temporal (Gráfico)</h2>
                    <div class="card shadow-sm">
                        <div class="card-body">
                            <div class="grafico-wrapper">
                                <canvas id="grafico-historico" role="img"
                                    aria-label="Gráfico cronológico de <?php echo htmlspecialchars($info_dispositivo['nome'], ENT_QUOTES, 'UTF-8'); ?>"></canvas>
                            </div>
                        </div>
                    </div>
                </section>
            <?php endif; ?>

            <!-- Tabela de registos do ficheiro log.txt -->
            <section aria-labelledby="titulo-registos">
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
                    <h2 id="titulo-registos" class="titulo-seccao h5 mb-0">Registos Cronológicos (mais recentes primeiro)</h2>
                    <?php if (!empty($registos_exibidos)): ?>
                        <div class="d-flex align-items-center gap-2">
                            <span id="contador-filtro" class="small text-muted"></span>
                            <label for="filtro-historico" class="visually-hidden">Filtrar registos</label>
                            <input type="search" id="filtro-historico" class="form-control form-control-sm filtro-tabela"
                                placeholder="Filtrar data, valor ou estado...">
                            <button type="button" id="btn-limpar-filtro" class="btn btn-outline-secondary btn-sm" hidden>
                                Limpar
                            </button>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="card shadow-sm">
                    <div class="card-body p-0">
                        <?php if (empty($registos_exibidos)): ?>
                            <div class="p-4 text-center text-muted">
                                Ainda não existem registos no histórico deste dispositivo.
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-striped table-hover align-middle mb-0 tabela-dispositivos">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th>Data e Hora</th>
                                            <th>Valor / Estado</th>
                                            <th>Classificação</th>
                                        </tr>
                                    </thead>
                                    <tbody id="corpo-tabela-historico">
                                        <?php foreach ($registos_exibidos as $indice => $registo): ?>
                                            <?php $visual_linha = obter_estado_visual($dispositivo_id, $registo['valor']); ?>
                                            <tr>
                                                <td><?php echo $indice + 1; ?></td>
                                                <td><?php echo htmlspecialchars($registo['hora'], ENT_QUOTES, 'UTF-8'); ?></td>
                                                <td class="fw-semibold">
                                                    <?php echo htmlspecialchars($visual_linha['texto_valor'], ENT_QUOTES, 'UTF-8'); ?>
                                                </td>
                                                <td>
                                                    <span
                                                        class="badge rounded-pill <?php echo htmlspecialchars($visual_linha['alerta_classe'], ENT_QUOTES, 'UTF-8'); ?>">
                                                        <?php echo htmlspecialchars($visual_linha['alerta_texto'], ENT_QUOTES, 'UTF-8'); ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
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
    <script src="script.js"></script>

    <?php if ($dados_grafico !== null): ?>
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
        <script>
            'use strict';

            (() => {
                const canvas = document.getElementById('grafico-historico');
                if (!canvas || typeof Chart === 'undefined') return;

                const cfg = <?php echo json_encode(
                    $dados_grafico,
                    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
                ); ?>;

                const corLinha = cfg.eh_numerico ? '#751d0e' : '#b83227';
                const corFundo = cfg.eh_numerico ? 'rgba(117, 29, 14, 0.14)' : 'rgba(184, 50, 39, 0.14)';

                const formatarEstado = (v) => {
                    if (cfg.eh_movimento) {
                        return v === 1 ? 'Detetado' : 'Sem movimento';
                    }
                    return v === 1 ? 'Ligado' : 'Desligado';
                };

                new Chart(canvas, {
                    type: 'line',
                    data: {
                        labels: cfg.labels,
                        datasets: [{
                            label: cfg.unidade ? `${cfg.titulo} (${cfg.unidade})` : cfg.titulo,
                            data: cfg.valores,
                            borderColor: corLinha,
                            backgroundColor: corFundo,
                            borderWidth: 2.5,
                            pointRadius: 3,
                            pointHoverRadius: 5,
                            fill: true,
                            tension: cfg.eh_numerico ? 0.25 : 0,
                            stepped: !cfg.eh_numerico,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: {
                            mode: 'index',
                            intersect: false,
                        },
                        plugins: {
                            legend: {
                                display: true,
                                position: 'top',
                            },
                            tooltip: {
                                callbacks: {
                                    label: (ctx) => {
                                        const val = ctx.parsed.y;
                                        if (cfg.eh_numerico) {
                                            return `${cfg.titulo}: ${val} ${cfg.unidade}`;
                                        }
                                        return `${cfg.titulo}: ${formatarEstado(val)}`;
                                    },
                                },
                            },
                        },
                        scales: {
                            x: {
                                ticks: {
                                    maxTicksLimit: 8,
                                    maxRotation: 0,
                                },
                            },
                            y: cfg.eh_numerico
                                ? {
                                    title: {
                                        display: true,
                                        text: cfg.unidade,
                                    },
                                }
                                : {
                                    min: 0,
                                    max: 1,
                                    ticks: {
                                        stepSize: 1,
                                        callback: (val) => formatarEstado(val),
                                    },
                                },
                        },
                    },
                });
            })();
        </script>
    <?php endif; ?>

</body>

</html>
