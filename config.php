<?php
// config.php — Configuração Central
// Nunca coloque credenciais reais aqui. Use config.local.php (ver config.local.php.example)

// Carrega configurações locais/produção se existir (nunca commitado)
if (file_exists(__DIR__ . '/config.local.php')) {
    require_once __DIR__ . '/config.local.php';
} else {
    // Fallback: variáveis de ambiente ou valores padrão sem credencial real
    $isLocal = in_array($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1', ['127.0.0.1', '::1']);

    define('DB_HOST',  getenv('DB_HOST')  ?: 'localhost');
    define('DB_USER',  getenv('DB_USER')  ?: 'root');
    define('DB_PASS',  getenv('DB_PASS')  ?: '');
    define('DB_NAME',  getenv('DB_NAME')  ?: 'vendas_local');
    define('BASE_URL', getenv('BASE_URL') ?: 'http://localhost/vendasaguia');
    define('SSL_VERIFY', !$isLocal);

    define('SV_TOKEN',          getenv('SV_TOKEN')          ?: '');
    define('SV_CLIENTE_HEADER', getenv('SV_CLIENTE_HEADER') ?: '');
    define('SYS_PASSWORD',      getenv('SYS_PASSWORD')      ?: 'change-me');
}

// Função de conexão padrão
function getDbConnection() {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    if ($conn->connect_error) {
        die("Erro de Conexão DB (" . DB_HOST . "): " . $conn->connect_error);
    }
    $conn->set_charset("utf8mb4");
    return $conn;
}
?>
