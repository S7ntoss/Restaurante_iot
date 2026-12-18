<?php
/**
 * Página de autenticação (login) da plataforma Restaurante Inteligente.
 * Toda a lógica de validação e redirecionamento é executada antes do envio de HTML.
 */

session_start();

// Carrega as credenciais/níveis de acesso e o módulo de auditoria
require_once __DIR__ . '/config/credenciais.php';
require_once __DIR__ . '/config/sistema.php';

// Se o utilizador já tiver sessão ativa, redireciona diretamente para o dashboard
if (isset($_SESSION['username'])) {
    header('Location: dashboard.php');
    exit();
}

$erro_login = '';
$username_introduzido = $_COOKIE['restaurante_user'] ?? '';
$lembrar_ativo = isset($_COOKIE['restaurante_user']);

// Processa o formulário apenas quando submetido por POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') { 
    $username_introduzido = trim((string) ($_POST['username'] ?? ''));
    $password_introduzida = (string) ($_POST['password'] ?? '');
    $lembrar_ativo = isset($_POST['lembrar_utilizador']);

    $utilizadores = obter_utilizadores();

    // Verifica se o utilizador existe e se a palavra-passe corresponde ao hash guardado
    if (
        $username_introduzido !== '' &&
        array_key_exists($username_introduzido, $utilizadores) &&
        password_verify($password_introduzida, $utilizadores[$username_introduzido]['password_hash'])
    ) {
        $dados_utilizador = $utilizadores[$username_introduzido];

        // Guarda ou limpa o cookie apenas com o nome de utilizador (nunca guarda a palavra-passe)
        if ($lembrar_ativo) {
            setcookie('restaurante_user', $username_introduzido, time() + (30 * 24 * 60 * 60), '/', '', false, true);
        } else {
            setcookie('restaurante_user', '', time() - 3600, '/', '', false, true);
        }

        // Regenera o ID da sessão para prevenir ataques de session fixation
        session_regenerate_id(true);
        $_SESSION['username'] = $username_introduzido;
        $_SESSION['nivel']    = $dados_utilizador['nivel'];
        $_SESSION['perfil']   = $dados_utilizador['perfil'];

        // Regista o login bem-sucedido no ficheiro auditoria.txt
        registar_auditoria(
            $username_introduzido,
            'LOGIN',
            'Sessão iniciada com sucesso (' . $dados_utilizador['perfil'] . ')'
        );

        header('Location: dashboard.php');
        exit();
    }

    // Regista a tentativa falhada (nunca guarda a palavra-passe no log)
    registar_auditoria(
        $username_introduzido !== '' ? $username_introduzido : 'desconhecido',
        'LOGIN',
        'Tentativa de login falhada'
    );

    $erro_login = 'Autenticação falhada. Verifique o utilizador e a palavra-passe.';
}
?>
<!DOCTYPE html>
<html lang="pt">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — Restaurante Inteligente</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Anton&amp;family=Pacifico&amp;family=Poppins:wght@400;500;600;700&amp;display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet"
        integrity="sha384-sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB" crossorigin="anonymous">
    <link rel="stylesheet" href="css/login.css">
</head>

