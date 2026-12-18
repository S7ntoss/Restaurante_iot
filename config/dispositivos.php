<?php
/**
 * Ficheiro central de configuração dos dispositivos do Restaurante Inteligente.
 * Define a whitelist de sensores/atuadores e funções seguras de leitura/escrita em texto simples (.txt).
 */

// Define o fuso horário de Portugal Continental para registos de data/hora consistentes
date_default_timezone_set('Europe/Lisbon');

// Caminho absoluto para a pasta onde ficam os ficheiros .txt dos dispositivos
define('PASTA_FILES', dirname(__DIR__) . '/api/files');

// Padrão oficial de nomeação das capturas guardadas no histórico da webcam
define('PADRAO_CAPTURA_WEBCAM', '/^captura_(\d{8})_(\d{6})_([a-f0-9]{4})\.(jpg|png)$/');

/**
 * Devolve a lista oficial (whitelist) de sensores e atuadores do projeto.
 *
 * @return array
 */
function obter_dispositivos()
{
    return [
        'temperatura' => [
            'nome'          => 'Temperatura da Cozinha',
            'tipo'          => 'sensor',
            'origem'        => 'MCU',
            'unidade'       => '°C',
            'descricao'     => 'Monitorização térmica da cozinha',
            'icone_ativo'   => 'assets/temperature-high.png',
            'icone_inativo' => 'assets/temperature-low.png',
            'limiar_alto'   => 28.0,
            'limiar_baixo'  => 10.0,
        ],
        'humidade' => [
            'nome'          => 'Humidade da Cozinha',
            'tipo'          => 'sensor',
            'origem'        => 'MCU',
            'unidade'       => '%',
            'descricao'     => 'Controlo de humidade na zona de confeção',
            'icone_ativo'   => 'assets/humidity-high.png',
            'icone_inativo' => 'assets/humidity-low.png',
            'limiar_alto'   => 70.0,
            'limiar_baixo'  => 30.0,
        ],
        'movimento' => [
            'nome'          => 'Movimento / Entrada',
            'tipo'          => 'sensor',
            'origem'        => 'SBC (Raspberry Pi)',
            'unidade'       => '',
            'descricao'     => 'Deteção de entrada de clientes e movimento na cozinha',
            'icone_ativo'   => 'assets/light-on.png',
            'icone_inativo' => 'assets/light-off.png',
        ],
        'ventoinha' => [
            'nome'          => 'Ventoinha / Exaustor',
            'tipo'          => 'atuador',
            'origem'        => 'MCU',
            'unidade'       => '',
            'descricao'     => 'Extração de ar e controlo térmico da cozinha',
            'icone_ativo'   => 'assets/light-on.png',
            'icone_inativo' => 'assets/light-off.png',
        ],
        'iluminacao' => [
            'nome'          => 'Iluminação / Alerta',
            'tipo'          => 'atuador',
            'origem'        => 'SBC (Raspberry Pi)',
            'unidade'       => '',
            'descricao'     => 'Iluminação da sala e sinalização de alerta',
            'icone_ativo'   => 'assets/light-on.png',
            'icone_inativo' => 'assets/light-off.png',
        ],
    ];
}

/**
 * Verifica se o identificador do dispositivo existe na whitelist.
 * Previne ataques de Path Traversal (ex.: "../") nos acessos a ficheiros.
 *
 * @param string $id
 * @return bool
 */
function dispositivo_valido($id)
{
    $dispositivos = obter_dispositivos();
    return is_string($id) && array_key_exists($id, $dispositivos);
}

/**
 * Remove caracteres perigosos para o formato de log (quebras de linha e ponto e vírgula).
 *
 * @param string $texto
 * @return string
 */
function sanitizar_campo_txt($texto)
{
    $limpo = str_replace(["\r", "\n", ";"], ['', '', ','], (string) $texto);
    return trim($limpo);
}

/**
 * Valida e normaliza o valor recebido consoante o tipo de dispositivo.
 * Devolve o valor normalizado ou null se o valor for inválido.
 *
 * @param string $id
 * @param string $valor
 * @return string|null
 */
