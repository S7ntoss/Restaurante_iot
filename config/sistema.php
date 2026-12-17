<?php
/**
 * Funções de administração técnica do sistema Restaurante Inteligente.
 * Persistência exclusivamente em ficheiros de texto simples (.txt), sem JSON/XML nem BD:
 *  - api/files/sistema/limites.txt   (limites de alerta em formato chave=valor)
 *  - api/files/sistema/auditoria.txt (registo acumulativo de ações críticas)
 */

if (!defined('PASTA_FILES')) {
    require_once __DIR__ . '/dispositivos.php';
}

define('PASTA_SISTEMA', PASTA_FILES . '/sistema');
define('FICHEIRO_LIMITES', PASTA_SISTEMA . '/limites.txt');
define('FICHEIRO_AUDITORIA', PASTA_SISTEMA . '/auditoria.txt');
define('LIMITE_EXIBICAO_AUDITORIA', 100);

/**
 * Garante a existência da pasta api/files/sistema/.
 */
function garantir_pasta_sistema(): bool
{
    if (is_dir(PASTA_SISTEMA)) {
        return true;
    }

    return mkdir(PASTA_SISTEMA, 0755, true) || is_dir(PASTA_SISTEMA);
}

/**
 * Valores por omissão para os limites de alerta dos sensores ambientais.
 */
function obter_limites_padrao(): array
{
    return [
        'temp_min' => 15.0,
        'temp_max' => 30.0,
        'hum_min'  => 30.0,
        'hum_max'  => 70.0,
    ];
}

/**
 * Lê os limites de alerta guardados em limites.txt (formato chave=valor).
 * Devolve os valores por omissão para qualquer chave ausente ou inválida.
 */