<body class="pagina-login">

    <main class="container py-5">
        <div class="row justify-content-center">
            <div class="col-12 d-flex justify-content-center">

                <form action="index.php" method="POST" class="AulaForm login-card">
                    <!-- Aba decorativa em bordô no topo do cartão -->
                    <div class="fita-topo" aria-hidden="true"></div>

                    <!-- Moldura interna dupla estilo ementa com detalhes nos 4 cantos -->
                    <div class="moldura-ementa" aria-hidden="true">
                        <span class="canto-ementa canto-tl">
                            <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                <path d="M4 3v5a2 2 0 0 0 2 2v11h1.5V10a2 2 0 0 0 2-2V3H8v4.5H7V3H5.5v4.5H4.5V3H4zm12.5 0c-1.4 0-2.5 1.8-2.5 4.2 0 1.7.7 3 1.7 3.5V21H17V3h-.5z"></path>
                            </svg>
                        </span>
                        <span class="canto-ementa canto-tr">
                            <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                <path d="M4 3v5a2 2 0 0 0 2 2v11h1.5V10a2 2 0 0 0 2-2V3H8v4.5H7V3H5.5v4.5H4.5V3H4zm12.5 0c-1.4 0-2.5 1.8-2.5 4.2 0 1.7.7 3 1.7 3.5V21H17V3h-.5z"></path>
                            </svg>
                        </span>
                        <span class="canto-ementa canto-bl">
                            <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                <path d="M4 3v5a2 2 0 0 0 2 2v11h1.5V10a2 2 0 0 0 2-2V3H8v4.5H7V3H5.5v4.5H4.5V3H4zm12.5 0c-1.4 0-2.5 1.8-2.5 4.2 0 1.7.7 3 1.7 3.5V21H17V3h-.5z"></path>
                            </svg>
                        </span>
                        <span class="canto-ementa canto-br">
                            <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                <path d="M4 3v5a2 2 0 0 0 2 2v11h1.5V10a2 2 0 0 0 2-2V3H8v4.5H7V3H5.5v4.5H4.5V3H4zm12.5 0c-1.4 0-2.5 1.8-2.5 4.2 0 1.7.7 3 1.7 3.5V21H17V3h-.5z"></path>
                            </svg>
                        </span>
                    </div>

                    <div class="login-conteudo">
                        <!-- Cabeçalho centrado com título tipográfico integrado -->
                        <div class="text-center mb-4">
                            <h1 class="titulo-login mb-1">
                                <span class="titulo-cursivo">Restaurante</span>
                                <span class="titulo-impacto">INTELIGENTE</span>
                            </h1>
                            <p class="subtitulo-login mb-0">Acesso à Plataforma IoT</p>
                        </div>

                        
                        <!-- Foto da pizza -->
                        <div class="avatar-login-wrapper text-center mb-4">
                            <img src="assets/pizza.png" alt="Restaurante Inteligente" class="pizza-logo-img">
                        </div>


                        <?php if ($erro_login !== ''): ?>
                            <div class="alert alert-danger py-2 small text-center mb-4 alerta-login" role="alert">
                                <?php echo htmlspecialchars($erro_login, ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                        <?php endif; ?>

                        <!-- Campo Username vertical -->
                        <div class="campo-login-vertical mb-3">
                            <label for="username" class="label-vertical">Username</label>
                            <input
                                type="text"
                                class="form-control input-vertical"
                                id="username"
                                name="username"
                                value="<?php echo htmlspecialchars($username_introduzido, ENT_QUOTES, 'UTF-8'); ?>"
                                placeholder="Username"
                                autocomplete="username"
                                required
                            >
                        </div>

                        <!-- Campo Password vertical com botão mostrar/ocultar -->
                        <div class="campo-login-vertical mb-3">
                            <label for="password" class="label-vertical">Password</label>
                            <div class="password-wrapper">
                                <input
                                    type="password"
                                    class="form-control input-vertical input-vertical-password"
                                    id="password"
                                    name="password"
                                    placeholder="Password"
                                    autocomplete="current-password"
                                    required
                                >
                                <button
                                    type="button"
                                    id="toggle-password"
                                    class="btn-olho-password"
                                    aria-label="Mostrar ou ocultar password"
                                >
                                    <svg id="icon-eye-off" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M17.94 17.94A10.94 10.94 0 0 1 12 20c-7 0-11-8-11-8a21.77 21.77 0 0 1 5.06-5.94"></path>
                                        <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a21.8 21.8 0 0 1-2.16 3.19"></path>
                                        <path d="M14.12 14.12a3 3 0 1 1-4.24-4.24"></path>
                                        <line x1="1" y1="1" x2="23" y2="23"></line>
                                    </svg>
                                    <svg id="icon-eye-on" class="d-none" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                        <circle cx="12" cy="12" r="3"></circle>
                                    </svg>
                                </button>

                            </div>
                        </div>

                        <!-- Opção Lembrar utilizador centrada -->
                        <div class="d-flex justify-content-center mb-4 mt-3">
                            <div class="form-check">
                                <input
                                    class="form-check-input check-restaurante"
                                    type="checkbox"
                                    id="lembrar_utilizador"
                                    name="lembrar_utilizador"
                                    value="1"
                                    <?php echo $lembrar_ativo ? 'checked' : ''; ?>
                                >
                                <label class="form-check-label label-check" for="lembrar_utilizador">
                                    Lembrar utilizador
                                </label>
                            </div>
                        </div>

                        <!-- Botão ENTRAR em vermelho coral com tipografia condensada -->
                        <div class="text-center">
                            <button type="submit" class="btn btn-entrar">ENTRAR</button>
                        </div>
                    </div>
                </form>

            </div>
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-FKyoEForCGlyvwx9Hj09JcYn3nv7wiPVlz7YYwJrWVcXK/BmnVDxM+D2scQbITxI"
        crossorigin="anonymous"></script>
    <script>
    const inputPassword = document.getElementById('password');
    const btnToggle = document.getElementById('toggle-password');
    const iconEyeOff = document.getElementById('icon-eye-off');
    const iconEyeOn = document.getElementById('icon-eye-on');

    if (inputPassword && btnToggle && iconEyeOff && iconEyeOn) {
        btnToggle.addEventListener('click', () => {
            const estaOculta = inputPassword.type === 'password';
            inputPassword.type = estaOculta ? 'text' : 'password';

            iconEyeOff.classList.toggle('d-none', estaOculta);
            iconEyeOn.classList.toggle('d-none', !estaOculta);

            // Dispara uma animação rápida de escala no botão
            btnToggle.classList.remove('animar-olho');
            void btnToggle.offsetWidth; // reinicia a animação
            btnToggle.classList.add('animar-olho');
        });
    }
</script>

</body>

</html>
