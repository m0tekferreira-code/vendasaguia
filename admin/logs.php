<?php
require_once __DIR__ . '/../auth.php';
$logFile = __DIR__ . '/../logs/ai_events.jsonl';

if (isset($_GET['action']) && $_GET['action'] === 'clear') {
    file_put_contents($logFile, '');
    echo json_encode(["status" => "cleared"]);
    exit;
}

if (!file_exists($logFile)) {
    echo json_encode([]);
    exit;
}

// Ler as últimas X linhas ou todo o arquivo
// Como é JSONL, lemos linha a linha
$lines = file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
$logs = [];

foreach ($lines as $line) {
    if (trim($line)) {
        $data = json_decode($line, true);
        if ($data) {
            // Hotfix: Mapeia 'data' para 'content' se necessário, pois o monitor_ai.php espera 'content'
            // O log pode ter sido salvo como 'data' (novo padrão) ou 'content' (antigo)
            if (isset($data['data']) && !isset($data['content'])) {
                $data['content'] = $data['data'];
            }
            $logs[] = $data;
        }
    }
}

// Retornar
header('Content-Type: application/json');
echo json_encode($logs);
?>