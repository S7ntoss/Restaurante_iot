<?php
/**
 * Página de autenticação (login) da plataforma Restaurante Inteligente.
 * Toda a lógica de validação e redirecionamento é executada antes do envio de HTML.
 */

session_start();

// Carrega as credenciais guardadas num ficheiro separado
require_once __DIR__ . '/config/credenciais.php';

// Se o utilizador já tiver sessão ativa, redireciona diretamente para o dashboard
if (isset($_SESSION['username'])) {
    header('Location: dashboard.php');
    exit();
}

$erro_login = '';
$username_introduzido = '';

// Processa o formulário apenas quando submetido por POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username_introduzido = trim($_POST['username'] ?? '');
    $password_introduzida = $_POST['password'] ?? '';

    $utilizadores = obter_utilizadores();

    // Verifica se o utilizador existe e se a palavra-passe corresponde ao hash guardado
    if (
        $username_introduzido !== '' &&
        array_key_exists($username_introduzido, $utilizadores) &&
        password_verify($password_introduzida, $utilizadores[$username_introduzido])
    ) {
        // Regenera o ID da sessão para prevenir ataques de session fixation
        session_regenerate_id(true);
        $_SESSION['username'] = $username_introduzido;

        header('Location: dashboard.php');
        exit();
    }

    $erro_login = 'Autenticação falhada. Verifique o utilizador e a palavra-passe.';
}
?>
<!DOCTYPE html>
<html lang="pt">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — Restaurante Inteligente</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet"
        integrity="sha384-sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB" crossorigin="anonymous">
    <link rel="stylesheet" href="style.css">
</head>

<body class="pagina-login">

    <main class="container py-5">
        <div class="row justify-content-center">
            <div class="col-12 d-flex justify-content-center">

                <form action="index.php" method="POST" class="AulaForm login-card shadow-sm">
                    <div class="text-center mb-3">
                        <a href="index.php">
                            <img src="assets/estg_h.png" alt="Logótipo ESTG" class="login-logo img-fluid mb-2">
                        </a>
                        <h1 class="h4 mb-1">Restaurante Inteligente</h1>
                        <p class="text-muted small mb-0">Acesso à Plataforma de Monitorização IoT</p>
                    </div>

                    <?php if ($erro_login !== ''): ?>
                        <div class="alert alert-danger text-center py-2" role="alert">
                            <?php echo htmlspecialchars($erro_login, ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                    <?php endif; ?>

                    <div class="mb-3">
                        <label for="username" class="form-label">Utilizador</label>
                        <input
                            type="text"
                            class="form-control"
                            id="username"
                            name="username"
                            value="<?php echo htmlspecialchars($username_introduzido, ENT_QUOTES, 'UTF-8'); ?>"
                            placeholder="gerente ou funcionario"
                            autocomplete="username"
                            required
                        >
                    </div>

                    <div class="mb-3">
                        <label for="password" class="form-label">Palavra-passe</label>
                        <input
                            type="password"
                            class="form-control"
                            id="password"
                            name="password"
                            placeholder="Introduza a palavra-passe"
                            autocomplete="current-password"
                            required
                        >
                    </div>

                    <button type="submit" class="btn btn-primary w-100">Entrar</button>
                </form>

            </div>
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-FKyoEForCGlyvwx9Hj09JcYn3nv7wiPVlz7YYwJrWVcXK/BmnVDxM+D2scQbITxI"
        crossorigin="anonymous"></script>
</body>

</html>