function normalizar_valor_dispositivo($id, $valor)
{
    if (!dispositivo_valido($id)) {
        return null;
    }

    $valor_limpo = sanitizar_campo_txt($valor);
    if ($valor_limpo === '') {
        return null;
    }

    // Sensores numéricos (temperatura e humidade) com validação de intervalo físico
    if ($id === 'temperatura' || $id === 'humidade') {
        $numerico = str_replace(',', '.', $valor_limpo);
        if (filter_var($numerico, FILTER_VALIDATE_FLOAT) === false) {
            return null;
        }

        $val = (float) $numerico;
        if ($id === 'humidade' && ($val < 0.0 || $val > 100.0)) {
            return null;
        }
        if ($id === 'temperatura' && ($val < -50.0 || $val > 150.0)) {
            return null;
        }

        return $numerico;
    }

    // Sensor binário de movimento (aceita 0 ou 1)
    if ($id === 'movimento') {
        if ($valor_limpo === '0' || $valor_limpo === '1') {
            return $valor_limpo;
        }
        return null;
    }

    // Atuadores (ventoinha e iluminacao): aceitam ON ou OFF (case-insensitive)
    $maiusculas = strtoupper($valor_limpo);
    if ($maiusculas === 'ON' || $maiusculas === 'OFF') {
        return $maiusculas;
    }

    return null;
}

/**
 * Lê um ficheiro de texto de forma segura, sem gerar warnings caso não exista.
 *
 * @param string $caminho
 * @param string $padrao
 * @return string
 */
function ler_ficheiro_seguro($caminho, $padrao = '--')
{
    if (!file_exists($caminho) || !is_readable($caminho)) {
        return $padrao;
    }

    $conteudo = file_get_contents($caminho);
    if ($conteudo === false) {
        return $padrao;
    }

    $conteudo = trim($conteudo);
    return $conteudo === '' ? $padrao : $conteudo;
}

/**
 * Lê o valor atual e a data/hora da última atualização de um dispositivo.
 * No sensor de movimento, assume "Sem movimento" ('0') após 30 segundos sem novas deteções.
 *
 * @param string $id
 * @return array ['valor' => string, 'hora' => string]
 */
function ler_estado_dispositivo($id)
{
    if (!dispositivo_valido($id)) {
        return ['valor' => '--', 'hora' => '--'];
    }

    $pasta = PASTA_FILES . '/' . $id;
    $valor = ler_ficheiro_seguro($pasta . '/valor.txt', '--');
    $hora  = ler_ficheiro_seguro($pasta . '/hora.txt', '--');

    // Como o sensor só envia quando há movimento ('1'), volta a "Sem movimento" após 30 segundos
    if ($id === 'movimento' && $valor === '1' && $hora !== '--') {
        $timestamp = strtotime($hora);
        if ($timestamp !== false && (time() - $timestamp) > 30) {
            $valor = '0';
        }
    }

    return [
        'valor' => $valor,
        'hora'  => $hora,
    ];
}

/**
 * Grava o valor atual, a hora e acrescenta uma linha ao log.txt de um dispositivo.
 * No sensor de movimento, regista no histórico apenas quando há deteção ('1').
 * Utiliza LOCK_EX para evitar conflitos em escritas simultâneas (SBC, MCU e Dashboard).
 *
 * @param string      $id
 * @param string      $valor
 * @param string|null $hora  Se vazio ou nulo, usa a data/hora atual do servidor.
 * @return bool
 */
function gravar_estado_dispositivo($id, $valor, $hora = null)
{
    $valor_normalizado = normalizar_valor_dispositivo($id, $valor);
    if ($valor_normalizado === null) {
        return false;
    }

    $pasta = PASTA_FILES . '/' . $id;
    if (!is_dir($pasta)) {
        return false;
    }

    $hora_limpa = sanitizar_campo_txt((string) $hora);
    if ($hora_limpa === '') {
        $hora_limpa = date('Y-m-d H:i:s');
    }

    // Grava o valor atual e a hora atual
    $ok_valor = file_put_contents($pasta . '/valor.txt', $valor_normalizado, LOCK_EX);
    $ok_hora  = file_put_contents($pasta . '/hora.txt', $hora_limpa, LOCK_EX);

    // No movimento, só regista no histórico (log.txt) quando há deteção ('1')
    $ok_log = true;
    if (!($id === 'movimento' && $valor_normalizado === '0')) {
        $linha_log = $hora_limpa . ';' . $valor_normalizado . "\n";
        $ok_log    = file_put_contents($pasta . '/log.txt', $linha_log, FILE_APPEND | LOCK_EX);
    }

    return ($ok_valor !== false && $ok_hora !== false && $ok_log !== false);
}

