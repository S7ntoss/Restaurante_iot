<?php
/**
 * Encerra a sessão ativa do utilizador, regista a saída na auditoria,
 * limpa o cookie de sessão e redireciona para a página de login.
 */

session_start();

// Regista o logout na auditoria ANTES de limpar a sessão
if (isset($_SESSION['username'])) {
    require_once __DIR__ . '/config/dispositivos.php';
    require_once __DIR__ . '/config/sistema.php';
    registar_auditoria((string) $_SESSION['username'], 'LOGOUT', 'Sessão terminada');
}

// Limpa todas as variáveis de sessão em memória
$_SESSION = [];

// Expira o cookie da sessão (PHPSESSID) no browser
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

session_destroy();

header('Location: index.php');
exit();