function ler_limites_alerta(): array
{
    $limites = obter_limites_padrao();

    if (!is_file(FICHEIRO_LIMITES) || !is_readable(FICHEIRO_LIMITES)) {
        return $limites;
    }

    $linhas = @file(FICHEIRO_LIMITES, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($linhas === false) {
        return $limites;
    }

    foreach ($linhas as $linha) {
        $linha = trim($linha);
        if ($linha === '' || strpos($linha, '#') === 0 || strpos($linha, '=') === false) {
            continue;
        }

        [$chave, $valor] = explode('=', $linha, 2);
        $chave = trim($chave);
        $valor = str_replace(',', '.', trim($valor));

        if (array_key_exists($chave, $limites) && is_numeric($valor)) {
            $limites[$chave] = (float) $valor;
        }
    }

    if ($limites['temp_min'] >= $limites['temp_max'] || $limites['hum_min'] >= $limites['hum_max']) {
        return obter_limites_padrao();
    }

    return $limites;
}

/**
 * Grava os novos limites de alerta em limites.txt com bloqueio exclusivo.
 */
function guardar_limites_alerta(array $novos): bool
{
    if (!garantir_pasta_sistema()) {
        return false;
    }

    $padrao = obter_limites_padrao();
    $linhas = [
        '# Limites de alerta — Restaurante Inteligente',
        '# Atualizado em: ' . date('Y-m-d H:i:s'),
    ];

    foreach (array_keys($padrao) as $chave) {
        $valor = isset($novos[$chave]) ? (float) $novos[$chave] : $padrao[$chave];
        $linhas[] = $chave . '=' . number_format($valor, 1, '.', '');
    }

    $conteudo = implode(PHP_EOL, $linhas) . PHP_EOL;
    return file_put_contents(FICHEIRO_LIMITES, $conteudo, LOCK_EX) !== false;
}

/**
 * Sanitiza um campo de texto antes de o gravar no ficheiro de auditoria.
 */
function limpar_campo_auditoria(string $texto, int $max_len = 120): string
{
    $limpo = preg_replace('/[\r\n\t|]+/', ' ', trim($texto));
    if ($limpo === null) {
        $limpo = '';
    }

    if (function_exists('mb_substr')) {
        return mb_substr($limpo, 0, $max_len, 'UTF-8');
    }

    return substr($limpo, 0, $max_len);
}

/**
 * Acrescenta uma entrada ao registo acumulativo auditoria.txt.
 * Formato: YYYY-MM-DD HH:MM:SS | utilizador | CATEGORIA | detalhe | IP
 */
function registar_auditoria(string $utilizador, string $categoria, string $detalhe): bool
{
    if (!garantir_pasta_sistema()) {
        return false;
    }

    $data = date('Y-m-d H:i:s');
    $user_limpo = limpar_campo_auditoria($utilizador !== '' ? $utilizador : 'desconhecido', 40);
    $cat_limpa = strtoupper(limpar_campo_auditoria($categoria !== '' ? $categoria : 'SISTEMA', 20));
    $det_limpo = limpar_campo_auditoria($detalhe, 160);
    $ip_limpo = limpar_campo_auditoria((string) ($_SERVER['REMOTE_ADDR'] ?? 'cli'), 45);

    $linha = "{$data} | {$user_limpo} | {$cat_limpa} | {$det_limpo} | {$ip_limpo}" . PHP_EOL;
    return file_put_contents(FICHEIRO_AUDITORIA, $linha, FILE_APPEND | LOCK_EX) !== false;
}

/**
 * Lê as entradas mais recentes de auditoria.txt (da mais recente para a mais antiga).
 */
function ler_auditoria(int $limite = LIMITE_EXIBICAO_AUDITORIA): array
{
    if (!is_file(FICHEIRO_AUDITORIA) || !is_readable(FICHEIRO_AUDITORIA)) {
        return [];
    }

    $linhas = @file(FICHEIRO_AUDITORIA, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($linhas === false) {
        return [];
    }

    $ultimas = array_slice(array_reverse($linhas), 0, max(1, $limite));
    $registos = [];

    foreach ($ultimas as $linha) {
        $partes = explode(' | ', $linha, 5);
        $registos[] = [
            'data'       => $partes[0] ?? '--',
            'utilizador' => $partes[1] ?? '--',
            'categoria'  => $partes[2] ?? 'SISTEMA',
            'detalhe'    => $partes[3] ?? $linha,
            'ip'         => $partes[4] ?? '--',
        ];
    }

    return $registos;
}

/**
 * Conta o número de linhas não vazias de um ficheiro de texto.
 */
function contar_linhas_texto(string $caminho): int
{
    if (!is_file($caminho) || !is_readable($caminho)) {
        return 0;
    }

    $contador = 0;
    $handle = @fopen($caminho, 'r');
    if ($handle === false) {
        return 0;
    }

    while (($linha = fgets($handle)) !== false) {
        if (trim($linha) !== '') {
            $contador++;
        }
    }

    fclose($handle);
    return $contador;
}

/**
 * Calcula recursivamente o tamanho total (bytes) e o número de ficheiros de uma pasta.
 */
function calcular_uso_pasta(string $diretorio): array
{
    $bytes = 0;
    $ficheiros = 0;

    if (!is_dir($diretorio) || !is_readable($diretorio)) {
        return ['bytes' => 0, 'ficheiros' => 0];
    }

    $entradas = @scandir($diretorio);
    if ($entradas === false) {
        return ['bytes' => 0, 'ficheiros' => 0];
    }

    foreach ($entradas as $entrada) {
        if ($entrada === '.' || $entrada === '..') {
            continue;
        }

        $caminho = $diretorio . '/' . $entrada;
        if (is_dir($caminho)) {
            $sub = calcular_uso_pasta($caminho);
            $bytes += $sub['bytes'];
            $ficheiros += $sub['ficheiros'];
        } elseif (is_file($caminho)) {
            $tamanho = @filesize($caminho);
            if ($tamanho !== false) {
                $bytes += $tamanho;
            }
            $ficheiros++;
        }
    }

    return ['bytes' => $bytes, 'ficheiros' => $ficheiros];
}

/**
 * Formata bytes para leitura humana (B, kB, MB).
 */
function formatar_bytes(int $bytes): string
{
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2, '.', '') . ' MB';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 1, '.', '') . ' kB';
    }
    return $bytes . ' B';
}
