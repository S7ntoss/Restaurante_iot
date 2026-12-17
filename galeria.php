<?php
/**
 * Galeria das últimas imagens capturadas pela webcam.
 * - Nível 1 (funcionario): acesso bloqueado (403).
 * - Nível 2 (gerente): consulta do histórico de imagens.
 * - Nível 3 (admin): consulta e manutenção de espaço (com registo em auditoria.txt).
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

// Garante token CSRF ativo para as ações de manutenção do administrador
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$pasta_historico_rel = 'api/files/webcam/historico';
$pasta_historico_fs = PASTA_FILES . '/webcam/historico';
$padrao_ficheiro = '/^captura_(\d{8})_(\d{6})_([a-f0-9]{4})\.(jpg|png)$/';

// Processa eliminação individual ou limpeza do histórico (exclusivo do admin)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao'])) {
    if (!$eh_admin) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Acesso negado: apenas o administrador pode eliminar imagens do histórico.';
        exit();
    }

    $token_recebido = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals($_SESSION['csrf_token'], $token_recebido)) {
        $_SESSION['msg_galeria'] = [
            'tipo'  => 'danger',
            'texto' => 'Pedido inválido. Atualize a página e tente novamente.',
        ];
        header('Location: galeria.php');
        exit();
    }

    $acao = (string) $_POST['acao'];
    $base_real = realpath($pasta_historico_fs);

    if ($base_real === false) {
        $_SESSION['msg_galeria'] = [
            'tipo'  => 'warning',
            'texto' => 'Ainda não existe pasta de histórico de imagens.',
        ];
    } elseif ($acao === 'eliminar') {
        $nome_pedido = basename((string) ($_POST['ficheiro'] ?? ''));
        if (preg_match($padrao_ficheiro, $nome_pedido)) {
            $caminho_real = realpath($pasta_historico_fs . '/' . $nome_pedido);
            $prefixo = $base_real . DIRECTORY_SEPARATOR;

            if ($caminho_real !== false && strpos($caminho_real, $prefixo) === 0 && is_file($caminho_real)) {
                if (@unlink($caminho_real)) {
                    registar_auditoria($utilizador_atual, 'GALERIA', "Manutenção: eliminou {$nome_pedido}");
                    $_SESSION['msg_galeria'] = [
                        'tipo'  => 'success',
                        'texto' => 'Imagem eliminada com sucesso (ação registada na auditoria).',
                    ];
                } else {
                    $_SESSION['msg_galeria'] = [
                        'tipo'  => 'danger',
                        'texto' => 'Não foi possível eliminar a imagem. Verifique as permissões.',
                    ];
                }
            } else {
                $_SESSION['msg_galeria'] = [
                    'tipo'  => 'warning',
                    'texto' => 'A imagem selecionada já não existe no histórico.',
                ];
            }
        } else {
            $_SESSION['msg_galeria'] = [
                'tipo'  => 'danger',
                'texto' => 'Nome de ficheiro inválido.',
            ];
        }
    } elseif ($acao === 'limpar') {
        $entradas = @scandir($pasta_historico_fs);
        $removidas = 0;

        if ($entradas !== false) {
            foreach ($entradas as $nome) {
                if (!preg_match($padrao_ficheiro, $nome)) {
                    continue;
                }
                $caminho_real = realpath($pasta_historico_fs . '/' . $nome);
                $prefixo = $base_real . DIRECTORY_SEPARATOR;
                if ($caminho_real !== false && strpos($caminho_real, $prefixo) === 0 && is_file($caminho_real)) {
                    if (@unlink($caminho_real)) {
                        $removidas++;
                    }
                }
            }
        }

        if ($removidas > 0) {
            registar_auditoria($utilizador_atual, 'GALERIA', "Manutenção: limpou histórico ({$removidas} imagem(ns))");
        }

        $_SESSION['msg_galeria'] = [
            'tipo'  => 'success',
            'texto' => "Histórico limpo ({$removidas} imagem(ns) removida(s)). A última captura do dashboard foi mantida.",
        ];
    }

    header('Location: galeria.php');
    exit();
}

// Bloqueia acesso de leitura a utilizadores de nível 1 (funcionario)
if (!$pode_operar) {
    http_response_code(403);
}

$msg_galeria = $_SESSION['msg_galeria'] ?? null;
unset($_SESSION['msg_galeria']);

// Lista as imagens disponíveis ordenadas da mais recente para a mais antiga
$imagens = [];
if ($pode_operar && is_dir($pasta_historico_fs)) {
    $entradas = @scandir($pasta_historico_fs);
    if ($entradas !== false) {
        $validos = [];
        foreach ($entradas as $nome) {
            if (preg_match($padrao_ficheiro, $nome, $m)) {
                $validos[] = [$nome, $m];
            }
        }

        usort($validos, static function (array $a, array $b): int {
            return strcmp($b[0], $a[0]);
        });

        foreach ($validos as [$nome, $m]) {
            $caminho_fs = $pasta_historico_fs . '/' . $nome;
            if (!is_file($caminho_fs)) {
                continue;
            }

            $dt = DateTime::createFromFormat('Ymd_His', $m[1] . '_' . $m[2]);
            $data_formatada = ($dt !== false)
                ? $dt->format('Y-m-d H:i:s')
                : date('Y-m-d H:i:s', (int) filemtime($caminho_fs));

            $tamanho_kb = round(((int) filesize($caminho_fs)) / 1024, 1);

            $imagens[] = [
                'nome'       => $nome,
                'url'        => $pasta_historico_rel . '/' . rawurlencode($nome),
                'data'       => $data_formatada,
                'formato'    => strtoupper($m[4]),
                'tamanho_kb' => $tamanho_kb,
            ];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Galeria de Capturas — Restaurante Inteligente</title>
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
                        <a class="nav-link active" aria-current="page" href="galeria.php">Galeria</a>
                    <?php endif; ?>
                    <?php if ($eh_admin): ?>
                        <a class="nav-link" href="admin.php">Administração</a>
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
                <h1 class="h2 mb-1">Histórico de Imagens da Câmara</h1>
                <p class="text-muted mb-0">
                    Últimas capturas recebidas pela API da webcam (máximo de 20 registos).
                </p>
            </div>
            <img src="assets/estg.png" class="logo-estg img-fluid" alt="Politécnico de Leiria — ESTG">
        </div>
    </header>

    <main class="container pb-5">

        <?php if (!$pode_operar): ?>
            <div class="card shadow-sm">
                <div class="card-body text-center py-5">
                    <h2 class="h4 text-danger mb-2">Acesso negado (403)</h2>
                    <p class="text-muted mb-4">
                        O seu perfil (<strong><?php echo htmlspecialchars($perfil_atual, ENT_QUOTES, 'UTF-8'); ?></strong>)
                        não tem permissão para consultar o histórico de imagens da câmara.
                    </p>
                    <a href="dashboard.php" class="btn btn-primary">Voltar ao Dashboard</a>
                </div>
            </div>
        <?php else: ?>

            <?php if (is_array($msg_galeria)): ?>
                <div class="alert alert-<?php echo htmlspecialchars($msg_galeria['tipo'], ENT_QUOTES, 'UTF-8'); ?> mb-4" role="alert">
                    <?php echo htmlspecialchars($msg_galeria['texto'], ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h2 class="titulo-seccao h5 mb-0">
                    Capturas Guardadas
                    <span class="badge text-bg-secondary ms-1"><?php echo count($imagens); ?> / 20</span>
                </h2>

                <?php if ($eh_admin && count($imagens) > 0): ?>
                    <form action="galeria.php" method="POST"
                        data-confirmar="Manutenção de espaço: tem a certeza que pretende limpar todo o histórico? Esta ação fica registada na auditoria.">
                        <input type="hidden" name="csrf_token"
                            value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="acao" value="limpar">
                        <button type="submit" class="btn btn-outline-danger btn-sm">
                            Limpar Histórico
                        </button>
                    </form>
                <?php endif; ?>
            </div>

            <?php if (count($imagens) === 0): ?>
                <div class="card shadow-sm">
                    <div class="card-body text-center py-5 text-muted">
                        <p class="fw-semibold mb-1">Ainda não existem capturas no histórico.</p>
                        <p class="small mb-0">
                            Assim que enviar uma nova foto pelo <code>camera.html</code> ou pela webcam para
                            <code>api/upload.php</code>, esta aparecerá aqui.
                        </p>
                    </div>
                </div>
            <?php else: ?>
                <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-4 g-3">
                    <?php foreach ($imagens as $img): ?>
                        <div class="col">
                            <div class="card h-100 shadow-sm">
                                <div class="ratio ratio-4x3 bg-light">
                                    <img src="<?php echo htmlspecialchars($img['url'], ENT_QUOTES, 'UTF-8'); ?>"
                                        alt="Captura da webcam em <?php echo htmlspecialchars($img['data'], ENT_QUOTES, 'UTF-8'); ?>"
                                        class="object-fit-cover rounded-top" loading="lazy">
                                </div>
                                <div class="card-body d-flex flex-column">
                                    <p class="fw-semibold small mb-1">
                                        <?php echo htmlspecialchars($img['data'], ENT_QUOTES, 'UTF-8'); ?>
                                    </p>
                                    <p class="text-muted small mb-3">
                                        <?php echo htmlspecialchars($img['formato'], ENT_QUOTES, 'UTF-8'); ?>
                                        · <?php echo htmlspecialchars((string) $img['tamanho_kb'], ENT_QUOTES, 'UTF-8'); ?> kB
                                    </p>

                                    <div class="mt-auto d-flex gap-2">
                                        <a href="<?php echo htmlspecialchars($img['url'], ENT_QUOTES, 'UTF-8'); ?>"
                                            target="_blank" rel="noopener noreferrer"
                                            class="btn btn-outline-primary btn-sm flex-grow-1">
                                            Abrir
                                        </a>

                                        <?php if ($eh_admin): ?>
                                            <form action="galeria.php" method="POST"
                                                data-confirmar="Manutenção de espaço: eliminar esta captura do histórico? A ação fica registada na auditoria.">
                                                <input type="hidden" name="csrf_token"
                                                    value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <input type="hidden" name="acao" value="eliminar">
                                                <input type="hidden" name="ficheiro"
                                                    value="<?php echo htmlspecialchars($img['nome'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <button type="submit" class="btn btn-outline-danger btn-sm">
                                                    Eliminar
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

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

        document.querySelectorAll('form[data-confirmar]').forEach((form) => {
            form.addEventListener('submit', (evento) => {
                if (!window.confirm(form.dataset.confirmar)) {
                    evento.preventDefault();
                }
            });
        });
    </script>

</body>

</html>
