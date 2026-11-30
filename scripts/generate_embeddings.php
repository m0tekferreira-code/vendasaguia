<?php
// generate_embeddings.php — Gera embeddings semânticos para produtos sem vetor ainda.
// Execute após sync_products.php. Pode ser agendado no cron:
//   0 7 * * * php /var/www/html/vendasaguia/generate_embeddings.php >> /dev/null 2>&1

if (php_sapi_name() !== 'cli') require_once __DIR__ . '/../auth.php';

set_time_limit(0);
ini_set('memory_limit', '-1');

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../src/EmbeddingClient.php';

$conn   = getDbConnection();
$config = $conn->query("SELECT gemini_api_key FROM config_ai LIMIT 1")->fetch_assoc();

if (empty($config['gemini_api_key'])) {
    die("Gemini API key não configurada no painel admin.\n");
}

// Adiciona coluna se ainda não existir
$conn->query("ALTER TABLE produtos ADD COLUMN IF NOT EXISTS embedding MEDIUMBLOB DEFAULT NULL");

$embedder   = new EmbeddingClient($config['gemini_api_key']);
$isCli      = php_sapi_name() === 'cli';
$batchSize  = 20;    // Google permite ~1500 req/min no free tier
$sleepUs    = 50000; // 50ms entre chamadas
$total      = 0;
$erros      = 0;

function out(string $msg): void {
    global $isCli;
    echo $isCli ? $msg . "\n" : nl2br($msg) . "<br>\n";
    @ob_flush(); @flush();
}

out("=== Geração de Embeddings ===");

// Busca produtos sem embedding em lotes
$offset = 0;
while (true) {
    $res = $conn->query("SELECT id, codigo, descricao, marca FROM produtos WHERE embedding IS NULL LIMIT $batchSize");
    if (!$res || $res->num_rows === 0) break;

    $produtos = [];
    while ($row = $res->fetch_assoc()) $produtos[] = $row;

    $stmt = $conn->prepare("UPDATE produtos SET embedding = ? WHERE id = ?");

    foreach ($produtos as $p) {
        // Texto rico: descrição + código + marca (mais contexto = melhor embedding)
        $texto = trim("{$p['descricao']} {$p['codigo']} {$p['marca']}");

        $vec = $embedder->embed($texto);
        if ($vec === null) {
            out("  ERRO embedding produto ID {$p['id']} — pulando");
            $erros++;
            continue;
        }

        $blob = EmbeddingClient::pack($vec);
        $stmt->bind_param('bi', $blob, $p['id']); // 'b' = BLOB
        $stmt->send_long_data(0, $blob);           // necessário para BLOB grande
        $stmt->execute();

        $total++;
        usleep($sleepUs);
    }

    $stmt->close();
    out("  Processados: $total (erros: $erros)");

    if (count($produtos) < $batchSize) break; // acabou
}

$conn->close();
out("=== Concluído! Total de embeddings gerados: $total (erros: $erros) ===");
?>