/**
 * Lê o ficheiro log.txt de um dispositivo e devolve os registos do mais recente para o mais antigo.
 *
 * @param string $id
 * @return array Lista de registos [['hora' => string, 'valor' => string], ...]
 */
function ler_historico_dispositivo($id)
{
    if (!dispositivo_valido($id)) {
        return [];
    }

    $ficheiro_log = PASTA_FILES . '/' . $id . '/log.txt';
    if (!file_exists($ficheiro_log) || !is_readable($ficheiro_log)) {
        return [];
    }

    $linhas = file($ficheiro_log, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($linhas === false) {
        return [];
    }

    $registos = [];
    foreach ($linhas as $linha) {
        $partes = explode(';', $linha, 2);
        if (count($partes) === 2) {
            $registos[] = [
                'hora'  => trim($partes[0]),
                'valor' => trim($partes[1]),
            ];
        }
    }

    // Inverte a ordem para mostrar os registos mais recentes primeiro
    return array_reverse($registos);
}

/**
 * Calcula a apresentação visual (texto formatado, ícone e alerta Bootstrap) de um dispositivo.
 *
 * @param string $id
 * @param string $valor
 * @return array ['texto_valor', 'icone', 'alerta_texto', 'alerta_classe']
 */
function obter_estado_visual($id, $valor)
{
    if (!dispositivo_valido($id)) {
        return [
            'texto_valor'   => 'Inválido',
            'icone'         => 'assets/light-off.png',
            'alerta_texto'  => 'Desconhecido',
            'alerta_classe' => 'text-bg-secondary',
        ];
    }

    $dispositivos = obter_dispositivos();
    $config = $dispositivos[$id];

    // Caso ainda não exista leitura válida
    if ($valor === '--' || $valor === '') {
        return [
            'texto_valor'   => 'Sem dados',
            'icone'         => $config['icone_inativo'],
            'alerta_texto'  => 'Sem leitura',
            'alerta_classe' => 'text-bg-secondary',
        ];
    }

    // Sensores numéricos (temperatura e humidade)
    if ($id === 'temperatura' || $id === 'humidade') {
        $num = (float) str_replace(',', '.', $valor);
        $texto = $valor . ' ' . $config['unidade'];

        if ($num >= $config['limiar_alto']) {
            return [
                'texto_valor'   => $texto,
                'icone'         => $config['icone_ativo'],
                'alerta_texto'  => 'Elevada',
                'alerta_classe' => 'text-bg-danger',
            ];
        }

        if ($num <= $config['limiar_baixo']) {
            return [
                'texto_valor'   => $texto,
                'icone'         => $config['icone_inativo'],
                'alerta_texto'  => 'Baixa',
                'alerta_classe' => 'text-bg-info',
            ];
        }

        return [
            'texto_valor'   => $texto,
            'icone'         => $config['icone_inativo'],
            'alerta_texto'  => 'Normal',
            'alerta_classe' => 'text-bg-success',
        ];
    }

    // Sensor de movimento (1 = detetado, 0 = sem movimento)
    if ($id === 'movimento') {
        if ($valor === '1') {
            return [
                'texto_valor'   => 'Detetado',
                'icone'         => $config['icone_ativo'],
                'alerta_texto'  => 'Movimento Ativo',
                'alerta_classe' => 'text-bg-warning',
            ];
        }

        return [
            'texto_valor'   => 'Sem movimento',
            'icone'         => $config['icone_inativo'],
            'alerta_texto'  => 'Calmo',
            'alerta_classe' => 'text-bg-secondary',
        ];
    }

    // Atuadores (ventoinha e iluminacao: ON ou OFF)
    $ativo = (strtoupper($valor) === 'ON');

    return [
        'texto_valor'   => $ativo ? 'Ligado' : 'Desligado',
        'icone'         => $ativo ? $config['icone_ativo'] : $config['icone_inativo'],
        'alerta_texto'  => $ativo ? 'Ativo' : 'Inativo',
        'alerta_classe' => $ativo ? 'text-bg-success' : 'text-bg-secondary',
    ];
}
