<?php
/**
 * Ficheiro separado de credenciais e níveis de privilégio do Restaurante Inteligente.
 * As palavras-passe são armazenadas exclusivamente através de hash (bcrypt), nunca em texto simples.
 *
 * Níveis de acesso:
 *  1 (Consulta)      - Dashboard, histórico e galeria apenas de leitura.
 *  2 (Operação)      - Nível 1 + controlo remoto de atuadores.
 *  3 (Administração) - Nível 2 + painel de administração técnica, auditoria e manutenção da galeria.
 */

define('NIVEL_CONSULTA', 1);
define('NIVEL_OPERACAO', 2);
define('NIVEL_ADMIN', 3);

/**
 * Devolve o mapa de utilizadores autorizados, respetivo hash e nível de privilégio.
 *
 * @return array<string, array{password_hash: string, nivel: int, perfil: string}>
 */
function obter_utilizadores(): array
{
    return [
        'funcionario' => [
            'password_hash' => '$2y$10$uw7SlPKzx18GLSiaIjNZOO/DVE0SXieP82giDZATsMl8cAcCopPGW',
            'nivel'         => NIVEL_CONSULTA,
            'perfil'        => 'Consulta',
        ],
        'gerente' => [
            'password_hash' => '$2y$10$R9n578JxRXOiWaZA7L/78OmfwZzLIllfJ47TaBRJetLSgQ7cDi8b6',
            'nivel'         => NIVEL_OPERACAO,
            'perfil'        => 'Operação',
        ],
        'admin' => [
            'password_hash' => '$2y$12$.W/OcsCMozYNX6KorKOjnudu2bn1QV2PqOsP/zXl/Z5txdFO.IIE2',
            'nivel'         => NIVEL_ADMIN,
            'perfil'        => 'Administração',
        ],
    ];
}

/**
 * Obtém o nível numérico do utilizador (0 se não existir).
 */
function obter_nivel_utilizador(string $username): int
{
    $utilizadores = obter_utilizadores();
    return $utilizadores[$username]['nivel'] ?? 0;
}

/**
 * Obtém o rótulo legível do perfil do utilizador.
 */
function obter_perfil_utilizador(string $username): string
{
    $utilizadores = obter_utilizadores();
    return $utilizadores[$username]['perfil'] ?? 'Sem acesso';
}

/**
 * Obtém o nome simplificado para exibição na barra de navegação.
 */
function obter_nome_exibicao_utilizador(string $username): string
{
    $nomes = [
        'funcionario' => 'Funcionário',
        'gerente'     => 'Gerente',
        'admin'       => 'Admin',
    ];

    return $nomes[$username] ?? ucfirst($username);
}

/**
 * Verifica se o utilizador cumpre o nível mínimo exigido.
 */
function utilizador_tem_nivel(string $username, int$nivel_minimo): bool
{
    return obter_nivel_utilizador($username) >=$nivel_minimo;
}
