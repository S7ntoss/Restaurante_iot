<?php
/**
 * Encerra a sessão ativa do utilizador e redireciona para a página de login.
 */

session_start();

// Limpa todas as variáveis de sessão em memória e destrói a sessão no servidor
$_SESSION = [];
session_unset();
session_destroy();

header('Location: index.php');
exit();