<?php
/**
 * Ficheiro separado de credenciais de autenticação do Restaurante Inteligente.
 * As palavras-passe são armazenadas exclusivamente através de hash (bcrypt), nunca em texto simples.
 */

/**
 * Devolve o array associativo de utilizadores autorizados e respetivos hashes.
 *
 * @return array<string, string>
 */
function obter_utilizadores()
{
    return [
        'gerente'     => '$2y$10$R9n578JxRXOiWaZA7L/78OmfwZzLIllfJ47TaBRJetLSgQ7cDi8b6',
        'funcionario' => '$2y$10$uw7SlPKzx18GLSiaIjNZOO/DVE0SXieP82giDZATsMl8cAcCopPGW',
    ];
}